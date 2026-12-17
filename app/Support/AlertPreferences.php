<?php

namespace App\Support;

use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\TemplatedMailChannel;

/**
 * The alert switches from Settings (app and web): new applicants for an
 * employer, matching jobs for a karigar, and new messages. They were saved but
 * never obeyed (17 Dec 2026). Switched off, the alert still lands in the
 * Alerts list; only the push and the email stop.
 */
class AlertPreferences
{
    public const APPLICANTS = 'applicant_alerts';

    public const JOBS = 'job_alerts';

    public const MESSAGES = 'message_alerts';

    /** Defaults for someone who never saved a preference. */
    public const DEFAULTS = [
        'theme' => 'system',      // system | light | dark (the apps)
        self::APPLICANTS => true, // employer: new applications
        self::JOBS => true,       // karigar: new matching jobs
        self::MESSAGES => true,
    ];

    /** @return array<string, mixed> */
    public static function for(User $user): array
    {
        return array_merge(self::DEFAULTS, $user->preferences ?? []);
    }

    public static function wants(object $notifiable, string $key): bool
    {
        if (! $notifiable instanceof User) {
            return true;
        }

        return (self::for($notifiable)[$key] ?? true) !== false;
    }

    /**
     * The channels to use: all of them, or only the Alerts list while this
     * alert is switched off.
     *
     * @param  list<string>  $channels
     * @return list<string>
     */
    public static function channels(object $notifiable, string $key, array $channels): array
    {
        if (self::wants($notifiable, $key)) {
            return $channels;
        }

        return array_values(array_diff($channels, [FcmChannel::class, TemplatedMailChannel::class, 'mail']));
    }
}
