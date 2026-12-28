<?php

use App\Http\Controllers\RazorpayWebhookController;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

it('sends an admin who can open the overview from the dashboard straight to it', function () {
    $this->actingAs(superAdmin())
        ->get('/dashboard')
        ->assertRedirect('/admin/overview');
});

it('keeps the dashboard for an admin whose role cannot open the overview', function () {
    $this->actingAs(roleAdmin(['directory' => 'view']))
        ->get('/dashboard')
        ->assertOk();
});

it('counts sign-ups by state and city, karigars and employers apart', function () {
    $admin = superAdmin();

    $jaipurKarigar = User::factory()->create(['role' => 'worker']);
    $jaipurKarigar->workerProfile()->create(['city' => 'Jaipur', 'state' => 'Rajasthan']);

    $kotaKarigar = User::factory()->create(['role' => 'worker']);
    $kotaKarigar->workerProfile()->create(['city' => 'Kota', 'state' => 'Rajasthan']);

    $jaipurEmployer = User::factory()->create(['role' => 'employer']);
    $jaipurEmployer->employerProfile()->create(['city' => 'Jaipur', 'state' => 'Rajasthan']);

    // A karigar with no location at all is still counted, under "Not given".
    User::factory()->create(['role' => 'worker']);

    $this->actingAs($admin)
        ->get('/admin/overview')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('signupsByLocation.0.state', 'Rajasthan')
            ->where('signupsByLocation.0.karigars', 2)
            ->where('signupsByLocation.0.employers', 1)
            ->where('signupsByLocation.0.total', 3)
            ->where('signupsByLocation.0.cities.0.city', 'Jaipur')
            ->where('signupsByLocation.0.cities.0.karigars', 1)
            ->where('signupsByLocation.0.cities.0.employers', 1)
            ->where('signupsByLocation.0.cities.0.total', 2)
            ->where('signupsByLocation.0.cities.1.city', 'Kota')
            ->where('signupsByLocation.1.state', 'Not given')
            ->where('signupsByLocation.1.karigars', 1)
            ->etc());
});

it('warns until Razorpay has reached the webhook, as renewals are recorded only from there', function () {
    config(['services.razorpay' => ['key' => 'rzp', 'secret' => 'shh', 'webhook_secret' => 'whsec']]);
    $silent = function (bool $expected) {
        $this->actingAs(superAdmin())->get('/admin/overview')->assertInertia(fn ($page) => $page->where('razorpaySilent', $expected)->etc());
    };
    $body = json_encode(['event' => 'subscription.charged', 'payload' => []]);
    $post = fn (string $signature) => $this->call('POST', '/razorpay/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $signature], $body);

    $silent(true);
    $post('forged')->assertStatus(400);
    $silent(true);
    $post(hash_hmac('sha256', $body, 'whsec'))->assertOk();
    $silent(false);

    // No Razorpay at all: nothing to warn about.
    Setting::where('key', RazorpayWebhookController::LAST_AT_KEY)->delete();
    Cache::flush();
    config(['services.razorpay' => ['key' => null, 'secret' => null, 'webhook_secret' => null]]);
    $silent(false);
});
