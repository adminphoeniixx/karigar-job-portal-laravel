<?php

namespace App\Notifications\Channels;

use App\Notifications\Messages\FcmMessage;
use App\Support\NotificationText;
use App\Support\PushSender;
use Illuminate\Notifications\Notification;

/**
 * Custom notification channel that delivers a notification's toFcm() payload
 * as a push message to all of the notifiable's registered device tokens.
 */
class FcmChannel
{
    public function __construct(private PushSender $pushSender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toFcm')) {
            return;
        }

        /** @var FcmMessage $message */
        $message = $notification->toFcm($notifiable);

        $tokens = $notifiable->routeNotificationFor('fcm', $notification);

        if (empty($tokens)) {
            return;
        }

        // The stored alert's id, so an app that opens the push can mark that
        // alert read (the database channel runs first and shares the id).
        $data = $message->data;
        if (filled($notification->id ?? null)) {
            $data['notification_id'] = (string) $notification->id;
        }

        // A karigar's push in their language, the same words the Alerts
        // list shows (App\Support\NotificationText).
        $title = $message->title;
        $body = $message->body;
        $locale = $notifiable->locale ?? null;
        if (is_string($locale) && $locale !== 'en' && method_exists($notification, 'toArray')) {
            $stored = $notification->toArray($notifiable);
            $text = NotificationText::render($stored, $locale);
            // Only a kind it knows; anything else keeps the push as written.
            if ($text['message'] !== (string) ($stored['message'] ?? '')) {
                $title = $text['title'] ?? $title;
                $body = $text['message'];
            }
        }

        $this->pushSender->send((array) $tokens, $title, $body, $data);
    }
}
