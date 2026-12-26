<?php

use App\Enums\UserRole;
use App\Models\AdminRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;

uses(RefreshDatabase::class);

/** An admin who has not set up two-factor sign-in yet. */
function adminWithoutTwoFactor(): User
{
    return User::factory()->create(['role' => UserRole::Admin, 'admin_role_id' => AdminRole::superRole()->id]);
}

it('takes an admin from the password to a working panel, and asks for the code at the next sign-in', function () {
    $admin = adminWithoutTwoFactor();
    $credentials = ['email' => $admin->email, 'password' => 'password'];

    // The password signs them in, and leads to the setup without asking for it again.
    $this->post(route('login.store'), $credentials)->assertRedirect(route('admin.kyc.index'));
    $this->get(route('admin.kyc.index'))->assertRedirect(route('security.edit'));
    $this->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('requiredForAdmin', true)
            ->where('twoFactorEnabled', false));

    // Starting the setup is not enough: the panel opens after a code from the phone.
    $this->post(route('two-factor.enable'))->assertSessionHasNoErrors();
    $this->get(route('admin.overview'))->assertRedirect(route('security.edit'));

    $phone = app(Google2FA::class);
    $secret = Fortify::currentEncrypter()->decrypt($admin->fresh()->two_factor_secret);

    $this->post(route('two-factor.confirm'), ['code' => $phone->getCurrentOtp($secret)])->assertSessionHasNoErrors();
    $this->get(route('admin.overview'))->assertOk();

    // Next sign-in: the password alone no longer signs them in.
    $this->post(route('logout'));
    $this->post(route('login.store'), $credentials)->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
    $this->get(route('admin.overview'))->assertRedirect(route('login'));

    // Each code works once, so this is the phone's next one.
    $this->post(route('two-factor.login.store'), ['code' => $phone->oathTotp($secret, $phone->getTimestamp() + 1)])
        ->assertRedirect(route('admin.overview'));
    $this->assertAuthenticatedAs($admin);
    $this->get(route('admin.overview'))->assertOk();

    // With it on, the settings ask for the password again before any change.
    $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));
});

it('asks an admin who was already signed in for their password first, and says why', function () {
    $this->actingAs(adminWithoutTwoFactor())
        ->get(route('admin.overview'))
        ->assertRedirect(route('security.edit'));
    $this->get(route('security.edit'))->assertRedirect(route('password.confirm'));

    $this->get(route('password.confirm'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->hasFlash('toast.message', 'Turn on two-factor sign-in to open the admin panel.'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('security.edit'));
    $this->get(route('security.edit'))->assertOk();
});

it('lets an admin with two-factor sign-in on into the admin panel', function () {
    $this->actingAs(superAdmin())
        ->get(route('admin.overview'))
        ->assertOk();
});

it('keeps the numbers on the dashboard closed as well', function () {
    // This role cannot open the Overview, so its admin home is /dashboard. The setup was
    // started but no code was entered, which does not count as on.
    $admin = roleAdmin(['kyc' => 'view']);
    $admin->forceFill(['two_factor_confirmed_at' => null])->save();

    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('security.edit'));
});

it('answers a background request with a refusal, not a page', function () {
    $this->actingAs(adminWithoutTwoFactor())
        ->getJson(route('admin.push-notifications.workers'))
        ->assertForbidden()
        ->assertJson(['code' => 'two_factor_required']);
});

it('closes the panel when an admin removes the old phone, until the new one is set up', function () {
    $this->actingAs(superAdmin())
        ->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))
        ->assertRedirect();

    $this->get(route('admin.overview'))->assertRedirect(route('security.edit'));
});

it('does not let a phone code open an admin account on the web', function () {
    superAdmin(['phone' => '9812345670']);

    $this->post(route('otp.send'), ['phone' => '9812345670'])->assertSessionHasNoErrors();

    $this->post('/employer/otp/verify', ['phone' => '9812345670', 'otp' => Cache::get('phone_otp.9812345670')])
        ->assertSessionHasErrors(['otp' => 'This number belongs to an admin account. Admins sign in with their email and password.']);

    $this->assertGuest();
});

it('does not give the apps a token for an admin account', function () {
    $admin = superAdmin(['phone' => '9812345670']);

    $this->postJson('/api/v1/auth/otp/send', ['phone' => '9812345670'])->assertOk();

    $this->postJson('/api/v1/auth/otp/verify', [
        'phone' => '9812345670',
        'otp' => Cache::get('phone_otp.9812345670'),
        'role' => 'employer',
    ])
        ->assertUnprocessable()
        ->assertJsonPath('errors.otp.0', 'This number belongs to an admin account. Admins sign in with their email and password.');

    expect($admin->tokens()->count())->toBe(0);
});

it('shows on the team page who has not set it up', function () {
    $pending = adminWithoutTwoFactor();
    $ready = superAdmin();

    $this->actingAs($ready)
        ->get(route('admin.team.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('admins', function ($admins) use ($pending, $ready) {
                $on = collect($admins)->pluck('two_factor', 'id');

                return $on[$pending->id] === false && $on[$ready->id] === true;
            }));
});

it('lets a super admin reset another admin\'s two-factor sign-in for a lost phone', function () {
    $other = superAdmin();

    $this->actingAs(superAdmin())
        ->post(route('admin.team.reset-two-factor', $other))
        ->assertSessionHas('success');

    expect($other->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

it('refuses to reset your own two-factor sign-in from the team page', function () {
    $super = superAdmin();

    $this->actingAs($super)
        ->post(route('admin.team.reset-two-factor', $super))
        ->assertSessionHas('error');

    expect($super->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

it('refuses to let a smaller role reset a super admin', function () {
    $super = superAdmin();

    $this->actingAs(roleAdmin(['admins' => 'manage', 'jobs' => 'view']))
        ->post(route('admin.team.reset-two-factor', $super))
        ->assertSessionHas('error');

    expect($super->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

it('resets it from the server console, for an admin account only', function () {
    $admin = superAdmin();
    $karigar = User::factory()->withTwoFactor()->create(['role' => UserRole::Worker]);

    $this->artisan('admin:two-factor-reset', ['email' => $admin->email])->assertSuccessful();
    $this->artisan('admin:two-factor-reset', ['email' => $karigar->email])->assertFailed();

    expect($admin->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse()
        ->and($karigar->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});
