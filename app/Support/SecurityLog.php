<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What the security checks stopped, for Admin → Security (14 Dec 2026):
 * uploads refused as unsafe, OTP requests and codes refused, numbers locked
 * after wrong codes, and requests stopped by a rate limit.
 *
 * The same caller hitting the same check again within MERGE_MINUTES adds to
 * the row's count, so a bot retrying all day is one growing row, not
 * thousands. Uploads are kept one row each (each file has its own reason).
 * Recording never breaks the request it is recording.
 */
class SecurityLog
{
    public const TABLE = 'security_events';

    public const KEEP_DAYS = 90;

    public const MERGE_MINUTES = 10;

    public const UPLOAD_REFUSED = 'upload_refused';

    public const OTP_SEND_BLOCKED = 'otp_send_blocked';

    public const OTP_VERIFY_BLOCKED = 'otp_verify_blocked';

    public const OTP_LOCKED = 'otp_locked';

    public const RATE_LIMITED = 'rate_limited';

    public const TYPES = [
        self::UPLOAD_REFUSED,
        self::OTP_SEND_BLOCKED,
        self::OTP_VERIFY_BLOCKED,
        self::OTP_LOCKED,
        self::RATE_LIMITED,
    ];

    /**
     * @param  array<string, mixed>  $detail
     */
    public static function record(string $type, array $detail = [], ?string $phone = null, ?Request $request = null): void
    {
        try {
            $request ??= request();
            $now = Carbon::now();
            $row = [
                'type' => $type,
                'user_id' => self::userId($request),
                'ip' => $request?->ip(),
                'phone' => $phone !== null ? mb_substr($phone, 0, 20) : null,
                'route' => $request ? mb_substr($request->method().' '.($request->route()?->uri() ?? $request->path()), 0, 191) : null,
                'app' => $request ? MobileApps::appFor($request) : null,
            ];

            if ($type !== self::UPLOAD_REFUSED) {
                $merged = DB::table(self::TABLE)
                    ->where($row)
                    ->where('last_at', '>=', $now->copy()->subMinutes(self::MERGE_MINUTES))
                    ->orderByDesc('id')
                    ->limit(1)
                    ->update(['count' => DB::raw('"count" + 1'), 'last_at' => $now]);

                if ($merged > 0) {
                    return;
                }
            }

            DB::table(self::TABLE)->insert($row + [
                'detail' => $detail === [] ? null : json_encode($detail),
                'count' => 1,
                'first_at' => $now,
                'last_at' => $now,
            ]);
        } catch (Throwable $e) {
            Log::warning('Security event not recorded: '.$e->getMessage(), ['type' => $type]);
        }
    }

    public static function prune(int $days = self::KEEP_DAYS): int
    {
        return DB::table(self::TABLE)->where('last_at', '<', Carbon::now()->subDays($days))->delete();
    }

    private static function userId(?Request $request): ?int
    {
        try {
            $id = $request?->user()?->getAuthIdentifier() ?? auth()->id();
        } catch (Throwable) {
            return null;
        }

        return is_numeric($id) ? (int) $id : null;
    }
}
