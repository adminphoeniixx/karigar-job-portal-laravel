<?php

use App\Http\Controllers\Settings\DeviceController;
use App\Http\Controllers\Settings\NotificationPreferenceController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    // Signed-in users who do not know their current password email themselves a reset link.
    Route::post('settings/security/reset-link', [SecurityController::class, 'sendResetLink'])
        ->name('security.reset-link');

    // The apps' alert switches (17 Dec 2026).
    Route::get('settings/notifications', [NotificationPreferenceController::class, 'edit'])->name('notification-preferences.edit');
    Route::patch('settings/notifications', [NotificationPreferenceController::class, 'update'])->name('notification-preferences.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    // Phones and browsers signed in to this account (QA 17 Dec 2026).
    Route::get('settings/devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::delete('settings/devices/app', [DeviceController::class, 'destroyAllApps'])->name('devices.app.destroy-all');
    Route::delete('settings/devices/app/{token}', [DeviceController::class, 'destroyApp'])->whereNumber('token')->name('devices.app.destroy');
    Route::delete('settings/devices/browser/{session}', [DeviceController::class, 'destroyBrowser'])->name('devices.browser.destroy');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
