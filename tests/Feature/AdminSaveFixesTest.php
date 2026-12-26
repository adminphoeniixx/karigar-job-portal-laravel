<?php

use App\Enums\DiscountType;
use App\Mail\TemplatedMail;
use App\Models\Coupon;
use App\Models\EmailTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('stores coupon dates typed in Indian time as UTC', function () {
    $this->actingAs(superAdmin())->post('/admin/coupons', [
        'code' => 'NEWYEAR',
        'discount_type' => DiscountType::Percent->value,
        'discount_value' => 10,
        'razorpay_offer_id' => 'offer_TEST123',
        'plan_ids' => [],
        'per_user_limit' => 1,
        'starts_at' => '2026-12-30T10:00',
        'expires_at' => '2026-12-31T23:59',
        'is_active' => true,
    ])->assertSessionHasNoErrors();

    $coupon = Coupon::where('code', 'NEWYEAR')->firstOrFail();

    // 10:00 IST on 30 Dec is 04:30 UTC; 23:59 IST on 31 Dec is 18:29 UTC.
    expect($coupon->starts_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-30 04:30')
        ->and($coupon->expires_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-31 18:29');
});

it('shows every placeholder in a test email, with a marker where there is no sample', function () {
    Mail::fake();

    $template = EmailTemplate::create([
        'key' => 'preview_check',
        'name' => 'Preview check',
        'subject' => 'Invoice {{ invoice_number }}',
        'body_html' => '<p>Hi {{ worker_name }}, invoice {{ invoice_number }}</p>',
        'placeholders' => ['worker_name', 'invoice_number'],
        'is_active' => true,
    ]);

    $this->actingAs(superAdmin())
        ->post("/admin/email-templates/{$template->id}/test", ['email' => 'ops@example.com'])
        ->assertSessionHas('toast');

    Mail::assertSent(
        TemplatedMail::class,
        fn (TemplatedMail $mail) => str_contains($mail->bodyHtml, 'Hi Ramesh Kumar, invoice [invoice_number]'),
    );
});

it('refuses a first-call delay longer than the 7 days the server takes', function () {
    $this->actingAs(superAdmin())
        ->patch('/admin/verification-calls/settings', [
            'enabled' => true,
            'timing' => 'delay',
            'delay_minutes' => 11520, // 8 days
            'next_day_at' => '10:00',
            'attempts' => 2,
            'retry_minutes' => 60,
        ])
        ->assertSessionHasErrors('delay_minutes');
});
