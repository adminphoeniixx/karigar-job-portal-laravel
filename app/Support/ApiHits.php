<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Counts every API call per minute, endpoint and caller (Admin → API Hits).
 * Counting must never break or fail a request, so errors are only reported.
 */
class ApiHits
{
    public const TABLE = 'api_hits';

    public const KEEP_DAYS = 7;

    /** Calls by one caller to one endpoint within a minute that count as a loop. */
    public const LOOP_THRESHOLD = 30;

    public static function record(Request $request, Response $response, int $ms): void
    {
        try {
            $user = $request->user() ?? ($request->bearerToken() !== null ? $request->user('sanctum') : null);
            $status = $response->getStatusCode();

            DB::table(self::TABLE)->upsert(
                [[
                    'minute' => Carbon::now()->startOfMinute()->format('Y-m-d H:i:s'),
                    'method' => Str::limit($request->method(), 8, ''),
                    'route' => self::routeKey($request),
                    'caller' => $user !== null ? 'u:'.$user->getAuthIdentifier() : 'ip:'.$request->ip(),
                    'app' => MobileApps::appFor($request) ?? '',
                    'user_id' => $user?->getAuthIdentifier(),
                    'hits' => 1,
                    'errors' => $status >= 400 ? 1 : 0,
                    'server_errors' => $status >= 500 ? 1 : 0,
                    'last_status' => $status,
                    'total_ms' => $ms,
                    'max_ms' => $ms,
                ]],
                ['minute', 'method', 'route', 'caller', 'app'],
                [
                    'hits' => DB::raw('api_hits.hits + excluded.hits'),
                    'errors' => DB::raw('api_hits.errors + excluded.errors'),
                    'server_errors' => DB::raw('api_hits.server_errors + excluded.server_errors'),
                    'last_status' => DB::raw('excluded.last_status'),
                    'total_ms' => DB::raw('api_hits.total_ms + excluded.total_ms'),
                    'max_ms' => DB::raw('CASE WHEN excluded.max_ms > api_hits.max_ms THEN excluded.max_ms ELSE api_hits.max_ms END'),
                ],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Drop counts older than the days kept.
     */
    public static function prune(int $days = self::KEEP_DAYS): int
    {
        return DB::table(self::TABLE)
            ->where('minute', '<', Carbon::now()->subDays($days)->format('Y-m-d H:i:s'))
            ->delete();
    }

    /**
     * The route pattern, so /jobs/1 and /jobs/2 count as one endpoint. An
     * address with no route is kept only for a caller with a token (an app
     * calling a wrong address), with its ids blanked; the rest are scanners.
     */
    private static function routeKey(Request $request): string
    {
        $uri = $request->route()?->uri();

        if ($uri === null) {
            if ($request->bearerToken() === null) {
                return '(unknown address)';
            }

            $uri = '(not found) '.preg_replace('#(?<=/)\d+(?=/|$)#', '{id}', $request->path());
        }

        return mb_substr($uri, 0, 191);
    }
}
