<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor sign-in is mandatory for admins (26 Dec 2026). Until it is on, the admin panel
 * and the dashboard send them to the security settings to set it up. Those settings, the
 * password check in front of them and logging out stay open.
 */
class EnsureAdminTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isAdmin() || $user->hasEnabledTwoFactorAuthentication()) {
            return $next($request);
        }

        $message = __('Turn on two-factor sign-in to open the admin panel.');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'code' => 'two_factor_required'], 403);
        }

        return redirect()->route('security.edit')->with('toast', ['type' => 'error', 'message' => $message]);
    }
}
