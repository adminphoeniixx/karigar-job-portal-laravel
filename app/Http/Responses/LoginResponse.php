<?php

namespace App\Http\Responses;

use App\Enums\UserRole;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): RedirectResponse
    {
        $user = $request->user();

        // This admin goes on to set up two-factor sign-in (EnsureAdminTwoFactor). Those settings
        // ask for the password first, and it was typed a second ago.
        if ($user?->isAdmin() && ! $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->passwordConfirmed();
        }

        return redirect()->intended($this->homeFor($user?->role));
    }

    public static function homeFor(?UserRole $role): string
    {
        return match ($role) {
            UserRole::Employer => route('jobs.index'),
            UserRole::Admin => route('admin.kyc.index'),
            default => route('worker.profile.edit'),
        };
    }
}
