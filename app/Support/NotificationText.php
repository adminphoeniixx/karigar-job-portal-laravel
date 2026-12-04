<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * A karigar's alert in their own language. Alerts are stored in English when
 * they are sent; this rebuilds the title and message from the stored data
 * when they are shown (app API, web Notifications page) and when the push
 * goes out. In Hindi the app used to patch the English with a regex, which
 * mangled the newer messages ("आवेदन not selected this time…") and left
 * every other language in English (QA 4 Dec 2026).
 *
 * Kinds it doesn't know (employer alerts, older wording) keep the stored text.
 * The strings are in lang/{locale}/worker_alerts.php.
 */
class NotificationText
{
    /**
     * @param  array<string, mixed>  $data  a notification's stored data
     * @return array{title: string|null, message: string}
     */
    public static function render(array $data, ?string $locale): array
    {
        $stored = [
            'title' => NotificationTitle::for($data),
            'message' => (string) ($data['message'] ?? ''),
        ];

        $locale = (string) $locale;
        if ($locale === '' || $locale === 'en' || ! is_file(lang_path($locale.'/worker_alerts.php'))) {
            return $stored;
        }

        try {
            $localized = self::localized($data, $stored['message'], $locale);
        } catch (Throwable) {
            $localized = null;
        }

        return $localized === null ? $stored : [
            'title' => $localized['title'] ?? $stored['title'],
            'message' => $localized['message'] ?? $stored['message'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{title?: string|null, message?: string}|null
     */
    private static function localized(array $data, string $message, string $locale): ?array
    {
        $t = fn (string $key, array $replace = []) => trans('worker_alerts.'.$key, $replace, $locale);
        $job = (string) ($data['job_title'] ?? '');
        $type = (string) ($data['type'] ?? '');

        switch ($type) {
            case 'application.accepted':
                $offer = is_array($data['offer'] ?? null) ? $data['offer'] : [];
                $details = array_filter([
                    filled($offer['wage_label'] ?? null)
                        ? str_replace('/ month', $t('per_month'), (string) $offer['wage_label'])
                        : null,
                    filled($offer['start_date_label'] ?? null) ? $t('joining', ['date' => $offer['start_date_label']]) : null,
                ]);
                $employer = $offer['employer_name']
                    ?? (preg_match('/^(.+) hired you for "/u', $message, $m) ? $m[1] : null);

                return [
                    'title' => $t('hired_title'),
                    'message' => $employer === null ? null : $t('hired_message', ['employer' => $employer, 'job' => $job])
                        .($details ? ' '.implode(' · ', $details) : ''),
                ];

            case 'application.rejected':
                return ['title' => $t('rejected_title'), 'message' => $t('rejected_message', ['job' => $job])];

            case 'application.shortlisted':
                return ['title' => $t('shortlisted_title'), 'message' => $t('shortlisted_message', ['job' => $job])];

            case 'application.interview':
                $when = self::when($data['interview_at'] ?? null, 'd M, g:i A', $locale);
                // How, and the employer's note, like the English.
                $how = array_key_exists('details_changed', $data)
                    ? ' '.$t('mode_'.(in_array($data['interview_mode'] ?? null, ['phone', 'video'], true) ? $data['interview_mode'] : 'site'))
                        .(in_array($locale, ['hi', 'mr', 'bn'], true) ? '।' : '.')
                        .(filled($data['interview_note'] ?? null) ? ' '.$t('note', ['note' => $data['interview_note']]) : '')
                    : '';
                if ($data['rescheduled'] ?? false) {
                    return [
                        'title' => $t('interview_changed_title'),
                        'message' => $t('interview_changed_message', [
                            'job' => $job,
                            'old' => self::when($data['previous_interview_at'] ?? null, 'd M, g:i A', $locale),
                            'when' => $when,
                        ]).$how,
                    ];
                }

                return [
                    'title' => $t(($data['details_changed'] ?? false) ? 'interview_details_title' : 'interview_title'),
                    'message' => $t('interview_message', ['job' => $job, 'when' => $when]).$how,
                ];

            case 'application.interview_cancelled':
                return [
                    'title' => $t('interview_cancelled_title'),
                    'message' => $t('interview_cancelled_message', [
                        'job' => $job,
                        'when' => self::when($data['previous_interview_at'] ?? null, 'd M, g:i A', $locale),
                    ]),
                ];

            case 'application.interview_reminder':
                // The employer gets this kind too ("Interview with Ravi …").
                if (str_starts_with($message, 'Interview with ')) {
                    return null;
                }
                $when = self::when($data['interview_at'] ?? null, 'g:i A', $locale);
                $line = match ($data['interview_mode'] ?? null) {
                    'phone' => $t('reminder_phone', ['job' => $job, 'when' => $when]),
                    'video' => $t('reminder_video', ['job' => $job, 'when' => $when]),
                    default => preg_match('/ at (.+)\. Please reach a little early\.$/u', $message, $m)
                        && ! preg_match('/^\d{1,2}:\d{2} [AP]M$/', $m[1])
                        ? $t('reminder_site_at', ['job' => $job, 'when' => $when, 'place' => self::afterTime($m[1])])
                        : $t('reminder_site', ['job' => $job, 'when' => $when]),
                };

                return ['title' => $t('reminder_title'), 'message' => $line];

            case 'job.posted':
                $place = preg_match('/^New job posted: ".+" in (.+)\.$/u', $message, $m) ? $m[1] : null;

                return [
                    'title' => $t('job_posted_title'),
                    'message' => $place !== null
                        ? $t('job_posted_message_in', ['job' => $job, 'place' => $place])
                        : $t('job_posted_message', ['job' => $job]),
                ];

            case 'job.invite':
                $employer = preg_match('/^(.+) invited you to apply for "/u', $message, $m) ? $m[1] : null;

                return [
                    'title' => $t('invite_title'),
                    'message' => $employer !== null ? $t('invite_message', ['employer' => $employer, 'job' => $job]) : null,
                ];

            case 'chat.message':
                // The message is what the employer typed; only a missing
                // sender name needs words.
                return filled($data['sender'] ?? null) ? null : ['title' => $t('message_title')];

            case 'kyc.reviewed':
                if (($data['status'] ?? null) === 'verified') {
                    // An employer's "Your business is verified…" stays as is.
                    return str_starts_with($message, 'Your documents are verified')
                        ? ['title' => $t('kyc_verified_title'), 'message' => $t('kyc_verified_message')]
                        : null;
                }

                return [
                    'title' => $t('kyc_rejected_title'),
                    'message' => filled($data['remarks'] ?? null) ? $t('kyc_rejected_message', ['reason' => $data['remarks']]) : null,
                ];
        }

        return null;
    }

    /**
     * An interview time as stored: Indian wall-clock, never converted.
     */
    private static function when(mixed $iso, string $format, string $locale): string
    {
        if (! is_string($iso) || $iso === '') {
            return '—';
        }

        $at = Carbon::parse($iso);

        // Carbon has no Hinglish; Roman text reads best with English months.
        return $locale === 'hinglish'
            ? $at->format($format)
            : $at->locale($locale)->translatedFormat($format);
    }

    /**
     * The stored reminder reads "… today at 4:00 PM at Gate 2, Jaipur. …";
     * the first " at " match may still carry the time.
     */
    private static function afterTime(string $place): string
    {
        return preg_replace('/^\d{1,2}:\d{2} [AP]M at /', '', $place) ?? $place;
    }
}
