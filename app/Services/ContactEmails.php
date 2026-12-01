<?php

namespace App\Services;

use App\Mail\TemplatedMail;
use App\Models\ContactEmailVerification;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * The contact email on a job must be one the employer can read: a 6-digit
 * code goes to it and comes back through the app. The account's own verified
 * email needs no code. Proved emails stay proved for the whole employer
 * account, so team members share them.
 */
class ContactEmails
{
    public const CODE_MINUTES = 10;

    /** Seconds before another code can go to the same email. */
    public const RESEND_AFTER = 60;

    public const MAX_ATTEMPTS = 5;

    public static function normalize(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    public static function isVerified(User $account, ?string $email): bool
    {
        $email = self::normalize((string) $email);

        if ($email === '') {
            return false;
        }

        $account = $account->employerAccount();

        if ($account->email_verified_at !== null && self::normalize((string) $account->email) === $email) {
            return true;
        }

        return ContactEmailVerification::where('user_id', $account->id)
            ->where('email', $email)
            ->whereNotNull('verified_at')
            ->exists();
    }

    /**
     * Send a code. Returns the seconds to wait when one just went.
     */
    public static function sendCode(User $account, string $email): int
    {
        $account = $account->employerAccount();
        $email = self::normalize($email);
        $row = ContactEmailVerification::firstOrNew(['user_id' => $account->id, 'email' => $email]);

        if ($row->sent_at !== null && $row->sent_at->diffInSeconds(now()) < self::RESEND_AFTER) {
            return max(1, self::RESEND_AFTER - (int) $row->sent_at->diffInSeconds(now()));
        }

        $code = (string) random_int(100000, 999999);

        $row->fill([
            'code_hash' => Hash::make($code),
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
            'attempts' => 0,
        ])->save();

        $app = e((string) config('app.name'));

        Mail::to($email)->queue(new TemplatedMail(
            __(':code is your :app email verification code', ['code' => $code, 'app' => config('app.name')]),
            '<p>'.e(__('Use this code to verify the contact email on your job post:')).'</p>'
            .'<p style="font-size:28px;font-weight:700;letter-spacing:6px">'.$code.'</p>'
            .'<p>'.e(__('It works for :minutes minutes. If you did not ask for it, ignore this email.', ['minutes' => self::CODE_MINUTES])).'</p>'
            .'<p>'.$app.'</p>',
        ));

        return 0;
    }

    /**
     * Check a code. Returns why it failed, or null when the email is now verified.
     */
    public static function verify(User $account, string $email, string $code): ?string
    {
        $account = $account->employerAccount();
        $row = ContactEmailVerification::where('user_id', $account->id)
            ->where('email', self::normalize($email))
            ->first();

        if ($row?->verified_at !== null) {
            return null;
        }

        if ($row === null || $row->code_hash === null || $row->expires_at === null || $row->expires_at->isPast()) {
            return __('That code has expired. Ask for a new one.');
        }

        if ($row->attempts >= self::MAX_ATTEMPTS) {
            return __('Too many wrong tries. Ask for a new code.');
        }

        if (! Hash::check($code, $row->code_hash)) {
            $row->increment('attempts');

            return __('That code is not right.');
        }

        $row->update(['verified_at' => now(), 'code_hash' => null, 'expires_at' => null]);

        return null;
    }
}
