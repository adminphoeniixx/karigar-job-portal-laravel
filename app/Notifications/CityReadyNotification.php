<?php

namespace App\Notifications;

use App\Notifications\Channels\TemplatedMailChannel;
use App\Notifications\Messages\TemplatedMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Tells the admins a city has enough karigars to run job post ads: bell and email. */
class CityReadyNotification extends Notification
{
    use Queueable;

    /** @param  array<string, mixed>  $city  a row of CityGrowth::cities() */
    public function __construct(public array $city) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database', TemplatedMailChannel::class];
    }

    public function toTemplatedMail(object $notifiable): TemplatedMailMessage
    {
        return TemplatedMailMessage::create('city_ready', [
            'city' => $this->city['city'],
            'state' => $this->city['state'],
            'karigars' => (string) $this->city['karigars'],
            'open_jobs' => (string) $this->city['open_jobs'],
            'crafts' => $this->crafts(),
            'ad_text' => $this->city['ad_text'],
            'action_url' => url('/admin/city-growth'),
        ]);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'city.ready',
            'title' => __(':city is ready for job post ads', ['city' => $this->city['city']]),
            'message' => __(':count karigars are looking for work there, :jobs open jobs. Most common: :crafts.', [
                'count' => $this->city['karigars'],
                'jobs' => $this->city['open_jobs'],
                'crafts' => $this->crafts(),
            ]),
            'url' => '/admin/city-growth',
        ];
    }

    private function crafts(): string
    {
        return implode(', ', array_column($this->city['crafts'], 'name')) ?: '—';
    }
}
