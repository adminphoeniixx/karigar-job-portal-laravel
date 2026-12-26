<?php

namespace App\Services\Billing;

use App\Models\Invoice;
use App\Models\User;
use App\Notifications\InvoiceReadyNotification;
use App\Support\Rupees;
use App\Support\TemplatedMailer;
use Barryvdh\DomPDF\Facade\Pdf;
use Throwable;

/**
 * One tax invoice, in every shape it is needed: the data the web page and the
 * app render, the PDF, and the email that carries the PDF to the employer.
 * Keeping them in one place is what keeps the three from drifting apart.
 */
class InvoiceDocument
{
    public function __construct(private Invoice $invoice) {}

    public static function for(Invoice $invoice): self
    {
        return new self($invoice->loadMissing('subscription.plan', 'subscription.coupon', 'aiCreditPurchase', 'employer.employerProfile'));
    }

    /**
     * @return array{invoice: array<string, mixed>, seller: array<string, mixed>, buyer: array<string, mixed>}
     */
    public function data(): array
    {
        $i = $this->invoice;
        $s = $i->subscription;
        $purchase = $i->aiCreditPurchase;
        $money = fn ($v) => $v !== null ? (float) $v : null;
        $local = fn ($at) => $at?->timezone(config('app.display_timezone'))->format('d M Y');

        return [
            'invoice' => [
                'number' => $i->number,
                'date' => $local($i->issued_at),
                // 1 is the first payment; 2 onwards are monthly/yearly renewals.
                'cycle' => $i->cycle,
                // plan | ai_credits
                'kind' => $purchase !== null ? 'ai_credits' : 'plan',
                // The invoice's one line item, worded for what was bought.
                'item' => $purchase !== null ? [
                    'title' => __('AI call credits — :pack pack', ['pack' => $purchase->pack_name]),
                    'detail' => trans_choice('{1} 1 credit, one-time recharge|[2,*] :count credits, one-time recharge', $purchase->totalCredits(), ['count' => $purchase->totalCredits()])
                        .($purchase->bonus_credits > 0 ? ' '.__('(incl. :bonus bonus)', ['bonus' => $purchase->bonus_credits]) : ''),
                ] : [
                    'title' => __(':plan plan — subscription', ['plan' => $i->plan_name]),
                    'detail' => $s?->plan !== null
                        ? __('Billed every :interval', ['interval' => $s->plan->interval_label ?? $s->plan->interval])
                        // The subscription went with a deleted account.
                        : __('Subscription payment'),
                ],
                'plan' => [
                    'name' => $i->plan_name,
                    'interval' => $s?->plan?->interval ?? 'one_time',
                    'interval_label' => $s?->plan?->interval_label ?? __('one-time'),
                    // What the plan cost on this invoice, not what it costs now.
                    'price' => (float) $i->subtotal_amount + (float) ($i->discount_amount ?? 0),
                ],
                'credits' => $purchase?->totalCredits(),
                'coupon_code' => $i->discount_amount > 0 ? $s?->coupon?->code : null,
                'discount' => $money($i->discount_amount),
                'subtotal' => $money($i->subtotal_amount),
                'gst_percent' => $money($i->gst_percent),
                'gst_amount' => $money($i->gst_amount),
                // Older invoices predate the split; they print the GST as one line.
                'cgst_amount' => $money($i->cgst_amount),
                'sgst_amount' => $money($i->sgst_amount),
                'igst_amount' => $money($i->igst_amount),
                'place_of_supply' => $i->place_of_supply,
                'sac' => $i->sac_code,
                'total' => $money($i->total_amount),
                'period' => [
                    'from' => $local($i->period_start),
                    'to' => $local($i->period_end),
                ],
                'payment_ref' => $i->razorpay_payment_id ?: ($s?->razorpay_subscription_id ?? $purchase?->razorpay_order_id),
            ],
            // The GSTIN the invoice was issued under, even if it has changed since.
            'seller' => [...Gst::seller(), 'gstin' => $i->seller_gstin ?: Gst::seller()['gstin']],
            'buyer' => $i->employer !== null ? self::buyerFor($i->employer) : [
                // The account is deleted: what was copied onto the invoice then.
                'name' => $i->buyer['name'] ?? __('Deleted account'),
                'address' => $i->buyer['address'] ?? '',
                'gstin' => $i->buyer['gstin'] ?? null,
                'email' => null,
                'phone' => null,
            ],
        ];
    }

