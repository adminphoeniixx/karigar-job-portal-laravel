<?php

namespace App\Http\Middleware;

use App\Support\EmployerSetup;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends an employer who has not finished "Set up your profile" there before
 * the dashboard, job posting or any other employer page (QA 17 Dec 2026), as
 * the app does. Buying a plan or AI credits (the /pricing "Buy" flow), the
 * account settings, logging out and the public pages stay open.
 */
class EnsureEmployerSetup
{
    /** Pages that wait for setup. */
    private const GATED = ['dashboard', 'employer/*', 'messages', 'messages/*', 'notifications', 'kyc', 'kyc/*'];

    /** Open even before setup. */
    private const OPEN = ['employer/setup', 'employer/ai-credits', 'employer/ai-credits/*', 'kyc/digilocker/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(...self::GATED) && ! $request->is(...self::OPEN) && EmployerSetup::needed($request->user())) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => __('Finish setting up your profile first.'), 'code' => 'setup_required'], 409);
            }

            return redirect('/employer/setup');
        }

        // The last step of sign-up: the KYC page stays open, the rest waits.
        if ($request->is(...self::GATED) && ! $request->is('kyc', 'kyc/*', ...self::OPEN) && EmployerSetup::kycNeeded($request->user())) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => __('Send your documents to finish signing up.'), 'code' => 'kyc_required'], 409);
            }

            return redirect('/kyc');
        }

        return $next($request);
    }
}
