<?php

namespace App\Notifications;

use App\Models\JobApplication;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\TemplatedMailChannel;
use App\Notifications\Messages\FcmMessage;
use App\Notifications\Messages\TemplatedMailMessage;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class InterviewScheduledNotification extends Notification
{
    use Queueable;

    /**
     * @param  \DateTimeInterface|null  $previousAt  set when an already booked
     *                                               interview was moved
     */
    public function __construct(
        public JobApplication $application,
        public ?\DateTimeInterface $previousAt = null,
        // Same time, new mode or note: "Interview details changed", not a
        // second "Interview scheduled" (QA 4 Dec 2026).
        public bool $detailsChanged = false,
    ) {}

    public function title(): string
    {
        return match (true) {
            $this->previousAt !== null => __('Interview time changed'),
            $this->detailsChanged => __('Interview details changed'),
            default => __('Interview scheduled'),
        };
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class, TemplatedMailChannel::class];
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return FcmMessage::create(
            $this->title(),
            $this->line(),
            [
                'type' => 'application.interview',
                'application_id' => $this->application->id,
                'url' => '/worker/applications',
            ],
        );
    }

    public function toTemplatedMail(object $notifiable): TemplatedMailMessage
    {
        $job = $this->application->job;

        return TemplatedMailMessage::create('interview_scheduled', [
            'worker_name' => $this->application->worker->name,
            'employer_name' => $job->employer?->name ?? '',
            'job_title' => $job->title,
            'job_location' => trim(implode(', ', array_filter([$job->city, $job->state]))),
            // Spelled out in full, unlike the push, which only has room for
            // "12 Sep, 4:00 PM". An interview time read off an email hours
            // later needs the weekday and the year to be unambiguous.
            'interview_at' => $this->application->interview_at?->format('l, d M Y, g:i A') ?? '—',
            'interview_mode' => $this->modeLabel(),
            'action_url' => url('/worker/applications'),
        ]);
    }

    private function modeLabel(): string
    {
        return JobApplication::interviewModeLabel($this->application->interview_mode);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'application.interview',
            'application_id' => $this->application->id,
            'job_listing_id' => $this->application->job_listing_id,
            'job_title' => $this->application->job->title,
            'interview_at' => $this->application->interview_at?->toIso8601String(),
            'interview_mode' => $this->application->interview_mode,
            'rescheduled' => $this->previousAt !== null,
            'details_changed' => $this->detailsChanged,
            'interview_note' => $this->application->interview_note,
            'title' => $this->title(),
            'previous_interview_at' => $this->previousAt !== null ? Carbon::instance($this->previousAt)->toIso8601String() : null,
            'message' => $this->line(),
            'url' => '/worker/applications',
        ];
    }

    private function line(): string
    {
        $when = $this->application->interview_at?->format('d M, g:i A') ?? '—';

        $line = $this->previousAt !== null
            ? __('Interview for ":job" moved from :old to :when.', [
                'job' => $this->application->job->title,
                'old' => Carbon::instance($this->previousAt)->format('d M, g:i A'),
                'when' => $when,
            ])
            : __('Interview for ":job" on :when.', [
                'job' => $this->application->job->title,
                'when' => $when,
            ]);

        // How, and the employer's note: the alert said neither (QA 4 Dec 2026).
        $line .= ' '.$this->modeLabel().'.';
        if (filled($this->application->interview_note)) {
            $line .= ' '.__('Note: :note', ['note' => $this->application->interview_note]);
        }

        return $line;
    }
}
