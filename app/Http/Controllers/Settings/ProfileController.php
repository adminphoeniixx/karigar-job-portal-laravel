<?php

namespace App\Http\Controllers\Settings;

use App\Enums\UserRole;
use App\Exceptions\AccountDeletionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Services\AccountDeletion;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            // What deleting the account takes with it, as the apps show before
            // they delete (GET /api/v1/account/deletion).
            'deletion' => $request->user()->role === UserRole::Admin ? null : app(AccountDeletion::class)->summary($request->user()),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account, the same way the apps do.
     */
    public function destroy(ProfileDeleteRequest $request, AccountDeletion $deletion): RedirectResponse
    {
        $user = $request->user();

        if (($reason = $deletion->blocker($user)) !== null) {
            return back()->withErrors(['password' => AccountDeletion::blockerMessage($reason)]);
        }

        try {
            $deletion->delete($user);
        } catch (AccountDeletionRefused $e) {
            return back()->withErrors(['password' => $e->getMessage()]);
        }

        // Not logout(): it saves a fresh remember token on the user, and saving
        // the deleted model would write the account straight back.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
