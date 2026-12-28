<?php

namespace App\Support;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits on OTP sign-in that an attacker cannot step around by switching
 * phone numbers or IP addresses (security pass, 7 Dec 2026).
 *
 * The OTP is 4 digits, so without a per-number cap a botnet could try all
 * 10,000 codes against one number; and without a per-IP cap one machine
 * could send OTP texts to thousands of numbers (SMS bombing, paid per text).
 * The older per number-and-IP limits in the controllers stay as they were.
 */
class OtpGuard
{
    /** OTP texts one number can receive in an hour, from anywhere. */
    public const SENDS_PER_NUMBER = 6;

    /** OTP texts one IP address can ask for in 10 minutes, to any numbers. */
    public const SENDS_PER_IP = 15;

    /** Wrong codes one number takes in 15 minutes before it is locked. */
    public const WRONG_PER_NUMBER = 8;

    /**
     * Seconds until another OTP may be sent, or null when it may go now.
     */
    public static function sendBlockedFor(string $phone, ?string $ip): ?int
    {
        foreach ([self::numberSendKey($phone) => self::SENDS_PER_NUMBER, self::ipSendKey($ip) => self::SENDS_PER_IP] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return RateLimiter::availableIn($key);
            }
        }

        return null;
    }

    public static function sent(string $phone, ?string $ip): void
    {
        RateLimiter::hit(self::numberSendKey($phone), 3600);
        RateLimiter::hit(self::ipSendKey($ip), 600);
    }

    /**
     * Seconds until this number may try a code again, or null.
     */
    public static function verifyBlockedFor(string $phone): ?int
    {
        $key = self::wrongKey($phone);

        return RateLimiter::tooManyAttempts($key, self::WRONG_PER_NUMBER)
            ? RateLimiter::availableIn($key)
            : null;
    }

    /**
     * Counts a wrong code. The same one again (tapping Verify a few times) is
     * no new guess and does not bring the lock closer.
     */
    public static function wrongCode(string $phone, string $code): void
    {
        $tried = Cache::get(self::triedKey($phone), []);

        if (in_array($code, $tried, true)) {
            return;
        }

        Cache::put(self::triedKey($phone), [...$tried, $code], 900);
        $attempts = RateLimiter::hit(self::wrongKey($phone), 900);

        // The wrong code that locks the number (Admin → Security).
        if ($attempts === self::WRONG_PER_NUMBER) {
            SecurityLog::record(SecurityLog::OTP_LOCKED, [
                'wrong_codes' => $attempts,
                'minutes' => 15,
            ], $phone);
        }
    }

    public static function signedIn(string $phone): void
    {
        RateLimiter::clear(self::wrongKey($phone));
        Cache::forget(self::triedKey($phone));
    }

    /** How long to wait, in words a karigar understands: minutes, not "813 seconds". */
    public static function waitMessage(int $seconds): string
    {
        $minutes = (int) ceil($seconds / 60);

        return $minutes <= 1 ? __('otp.wait_minute') : __('otp.wait_minutes', ['minutes' => $minutes]);
    }

    /**
     * The language to answer a sign-in in, before the account is known. The
     * apps send theirs in X-Locale. Older karigar builds send none: most
     * karigars use Hindi, and the message is no help in a language they do
     * not read.
     */
    public static function answerIn(Request $request): void
    {
        $asked = $request->header('X-Locale');
        $locale = in_array($asked, SetLocale::SUPPORTED, true)
            ? $asked
            : (MobileApps::appFor($request) === 'worker' ? 'hi' : config('app.locale'));

        app()->setLocale(Lang::has('otp.wrong', $locale, false) ? $locale : 'en');
    }

    private static function numberSendKey(string $phone): string
    {
        return 'otp-guard:send-number:'.$phone;
    }

    private static function ipSendKey(?string $ip): string
    {
        return 'otp-guard:send-ip:'.($ip ?? 'unknown');
    }

    private static function wrongKey(string $phone): string
    {
        return 'otp-guard:wrong:'.$phone;
    }

    private static function triedKey(string $phone): string
    {
        return 'otp-guard:tried:'.$phone;
    }
}
