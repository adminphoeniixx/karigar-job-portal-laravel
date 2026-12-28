<?php

use App\Enums\UserRole;
use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\OtpGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

// MSG91 keys are absent in testing, so the service runs in dev-fallback mode:
// the OTP is cached and no SMS API call is made.

it('shows the OTP login page for workers and employers', function () {
    $this->get('/worker/otp-login')->assertOk();
    $this->get('/employer/otp-login')->assertOk();
});

it('sends an OTP and registers a new worker on verify', function () {
    $this->post('/otp/send', ['phone' => '9876543210'])->assertRedirect()->assertSessionHasNoErrors();

    $otp = Cache::get('phone_otp.9876543210');
    expect($otp)->not->toBeNull();

    $this->post('/worker/otp/verify', ['phone' => '9876543210', 'otp' => $otp])
        ->assertRedirect('/worker/setup');

    $user = User::where('phone', '9876543210')->first();
    expect($user)->not->toBeNull()
        ->and($user->role)->toBe(UserRole::Worker)
        ->and($user->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('logs in an existing user by phone without creating a duplicate', function () {
    $user = User::factory()->create(['role' => UserRole::Employer->value, 'phone' => '9812345678']);

    $this->post('/otp/send', ['phone' => '9812345678'])->assertRedirect();
    $otp = Cache::get('phone_otp.9812345678');

    $this->post('/employer/otp/verify', ['phone' => '9812345678', 'otp' => $otp])
        ->assertRedirect('/dashboard');

    expect(User::where('phone', '9812345678')->count())->toBe(1);
    $this->assertAuthenticatedAs($user);
});

it('rejects a wrong or reused OTP', function () {
    $this->post('/otp/send', ['phone' => '9876543210'])->assertRedirect();
    $otp = Cache::get('phone_otp.9876543210');

    $this->post('/worker/otp/verify', ['phone' => '9876543210', 'otp' => $otp === '1111' ? '2222' : '1111'])
        ->assertSessionHasErrors('otp');
    $this->assertGuest();

    // Correct OTP works once…
    $this->post('/worker/otp/verify', ['phone' => '9876543210', 'otp' => $otp])->assertRedirect();
    auth()->logout();

    // …but cannot be replayed.
    $this->post('/worker/otp/verify', ['phone' => '9876543210', 'otp' => $otp])
        ->assertSessionHasErrors('otp');
});

it('logs the configured test number in with its fixed OTP, without an SMS', function () {
    config(['services.msg91.test_phone' => '9000000001', 'services.msg91.test_otp' => '1234']);

    // "Sending" the OTP must not cache a random one over the fixed value.
    $this->post('/otp/send', ['phone' => '9000000001'])->assertRedirect()->assertSessionHasNoErrors();
    expect(Cache::get('phone_otp.9000000001'))->toBeNull();

    $this->post('/employer/otp/verify', ['phone' => '9000000001', 'otp' => '9999'])
        ->assertSessionHasErrors('otp');

    // The fixed OTP works, and keeps working (it is never consumed).
    $this->post('/employer/otp/verify', ['phone' => '9000000001', 'otp' => '1234'])->assertRedirect();
    auth()->logout();
    $this->post('/employer/otp/verify', ['phone' => '9000000001', 'otp' => '1234'])->assertRedirect();

    expect(User::where('phone', '9000000001')->count())->toBe(1);
});

it('exempts every number in a comma-separated test list', function () {
    // The worker and employer apps each need their own test login.
    config(['services.msg91.test_phone' => '9000000001, 9000000002', 'services.msg91.test_otp' => '1234']);

    $this->post('/worker/otp/verify', ['phone' => '9000000002', 'otp' => '1234'])->assertRedirect();
    expect(User::where('phone', '9000000002')->sole()->role)->toBe(UserRole::Worker);

    auth()->logout();

    $this->post('/employer/otp/verify', ['phone' => '9000000001', 'otp' => '1234'])->assertRedirect();

    // A number outside the list still goes through the real OTP flow.
    auth()->logout();
    $this->post('/worker/otp/verify', ['phone' => '9000000003', 'otp' => '1234'])
        ->assertSessionHasErrors('otp');
});

it('does not let a stray comma exempt every number', function () {
    // '9000000001,' splits to ['9000000001', ''] — an empty candidate would
    // match nothing sane, but must never match a real number either.
    config(['services.msg91.test_phone' => '9000000001,', 'services.msg91.test_otp' => '1234']);

    $this->post('/worker/otp/verify', ['phone' => '9876543210', 'otp' => '1234'])
        ->assertSessionHasErrors('otp');

    expect(User::where('phone', '9876543210')->count())->toBe(0);
});

it('leaves normal OTP login alone when the test number is not configured', function () {
    config(['services.msg91.test_phone' => null, 'services.msg91.test_otp' => null]);

    $this->post('/otp/send', ['phone' => '9000000001'])->assertRedirect();
    $otp = Cache::get('phone_otp.9000000001');
    expect($otp)->not->toBeNull();

    $this->post('/worker/otp/verify', ['phone' => '9000000001', 'otp' => $otp === '1234' ? '4321' : '1234'])
        ->assertSessionHasErrors('otp');
});

it('rejects invalid phone numbers', function () {
    $this->post('/otp/send', ['phone' => '12345'])->assertSessionHasErrors('phone');
    $this->post('/otp/send', ['phone' => '1234567890'])->assertSessionHasErrors('phone'); // must start 6-9
});

it('uploads a company logo via the method-spoofed profile update', function () {
    // Images go to the CDN's storage zone over HTTP, not to a local disk.
    Http::fake(['storage.bunnycdn.com/*' => Http::response('', 201)]);
    $employer = User::factory()->create(['role' => UserRole::Employer->value]);

    $this->actingAs($employer)->post('/employer/profile', [
        '_method' => 'PATCH',
        'company_name' => 'Sharma Constructions',
        'logo' => UploadedFile::fake()->image('logo.png', 300, 300),
    ])->assertRedirect();

    $profile = $employer->employerProfile()->first();
    expect($profile->logo_path)->toStartWith('logos/');
    Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_ends_with($request->url(), '/'.$profile->logo_path));
});

it('sends the same code again on resend, so an SMS that comes late still works', function () {
    $this->postJson('/api/v1/auth/otp/send', ['phone' => '9876543210'])->assertOk();
    $first = Cache::get('phone_otp.9876543210');
    $this->postJson('/api/v1/auth/otp/send', ['phone' => '9876543210'])->assertOk();

    $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9876543210', 'otp' => $first, 'role' => 'worker'])->assertOk();

    // Used up: the next sign-in does not take it again.
    expect(Cache::get('phone_otp.9876543210'))->toBeNull();
});

it('does not lock a number for tapping Verify on the same wrong code', function () {
    $this->postJson('/api/v1/auth/otp/send', ['phone' => '9876543210'])->assertOk();
    $otp = Cache::get('phone_otp.9876543210');
    [$wrong] = wrongCodes($otp, 1);

    foreach (range(1, OtpGuard::WRONG_PER_NUMBER + 3) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
            ->postJson('/api/v1/auth/otp/verify', ['phone' => '9876543210', 'otp' => $wrong, 'role' => 'worker'])
            ->assertUnprocessable();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
        ->postJson('/api/v1/auth/otp/verify', ['phone' => '9876543210', 'otp' => $otp, 'role' => 'worker'])
        ->assertOk();
});

it('says what went wrong in the language of the app', function (array $headers, string $role, string $wrong, string $expired) {
    $this->postJson('/api/v1/auth/otp/send', ['phone' => '9876543210'], $headers)->assertOk();
    [$code] = wrongCodes(Cache::get('phone_otp.9876543210'), 1);
    $try = fn () => $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9876543210', 'otp' => $code, 'role' => $role], $headers)
        ->json('errors.otp.0');

    expect($try())->toBe($wrong);
    Cache::forget('phone_otp.9876543210');
    expect($try())->toBe($expired);
})->with([
    'karigar app that names no language' => [['X-App' => 'worker'], 'worker', 'OTP गलत है। SMS में आया कोड फिर से डालें।', 'यह OTP पुराना हो गया है। नया पाने के लिए OTP दोबारा भेजें।'],
    'karigar app in Hinglish' => [['X-App' => 'worker', 'X-Locale' => 'hinglish'], 'worker', 'OTP galat hai. SMS mein aaya code phir se daalein.', 'Yeh OTP purana ho gaya hai. Naya paane ke liye OTP dobara bhejein.'],
    'karigar app in English' => [['X-App' => 'worker', 'X-Locale' => 'en'], 'worker', 'Wrong OTP. Type the code from the SMS again.', 'This OTP is too old. Tap Resend OTP to get a new one.'],
    'employer app' => [['X-App' => 'employer'], 'employer', 'Wrong OTP. Type the code from the SMS again.', 'This OTP is too old. Tap Resend OTP to get a new one.'],
    'an unknown language' => [['X-App' => 'employer', 'X-Locale' => 'xx'], 'employer', 'Wrong OTP. Type the code from the SMS again.', 'This OTP is too old. Tap Resend OTP to get a new one.'],
]);

it('has the sign-in messages in every language', function () {
    $keys = array_keys(require lang_path('en/otp.php'));

    foreach (SetLocale::SUPPORTED as $locale) {
        expect(array_keys(require lang_path("$locale/otp.php")))->toBe($keys);
    }
});

it('sends a number to its own app instead of signing it in where nothing works', function (UserRole $has, string $app, string $locale, string $message) {
    config(['services.msg91.test_phone' => '9000000001', 'services.msg91.test_otp' => '1234']);
    User::factory()->create(['role' => $has->value, 'phone' => '9000000001']);
    $verify = fn (string $role) => $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9000000001', 'otp' => '1234', 'role' => $role], ['X-Locale' => $locale]);

    $verify($app)->assertUnprocessable()->assertJsonPath('errors.otp.0', $message);
    expect(PersonalAccessToken::count())->toBe(0);
    $verify($has->value)->assertOk();
})->with([
    'employer in the karigar app' => [UserRole::Employer, 'worker', 'hinglish', 'Is number se employer account bana hai. Super Karigar Employer app kholein, ya yahan doosra number daalein.'],
    'karigar in the employer app' => [UserRole::Worker, 'employer', 'en', 'This number has a karigar account. Use the Super Karigar app, or another number here.'],
]);
