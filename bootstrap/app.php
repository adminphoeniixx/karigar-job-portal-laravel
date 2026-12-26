<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsureAdminTwoFactor;
use App\Http\Middleware\EnsureApplicantVisible;
use App\Http\Middleware\EnsureEmployerSetup;
use App\Http\Middleware\EnsureKycEnabled;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureWorkerSetup;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TrackApiHits;
use App\Support\SecurityLog;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The app never faces the internet directly: easypanel's proxy
        // terminates TLS and forwards plain HTTP with X-Forwarded-Proto. Until
        // this was here Laravel believed the scheme was the one it saw, so
        // every generated URL came out `http://` on an `https://` page —
        // including the Vite asset tags. Each of the ~48 assets then had to
        // bounce through a 301, enough of them came back 503, the JS bundle
        // never loaded, and Inertia mounted nothing. The whole panel rendered
        // as a blank cream page with no error in the console.
        //
        // `at: '*'` because the proxy's address is assigned by the platform
        // and changes; nothing can reach the container except through it.
        $middleware->trustProxies(at: '*');

        // Counts API calls for Admin → API Hits.
        $middleware->append(TrackApiHits::class);

        // Browser security headers on every response (7 Dec 2026).
        $middleware->append(SecurityHeaders::class);

        // An overall cap per account (or per IP when signed out) on top of
        // the tighter limits on single routes; see AppServiceProvider.
        $middleware->throttleApi('api');

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            ThrottleRequests::class.':web',
            HandleAppearance::class,
            SetLocale::class,
            EnsureActiveAccount::class,
            // Employers finish "Set up your profile" first (QA 17 Dec 2026).
            EnsureEmployerSetup::class,
            EnsureWorkerSetup::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
            'admin.access' => EnsureAdminAccess::class,
            'admin.two_factor' => EnsureAdminTwoFactor::class,
            'subscription' => EnsureActiveSubscription::class,
            'kyc.enabled' => EnsureKycEnabled::class,
            'applicant.visible' => EnsureApplicantVisible::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'razorpay/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // Every request a rate limit stopped (429) goes to Admin → Security;
        // returning nothing keeps Laravel's own 429 response.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            SecurityLog::record(SecurityLog::RATE_LIMITED, [
                'limit' => $e->getHeaders()['X-RateLimit-Limit'] ?? null,
                'retry_after' => $e->getHeaders()['Retry-After'] ?? null,
            ], request: $request);

            return null;
        });
    })->create();
