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

/**
 * The employer called off a booked interview. Without this the karigar's
 * card kept the old slot and they could travel to an interview that no
 * longer exists (QA, 3 Dec 2026).
 */
class InterviewCancelledNotification extends Notification
{
    use Queueable;

    public function __construct(public JobApplication $application, public \DateTimeInterface $wasAt) {}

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
            __('Interview cancelled'),
            $this->line(),
            [
                'type' => 'application.interview_cancelled',
                'application_id' => $this->application->id,
                'url' => '/worker/applications',
            ],
        );
    }

    public function toTemplatedMail(object $notifiable): TemplatedMailMessage
    {
        $job = $this->application->job;

        return TemplatedMailMessage::create('interview_cancelled', [
            'worker_name' => $this->application->worker->name,
            'employer_name' => $job->employer?->name ?? '',
            'job_title' => $job->title,
            'interview_at' => Carbon::instance($this->wasAt)->format('l, d M Y, g:i A'),
            'action_url' => url('/worker/applications'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'application.interview_cancelled',
            'title' => __('Interview cancelled'),
            'application_id' => $this->application->id,
            'job_listing_id' => $this->application->job_listing_id,
            'job_title' => $this->application->job->title,
            'previous_interview_at' => Carbon::instance($this->wasAt)->toIso8601String(),
            'message' => $this->line(),
            'url' => '/worker/applications',
        ];
    }

    private function line(): string
    {
        return __('The interview for ":job" on :when has been cancelled. Your application is still open.', [
            'job' => $this->application->job->title,
            'when' => Carbon::instance($this->wasAt)->format('d M, g:i A'),
        ]);
    }
}
