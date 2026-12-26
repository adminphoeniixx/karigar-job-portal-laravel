<?php

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null', 'billing.gst_percent' => 18, 'billing.invoice_prefix' => 'KRG']);
});

it('writes the GST register with a byte-order mark and keeps spreadsheets from running formulas', function () {
    // A name that starts with "=" would run as a formula in Excel; the export must keep it as text.
    $employer = User::factory()->create([
        'role' => UserRole::Employer->value, 'name' => '=1+1', 'phone' => '9800000012',
    ]);

    $plan = Plan::create([
        'name' => 'Pro', 'slug' => 'pro-export', 'price' => 499, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => [], 'is_active' => true,
    ]);

    $subscription = Subscription::create([
        'employer_id' => $employer->id, 'plan_id' => $plan->id,
        'subtotal_amount' => 499, 'gst_percent' => 18, 'gst_amount' => 89.82, 'total_amount' => 588.82,
        'status' => SubscriptionStatus::Created->value,
    ]);
    $subscription->activateWithInvoice('pay_csv_1');

    $content = $this->actingAs(superAdmin())->get('/admin/tax/export')->streamedContent();

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($content)->toContain("'=1+1")
        ->and($content)->toContain('588.82');
});

it('ignores malformed search and date input instead of failing', function () {
    $admin = superAdmin();

    $this->actingAs($admin)->get('/admin/transactions?q[]=x')->assertOk();
    $this->actingAs($admin)->get('/admin/transactions?from=2026-13-45&to=2026-02-30')->assertOk();
    $this->actingAs($admin)->get('/admin/subscriptions?q[]=x')->assertOk();
});
