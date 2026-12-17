<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Support\AlertPreferences;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The apps' Settings → alert switches on the web (17 Dec 2026). The same
 * preferences the apps save, so a switch changed here holds in the app too.
 */
class NotificationPreferenceController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $preferences = AlertPreferences::for($user);

        return Inertia::render('settings/Notifications', [
            'role' => $user->isWorker() ? 'worker' : 'employer',
            'preferences' => [
                AlertPreferences::APPLICANTS => (bool) $preferences[AlertPreferences::APPLICANTS],
                AlertPreferences::JOBS => (bool) $preferences[AlertPreferences::JOBS],
                AlertPreferences::MESSAGES => (bool) $preferences[AlertPreferences::MESSAGES],
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            AlertPreferences::APPLICANTS => ['sometimes', 'boolean'],
            AlertPreferences::JOBS => ['sometimes', 'boolean'],
            AlertPreferences::MESSAGES => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $user->update(['preferences' => array_merge(AlertPreferences::for($user), $data)]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Preferences saved.')]);

        return back();
    }
}
