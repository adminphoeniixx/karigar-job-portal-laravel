<?php

namespace App\Http\Middleware;

use App\Support\WorkerSetup;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a karigar who has not finished "Set up your profile" there before
 * the dashboard, the job feed or any other karigar page (QA 17 Dec 2026), as
 * the app's registration does. Settings, logging out and the public pages
 * (job pages included) stay open.
 */
class EnsureWorkerSetup
{
    /** Pages that wait for setup. */
    private const GATED = ['dashboard', 'worker/*', 'messages', 'messages/*', 'notifications', 'kyc', 'kyc/*', 'reviews'];

    /** Open even before setup. */
    private const OPEN = ['worker/setup', 'kyc/digilocker/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(...self::GATED) && ! $request->is(...self::OPEN) && WorkerSetup::needed($request->user())) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => __('Finish setting up your profile first.'), 'code' => 'setup_required'], 409);
            }

            return redirect('/worker/setup');
        }

        // The last step of sign-up: the KYC page stays open, the rest waits.
        if ($request->is(...self::GATED) && ! $request->is('worker/setup', 'kyc', 'kyc/*') && WorkerSetup::kycNeeded($request->user())) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => __('Verify your Aadhaar to finish signing up.'), 'code' => 'kyc_required'], 409);
            }

            return redirect('/kyc');
        }

        return $next($request);
    }
}
