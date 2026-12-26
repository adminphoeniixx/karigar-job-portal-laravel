<?php

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

it('lets a signed-in admin email themselves a reset link from the security page', function () {
    Notification::fake();
    $admin = superAdmin();

    $this->actingAs($admin)
        ->post('/settings/security/reset-link')
        ->assertRedirect();

    Notification::assertSentTo($admin, ResetPassword::class);
});

it('never sends the security page reset link to another account', function () {
    Notification::fake();
    $admin = superAdmin();
    $other = superAdmin();

    $this->actingAs($admin)->post('/settings/security/reset-link');

    Notification::assertNotSentTo($other, ResetPassword::class);
});

it('needs a login before a reset link can be requested from the security page', function () {
    Notification::fake();

    $this->post('/settings/security/reset-link')->assertRedirect('/login');

    Notification::assertNothingSent();
});

it('lets the super admin send their own reset link from the admin team page', function () {
    Notification::fake();
    $admin = superAdmin();

    $this->actingAs($admin)
        ->post("/admin/team/{$admin->id}/reset-link")
        ->assertSessionHas('success');

    Notification::assertSentTo($admin, ResetPassword::class);
});
