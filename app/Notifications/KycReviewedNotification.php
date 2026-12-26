<?php

namespace App\Notifications;

use App\Enums\KycStatus;
use App\Models\KycDocument;
use App\Models\PushTemplate;
use App\Models\User;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Channels\TemplatedMailChannel;
use App\Notifications\Messages\FcmMessage;
use App\Notifications\Messages\TemplatedMailMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * An admin, or the automatic checks, approved or rejected this user's verification. For an employer an
 * approval is what lets its jobs go live, so the push says so. The wording is the built-in one, in the
 * reader's language, unless an admin wrote their own in Admin → Push Notifications → Templates.
 *
 * It also goes by email (26 Dec 2026): most employers use the website only and have no app to push to.
 */
class KycReviewedNotification extends Notification
{
    use Queueable;

    public function __construct(public KycDocument $kyc) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class, TemplatedMailChannel::class];
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return FcmMessage::create($this->title($notifiable), $this->line($notifiable), [
            'type' => 'kyc.reviewed',
            'status' => $this->kyc->status->value,
            'url' => '/kyc',
        ]);
    }

    public function toTemplatedMail(object $notifiable): TemplatedMailMessage
    {
        return TemplatedMailMessage::create($this->kyc->status === KycStatus::Verified ? 'kyc_approved' : 'kyc_rejected', [
            'name' => $notifiable instanceof User ? $notifiable->greetingName() : '',
            'reason' => $this->kyc->remarks,
            'action_url' => url('/kyc'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'kyc.reviewed',
            'status' => $this->kyc->status->value,
            'remarks' => $this->kyc->remarks,
            'message' => $this->line($notifiable),
            'url' => '/kyc',
        ];
    }

    private function title(object $notifiable): string
    {
        return $this->ownWording($notifiable)['title']
            ?? ($this->kyc->status === KycStatus::Verified ? __('You are verified') : __('Verification not approved'));
    }

    private function line(object $notifiable): string
    {
        $own = $this->ownWording($notifiable);

        if ($own !== null) {
            return $own['body'];
        }

        if ($this->kyc->status === KycStatus::Verified) {
            return $this->isEmployer($notifiable)
                ? __('Your business is verified. You can post jobs now.')
                : __('Your documents are verified. You can apply to jobs, and your profile shows the verified badge.');
        }

        return __('Reason: :reason. Fix it and submit again.', ['reason' => $this->kyc->remarks]);
    }

    /**
     * @return array{title: string, body: string}|null
     */
    private function ownWording(object $notifiable): ?array
    {
        return PushTemplate::wording(match (true) {
            $this->kyc->status !== KycStatus::Verified => PushTemplate::KYC_REJECTED,
            $this->isEmployer($notifiable) => PushTemplate::KYC_APPROVED_EMPLOYER,
            default => PushTemplate::KYC_APPROVED_KARIGAR,
        }, ['reason' => $this->kyc->remarks]);
    }

    private function isEmployer(object $notifiable): bool
    {
        return method_exists($notifiable, 'isEmployer') && $notifiable->isEmployer();
    }
}
