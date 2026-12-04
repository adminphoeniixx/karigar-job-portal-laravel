<?php

namespace App\Support;

/**
 * The bold first line of an alert in the Alerts list: the stored title, or
 * for alerts saved without one, the title their push had. The list showed
 * only the message, so "Not selected this time" or the chat sender's name
 * never appeared there (QA 3 Dec 2026). Used by the app API and the web.
 */
class NotificationTitle
{
    /**
     * @param  array<string, mixed>  $data  a notification's stored data
     */
    public static function for(array $data): ?string
    {
        if (filled($data['title'] ?? null)) {
            return (string) $data['title'];
        }

        $type = (string) ($data['type'] ?? '');

        return match (true) {
            $type === 'application.accepted' => __('You\'re hired! 🎉'),
            $type === 'application.rejected' => __('Not selected this time'),
            $type === 'application.interview' => match (true) {
                (bool) ($data['rescheduled'] ?? false) => __('Interview time changed'),
                (bool) ($data['details_changed'] ?? false) => __('Interview details changed'),
                default => __('Interview scheduled'),
            },
            $type === 'application.interview_cancelled' => __('Interview cancelled'),
            $type === 'application.interview_reminder' => __('Interview today'),
            $type === 'application.shortlisted' => __('You were shortlisted'),
            $type === 'application.received' => __('New applicant'),
            $type === 'job.posted' => __('New job posted'),
            $type === 'job.invite' => __('You have been invited to apply'),
            $type === 'chat.message' => filled($data['sender'] ?? null) ? (string) $data['sender'] : __('New message'),
            $type === 'kyc.reviewed' => ($data['status'] ?? null) === 'verified' ? __('You are verified') : __('Verification not approved'),
            $type === 'screening.completed' => ($data['awaiting_confirmation'] ?? false) ? __('Interview time proposed') : __('Screening call done'),
            $type === 'interview.reminder_call' => filled($data['outcome_label'] ?? null) ? (string) $data['outcome_label'] : __('Interview reminder call done'),
            $type === 'ai_credits.low' => __('AI call credits running low'),
            default => null,
        };
    }
}
