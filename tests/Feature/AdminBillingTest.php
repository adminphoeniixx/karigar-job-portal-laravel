<?php

use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Models\AdminRole;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['scout.driver' => 'null', 'billing.gst_percent' => 18, 'billing.invoice_prefix' => 'KRG']);

    $this->employer = User::factory()->create([
        'role' => UserRole::Employer->value, 'name' => 'Sharma Textiles', 'phone' => '9800000011',
    ]);

    $this->plan = Plan::create([
        'name' => 'Pro', 'slug' => 'pro', 'price' => 499, 'currency' => 'INR', 'interval' => 'monthly',
        'features' => ['job_post_limit' => 10, 'contact_unlock_limit' => 50],
        'is_active' => true,
    ]);

    $subscription = Subscription::create([
        'employer_id' => $this->employer->id, 'plan_id' => $this->plan->id,
        'subtotal_amount' => 499, 'gst_percent' => 18, 'gst_amount' => 89.82, 'total_amount' => 588.82,
        'status' => SubscriptionStatus::Created->value,
    ]);
    $subscription->activateWithInvoice('pay_billing_1');

    $this->subscription = $subscription->refresh();
    $this->invoice = $subscription->invoices()->first();
});

it('lists every subscription with its status, dates and invoice count', function () {
    $this->actingAs(superAdmin())
        ->get('/admin/subscriptions')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/Subscriptions')
            ->has('subscriptions.data', 1)
            ->where('subscriptions.data.0.employer.name', 'Sharma Textiles')
            ->where('subscriptions.data.0.plan', 'Pro')
            ->where('subscriptions.data.0.status', 'active')
            ->where('subscriptions.data.0.invoices', 1)
            ->where('total', 1));
});

it('filters subscriptions by status and by the employer', function () {
    $admin = superAdmin();

    $this->actingAs($admin)->get('/admin/subscriptions?status=cancelled')
        ->assertInertia(fn ($page) => $page->has('subscriptions.data', 0));

    $this->actingAs($admin)->get('/admin/subscriptions?status=active&q=sharma')
        ->assertInertia(fn ($page) => $page->has('subscriptions.data', 1));

    $this->actingAs($admin)->get('/admin/subscriptions?q=nobody')
        ->assertInertia(fn ($page) => $page->has('subscriptions.data', 0));
});

it('lists every payment with its invoice number, payment id and totals', function () {
    $this->actingAs(superAdmin())
        ->get('/admin/transactions')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/Transactions')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.number', $this->invoice->number)
            ->where('invoices.data.0.payment_id', 'pay_billing_1')
            ->where('invoices.data.0.employer.name', 'Sharma Textiles')
            ->where('totals.count', 1)
            ->where('totals.paid', 588.82)
            ->where('totals.gst', 89.82));
});

it('finds a payment by invoice number and respects the date range', function () {
    $admin = superAdmin();

    $this->actingAs($admin)->get('/admin/transactions?q=pay_billing_1')
        ->assertInertia(fn ($page) => $page->has('invoices.data', 1));

    $this->actingAs($admin)->get('/admin/transactions?from=2001-01-01&to=2001-01-31')
        ->assertInertia(fn ($page) => $page->has('invoices.data', 0)->where('totals.count', 0));
});

it('opens an invoice PDF from the transactions list', function () {
    $this->actingAs(superAdmin())
        ->get("/admin/transactions/{$this->invoice->id}/pdf")
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

it('builds the GST list for the financial year, one row per month', function () {
    $this->actingAs(superAdmin())
        ->get('/admin/tax')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/Tax')
            ->has('months', 12)
            ->where('totals.invoices', 1)
            ->where('totals.gst', 89.82)
            ->where('totals.total', 588.82));
});

it('exports the GST register as CSV with one line per invoice', function () {
    $response = $this->actingAs(superAdmin())->get('/admin/tax/export');

    $response->assertOk();
    expect($response->streamedContent())
        ->toContain('Invoice number')
        ->toContain($this->invoice->number)
        ->toContain('588.82');
});

it('keeps the billing pages from an admin without the billing section', function () {
    $role = AdminRole::query()->create([
        'name' => 'Directory only',
        'description' => 'Can see the directories and nothing else.',
        'permissions' => ['directory' => 'view'],
    ]);
    $admin = User::factory()->withTwoFactor()->create(['role' => UserRole::Admin, 'admin_role_id' => $role->id]);

    foreach (['/admin/subscriptions', '/admin/transactions', "/admin/transactions/{$this->invoice->id}/pdf", '/admin/tax', '/admin/tax/export'] as $url) {
        $this->actingAs($admin)->get($url)->assertForbidden();
    }
});
