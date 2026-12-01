<?php

namespace App\Http\Middleware;

use App\Support\ApiHits;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts API calls once the answer has gone out, so the caller never waits on
 * the write. Global, so refused, throttled and unmatched calls count too.
 */
class TrackApiHits
{
    private const STARTED = 'api_hit_started';

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            $request->attributes->set(self::STARTED, microtime(true));
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        // Kept on the request: terminate() runs on a fresh middleware instance.
        $started = $request->attributes->get(self::STARTED);

        if ($started !== null) {
            ApiHits::record($request, $response, (int) round((microtime(true) - $started) * 1000));
        }
    }
}