    /**
     * Who an invoice is made out to: the company, or the person, with its
     * address and GSTIN. Copied onto the invoices of an account when it is
     * deleted, less the phone and email, which go with the account.
     *
     * @return array{name: string, address: string, gstin: ?string, email: ?string, phone: ?string}
     */
    public static function buyerFor(User $account): array
    {
        $profile = $account->employerProfile;

        return [
            'name' => $profile?->company_name ?: $account->name,
            'address' => trim(implode(', ', array_filter([
                $profile?->address, $profile?->city, $profile?->state,
            ]))),
            'gstin' => $profile?->gstin,
            'email' => $account->contactEmail(),
            'phone' => $account->phone ?? $profile?->phone,
        ];
    }

    public function filename(): string
    {
        return $this->invoice->filename();
    }

    /**
     * The invoice as PDF bytes.
     */
    public function pdf(): string
    {
        return Pdf::loadView('invoices.pdf', [
            ...$this->data(),
            'logo' => public_path('images/brand/wordmark.png'),
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();
    }

    /**
     * Tell the employer their payment came in: the email below, and a
     * notification in the app and on the website. The notification is how an
     * employer without an email address (signed up with a phone OTP) gets the
     * invoice. It is sent once, when the payment that created the invoice
     * lands, and a notification that fails never holds up the payment. An admin can
     * send it again from Admin → Transactions.
     */
    public function send(bool $withCopy = true): void
    {
        $emailedTo = $this->email($withCopy);
        $this->invoice->forceFill(['sent_at' => now(), 'emailed_to' => $emailedTo])->save();

        try {
            $this->invoice->employer->notify(new InvoiceReadyNotification($this->invoice));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Email the invoice to the employer, PDF attached, and a copy to the
     * address set in Admin → Settings → Billing & GST. A PDF that fails to render still
     * lets the email go, with the link to the invoice page in it.
     *
     * The copy goes even when the employer has no real inbox (a phone-OTP
     * account), so the company still has every invoice it issued.
     *
     * @param  bool  $withCopy  false when an admin sends it again: the company has its copy.
     * @return string|null the address it went to, or null when the employer got no email
     */
    public function email(bool $withCopy = true): ?string
    {
        $i = $this->invoice;
        $data = $this->data();

        try {
            $attachments = [$this->filename() => $this->pdf()];
        } catch (Throwable $e) {
            report($e);
            $attachments = [];
        }

        $inr = fn ($v) => Rupees::format((float) $v, 2);

        $fields = [
            'employer_name' => $data['buyer']['name'],
            'plan_name' => $i->plan_name,
            'invoice_number' => $i->number,
            'invoice_date' => (string) $data['invoice']['date'],
            'amount_before_tax' => $inr($i->subtotal_amount),
            'gst_breakup' => $this->gstLine(),
            'total_paid' => $inr($i->total_amount),
            'valid_until' => $data['invoice']['period']['to'] ?? '—',
            'action_url' => route('invoices.show', $i),
        ];

        $template = 'payment_received';

        if ($i->isAiCreditRecharge()) {
            $template = 'ai_credits_recharged';
            $fields['credits'] = (string) ($data['invoice']['credits'] ?? 0);
            $fields['balance'] = (string) $i->employer->fresh()->ai_credits;
            $fields['action_url'] = url('/employer/ai-credits');
        }

        $to = $i->employer->contactEmail();

        $emailed = TemplatedMailer::send($template, $to, $fields, $attachments);

        $copyTo = $withCopy ? Gst::invoiceCopyTo() : null;

        if ($copyTo !== null && strcasecmp($copyTo, (string) $to) !== 0) {
            TemplatedMailer::send($template, $copyTo, $fields, $attachments);
        }

        return $emailed ? $to : null;
    }

    /**
     * "CGST 9% ₹44.91 + SGST 9% ₹44.91", or the IGST equivalent, for the email.
     */
    private function gstLine(): string
    {
        $s = $this->invoice;
        $inr = fn ($v) => Rupees::format((float) $v, 2);
        $rate = (float) $s->gst_percent;
        $half = rtrim(rtrim(number_format($rate / 2, 2), '0'), '.');
        $full = rtrim(rtrim(number_format($rate, 2), '0'), '.');

        return match (true) {
            (float) $s->gst_amount <= 0 => __('No GST'),
            (float) $s->cgst_amount > 0 => "CGST {$half}% {$inr($s->cgst_amount)} + SGST {$half}% {$inr($s->sgst_amount)}",
            (float) $s->igst_amount > 0 => "IGST {$full}% {$inr($s->igst_amount)}",
            default => "GST {$full}% {$inr($s->gst_amount)}",
        };
    }
}
