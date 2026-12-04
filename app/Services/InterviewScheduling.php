<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\JobStatus;
use App\Models\JobApplication;
use App\Notifications\InterviewCancelledNotification;
use App\Notifications\InterviewScheduledNotification;

/**
 * Booking, moving and cancelling an applicant's interview, for the app API
 * and the web panel alike.
 *
 * Moving a booked interview tells the karigar the old and the new time; the
 * day's reminder and AI call follow the new time (the model clears the
 * reminder mark, and a call booked for the old time cancels itself as
 * interview_moved).
 */
final class InterviewScheduling
{
    /**
     * Why an interview can't be booked or moved, or null when it can: only
     * an open application on a live job (QA 4 Dec 2026: closed jobs and
     * hired or withdrawn applicants still offered it).
     */
    public static function refusal(JobApplication $application): ?string
    {
        $application->loadMissing('job');

        return match (true) {
            $application->status !== ApplicationStatus::Pending => __('This application is closed, so an interview can’t be set.'),
            $application->job?->status !== JobStatus::Active => __('This job is closed, so an interview can’t be set.'),
            default => null,
        };
    }

    /**
     * @return bool true when an existing interview was moved
     */
    public static function schedule(JobApplication $application, string $at, string $mode, ?string $note = null): bool
    {
        $previous = $application->interview_at;
        $previousMode = $application->interview_mode;
        $previousNote = $application->interview_note;

        $application->update([
            'interview_at' => $at,
            'interview_mode' => $mode,
            'interview_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            // Interviewing implies the applicant is shortlisted.
            'shortlisted_at' => $application->shortlisted_at ?? now(),
        ]);

        $rescheduled = $previous !== null && ! $previous->equalTo($application->interview_at);
        $detailsChanged = $previous !== null && ! $rescheduled
            && ($previousMode !== $application->interview_mode || $previousNote !== $application->interview_note);

        // Saved again with nothing changed: nothing to tell the karigar.
        if ($previous !== null && ! $rescheduled && ! $detailsChanged) {
            return false;
        }

        $application->loadMissing('job.employer', 'worker');
        $application->worker->notify(new InterviewScheduledNotification($application, $rescheduled ? $previous : null, $detailsChanged));

        return $rescheduled;
    }

    /**
     * Back to the shortlisted stage. A booked reminder call is cancelled by
     * the model.
     */
    public static function cancel(JobApplication $application): void
    {
        $wasAt = $application->interview_at;

        $application->update([
            'interview_at' => null,
            'interview_mode' => null,
            'interview_note' => null,
        ]);

        // Tell the karigar, or their card keeps the old slot.
        if ($wasAt !== null) {
            $application->loadMissing('job', 'worker');
            $application->worker->notify(new InterviewCancelledNotification($application, $wasAt));
        }
    }
}
