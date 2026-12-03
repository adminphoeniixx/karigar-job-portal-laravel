<?php

namespace App\Services;

use App\Models\JobApplication;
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
     * @return bool true when an existing interview was moved
     */
    public static function schedule(JobApplication $application, string $at, string $mode, ?string $note = null): bool
    {
        $previous = $application->interview_at;

        $application->update([
            'interview_at' => $at,
            'interview_mode' => $mode,
            'interview_note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            // Interviewing implies the applicant is shortlisted.
            'shortlisted_at' => $application->shortlisted_at ?? now(),
        ]);

        $rescheduled = $previous !== null && ! $previous->equalTo($application->interview_at);

        $application->loadMissing('job.employer', 'worker');
        $application->worker->notify(new InterviewScheduledNotification($application, $rescheduled ? $previous : null));

        return $rescheduled;
    }

    /**
     * Back to the shortlisted stage. A booked reminder call is cancelled by
     * the model.
     */
    public static function cancel(JobApplication $application): void
    {
        $application->update([
            'interview_at' => null,
            'interview_mode' => null,
            'interview_note' => null,
        ]);
    }
}
