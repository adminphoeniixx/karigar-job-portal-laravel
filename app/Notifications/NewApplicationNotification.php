<?php

namespace App\Notifications;

use App\Models\JobApplication;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Messages\FcmMessage;
use App\Support\AlertPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewApplicationNotification extends Notification
{
    use Queueable;

    public function __construct(public JobApplication $application) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return AlertPreferences::channels($notifiable, AlertPreferences::APPLICANTS, ['database', FcmChannel::class]);
    }

    /**
     * Push payload delivered to the employer's device.
     */
    public function toFcm(object $notifiable): FcmMessage
    {
        return FcmMessage::create(
            'New applicant',
            "{$this->application->worker->name} applied to \"{$this->application->job->title}\".",
            [
                'type' => 'application.received',
                'application_id' => $this->application->id,
                'url' => "/employer/jobs/{$this->application->job_listing_id}/applicants",
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'application.received',
            'application_id' => $this->application->id,
            'job_listing_id' => $this->application->job_listing_id,
            'job_title' => $this->application->job->title,
            'worker_name' => $this->application->worker->name,
            'message' => "{$this->application->worker->name} applied to \"{$this->application->job->title}\".",
            'url' => "/employer/jobs/{$this->application->job_listing_id}/applicants",
        ];
    }
}
