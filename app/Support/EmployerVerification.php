<?php

namespace App\Support;

use App\Enums\KycStatus;
use App\Models\Setting;
use App\Models\User;

/**
 * Employers must be verified before a job goes live. Saving drafts, browsing
 * workers and everything else stays open; only publishing waits for an admin
 * to approve the business documents.
 *
 * Admins can lift the rule (Settings → "Employers must be verified to post"),
 * and it lifts itself while the whole verification feature is switched off.
 *
 * Opening karigar numbers in the Karigar Database can wait for it too: its own
 * switch, off until an admin turns it on (a plan alone opens them otherwise).
 */
class EmployerVerification
{
    public const UNLOCK_KEY = 'employer_unlock_verification_required';

    public static function required(): bool
    {
        return Setting::bool('kyc_verification_enabled', true)
            && Setting::bool('employer_verification_required', (bool) config('services.kyc.employer_required', true));
    }

    /**
     * not_submitted, pending, rejected or verified.
     */
    public static function status(User $account): string
    {
        return $account->kyc?->status->value ?? 'not_submitted';
    }

    /**
     * Why this account may not publish a job yet, or null when it may.
     */
    public static function blockMessage(User $account): ?string
    {
        if (! self::required()) {
            return null;
        }

        return match (self::status($account)) {
            KycStatus::Verified->value => null,
            KycStatus::Pending->value => __('Your documents are being checked, usually within one working day. You can post jobs as soon as they are approved.'),
            KycStatus::Rejected->value => __('Your business verification was not approved. See the reason, correct the documents and submit again to post jobs.'),
            default => __('Verify your business once to post jobs. Keep your Aadhaar and PAN card ready (a company needs only its PAN). GST is optional.'),
        };
    }

    /**
     * Why this account may not open a karigar's number yet, or null when it may.
     */
    public static function unlockBlockMessage(User $account): ?string
    {
        if (! Setting::bool('kyc_verification_enabled', true) || ! Setting::bool(self::UNLOCK_KEY, false)) {
            return null;
        }

        return match (self::status($account)) {
            KycStatus::Verified->value => null,
            KycStatus::Pending->value => __('Your business verification is under review. You can open karigar numbers once it is approved.'),
            KycStatus::Rejected->value => __('Your business verification was not approved. Fix the documents and submit again to open karigar numbers.'),
            default => __('Verify your business to open karigar numbers. GST is not compulsory.'),
        };
    }

    /**
     * The block the employer app and web read to show the right nudge.
     *
     * @return array{required: bool, status: string, can_post_jobs: bool, message: ?string}
     */
    public static function summary(User $account): array
    {
        $message = self::blockMessage($account);

        return [
            'required' => self::required(),
            'status' => self::status($account),
            'can_post_jobs' => $message === null,
            'message' => $message,
        ];
    }
}
