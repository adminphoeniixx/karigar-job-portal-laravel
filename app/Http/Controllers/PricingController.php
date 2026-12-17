<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\AiCredits;
use App\Services\Billing\Gst;
use App\Services\JobPostingGate;
use App\Support\PricingPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public price list for employers: job plans, database plans and AI call
 * credit packs. Anyone can read it; "Buy" signs an employer in (or up) with
 * the mobile OTP and drops them on the checkout for that exact plan.
 */
class PricingController extends Controller
{
    public function __invoke(Request $request): Response
    {
        // Public-facing editorial, written light like the landing page.
        View::share('appearance', 'light');

        $user = $request->user();

        return Inertia::render('Pricing', [
            'plans' => Plan::where('is_active', true)->orderBy('price')->get()
                ->map(fn (Plan $plan) => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'tagline' => $plan->tagline,
                    'type' => $plan->type,
                    'price' => (float) $plan->price,
                    // Struck out next to the price, with "15% OFF"; null shows neither.
                    'mrp' => $plan->discount_percent ? (float) $plan->mrp : null,
                    'discount_percent' => $plan->discount_percent,
                    'price_with_gst' => Gst::gross((float) $plan->price),
                    'interval_label' => $plan->interval_label,
                    'featured' => $plan->isRecommended(),
                    'badge' => $plan->badgeLabel(),
                    'feature_list' => $plan->featureList(),
                ]),
            'packs' => AiCredits::enabled() ? AiCredits::packs() : [],
            'creditRules' => AiCredits::enabled() ? AiCredits::rules() : [],
            'gstPercent' => Gst::percent(),
            // Every word around the plans, from Admin → Plans.
            'page' => PricingPage::forPage(),
            // Who is looking decides where "Buy" goes: guests sign in first,
            // employers go straight to checkout, karigars are told it is for employers.
            'viewer' => match (true) {
                $user === null => 'guest',
                $user->isEmployer() => 'employer',
                default => 'other',
            },
            // Team members buy through the account owner, the same rule checkout enforces.
            // "Your first job post is free" above the plans (Admin → Settings).
            'firstPostFree' => JobPostingGate::advertiseFreePost($user),
            'canBuyCredits' => $user === null || $user->id === $user->employerAccount()->id,
        ]);
    }
}
