<?php

namespace App\Http\Controllers;

use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\Gst;
use App\Services\Billing\OrderHistory;
use App\Services\Billing\SubscriptionCheckout;
use App\Services\RazorpayService;
use App\Support\EmployerVerification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class SubscriptionController extends Controller
{
    public function pricing(Request $request): Response
    {
        // A team member sees the plan of the account they work in.
        $account = $request->user()->employerAccount();

        return Inertia::render('subscription/Pricing', [
            'plans' => Plan::where('is_active', true)->orderBy('price')->get()
                ->map(fn (Plan $plan) => [...$plan->toArray(), 'feature_list' => $plan->featureList()]),
            // The job plan and the database plan run side by side.
            'current' => $account->activeSubscription()?->load('plan'),
            'currentDatabase' => $account->activeSubscription(Plan::TYPE_DATABASE)?->load('plan'),
            'razorpayConfigured' => app(RazorpayService::class)->configured(),
            'gstPercent' => Gst::percent(),
            // Every checkout, paid or not, with its payments and invoices.
            'orders' => OrderHistory::for($account),
            // Where the invoice email goes; the checkout asks for one when null.
            'billingEmail' => $account->contactEmail(),
            // Partial-reloaded when the employer applies a coupon (?coupon=CODE).
            'couponResult' => $this->previewCoupon($request->query('coupon'), $account),
        ]);
    }

    public function subscribe(Plan $plan, Request $request, RazorpayService $razorpay, SubscriptionCheckout $checkout): RedirectResponse|Response
    {
        if (! $razorpay->configured()) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => __('Payments are not configured yet. Please try again later.'),
            ]);
        }

        // The plan belongs to the account: one a team member paid for would
        // sit on their own login, and the account would stay without it.
        $account = $request->user()->employerAccount();

        if ($request->user()->id !== $account->id) {
            return back()->with('toast', ['type' => 'error', 'message' => __('Only the account owner can change the plan.')]);
        }

        if ($active = SubscriptionCheckout::alreadyOwned($account, $plan)) {
            return back()->with('toast', ['type' => 'error', 'message' => SubscriptionCheckout::alreadyOwnedMessage($active)]);
        }

        // Its numbers would stay closed: said before the payment, not after it.
        if ($plan->isDatabase() && $blocked = EmployerVerification::unlockBlockMessage($account)) {
            return back()->with('toast', ['type' => 'error', 'message' => $blocked]);
        }

        $data = $request->validate([
            'coupon' => ['nullable', 'string', 'max:60'],
            'email' => SubscriptionCheckout::emailRules($account),
        ]);

        SubscriptionCheckout::saveBillingEmail($account, $data['email'] ?? null);

        if ($account->contactEmail() === null) {
            return back()->withErrors(['email' => __('Enter the email your GST invoice should go to.')]);
        }

        // Resolve + fully validate any coupon for this exact plan.
        $coupon = null;
        $discount = 0.0;

        if (! empty($data['coupon'])) {
            $coupon = $this->findCoupon($data['coupon']);
            $reason = $coupon?->reasonInvalidFor($account, $plan, (float) $plan->price);

            if (! $coupon || $reason !== null) {
                return back()->with('toast', [
                    'type' => 'error',
                    'message' => $reason ?? __('Invalid coupon code.'),
                ]);
            }

            $discount = $coupon->discountFor((float) $plan->price);
        }

        try {
            $subscription = $checkout->start($account, $plan, $coupon, $discount);
        } catch (Throwable $e) {
            report($e);

            return back()->with('toast', [
                'type' => 'error',
                'message' => __('Could not start the payment. Please try again in a few minutes.'),
            ]);
        }

        return Inertia::render('subscription/Checkout', [
            'razorpayKey' => config('services.razorpay.key'),
            'subscriptionId' => $subscription->razorpay_subscription_id,
            'plan' => $plan,
            'discountAmount' => $coupon ? $discount : null,
            'amounts' => SubscriptionCheckout::amounts($subscription),
        ]);
    }

    public function callback(Request $request, RazorpayService $razorpay): RedirectResponse
    {
        $data = $request->validate([
            'razorpay_payment_id' => ['required', 'string'],
            'razorpay_subscription_id' => ['required', 'string'],
            'razorpay_signature' => ['required', 'string'],
        ]);

        $verified = $razorpay->verifyPaymentSignature($data);

        $subscription = Subscription::where('razorpay_subscription_id', $data['razorpay_subscription_id'])
            ->where('employer_id', $request->user()->employerAccount()->id)
            ->firstOrFail();

        if (! $verified) {
            return to_route('subscription.pricing')->with('toast', [
                'type' => 'error',
                'message' => __('Payment verification failed.'),
            ]);
        }

        $subscription->activateWithInvoice($data['razorpay_payment_id']);

        $this->recordRedemption($subscription);

        return to_route('subscription.pricing')->with('toast', [
            'type' => 'success',
            'message' => __('Subscription activated!'),
        ]);
    }

    /**
     * Record a coupon redemption once (on payment) and bump the usage counter.
     */
    private function recordRedemption(Subscription $subscription): void
    {
        if (! $subscription->coupon_id) {
            return;
        }

        DB::transaction(function () use ($subscription) {
            $exists = $subscription->coupon
                ->redemptions()
                ->where('subscription_id', $subscription->id)
                ->exists();

            if ($exists) {
                return;
            }

            $subscription->coupon->redemptions()->create([
                'user_id' => $subscription->employer_id,
                'subscription_id' => $subscription->id,
                'discount_amount' => $subscription->discount_amount ?? 0,
            ]);

            $subscription->coupon->increment('redeemed_count');
        });
    }

    /**
     * Build the coupon preview shown on the pricing page. Plan-specific checks
     * (eligibility, minimum amount) are applied per-plan on the client; here we
     * only surface the coupon's shape + its plan-agnostic validity.
     *
     * @return array<string, mixed>|null
     */
    private function previewCoupon(?string $code, User $user): ?array
    {
        if (blank($code)) {
            return null;
        }

        $coupon = $this->findCoupon($code);

        if (! $coupon) {
            return ['code' => strtoupper(trim($code)), 'valid' => false, 'message' => __('Invalid coupon code.')];
        }

        $reason = $coupon->globalReasonInvalid($user);

        return [
            'code' => $coupon->code,
            'valid' => $reason === null,
            'message' => $reason,
            'discount_type' => $coupon->discount_type->value,
            'discount_value' => (float) $coupon->discount_value,
            'max_discount_amount' => $coupon->max_discount_amount !== null ? (float) $coupon->max_discount_amount : null,
            'min_amount' => $coupon->min_amount !== null ? (float) $coupon->min_amount : null,
            'plan_ids' => $coupon->plan_ids ?: [],
        ];
    }

    private function findCoupon(string $code): ?Coupon
    {
        return Coupon::whereRaw('UPPER(code) = ?', [strtoupper(trim($code))])->first();
    }
}
