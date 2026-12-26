<?php

namespace App\Notifications;

use App\Models\Invoice;
use App\Notifications\Channels\FcmChannel;
use App\Notifications\Messages\FcmMessage;
use App\Support\Rupees;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * An employer paid and their invoice is ready. It goes to the app and the
 * website, so an employer who signed up with only a phone number, and so gets
 * no invoice email, still hears of it. The email is sent by InvoiceDocument.
 */
class InvoiceReadyNotification extends Notification
{
    use Queueable;

    public function __construct(public Invoice $invoice) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', FcmChannel::class];
    }

    public function toFcm(object $notifiable): FcmMessage
    {
        return FcmMessage::create($this->title(), $this->line(), [
            'type' => 'invoice.ready',
            'invoice_id' => (string) $this->invoice->id,
            'url' => $this->url(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'invoice.ready',
            'invoice_id' => $this->invoice->id,
            'title' => $this->title(),
            'message' => $this->line(),
            'url' => $this->url(),
        ];
    }

    private function title(): string
    {
        return __('Payment received, invoice ready');
    }

    private function line(): string
    {
        return __('We received :amount for :plan. Invoice :number is in your order history.', [
            'amount' => Rupees::format((float) $this->invoice->total_amount, 2),
            'plan' => $this->invoice->plan_name,
            'number' => $this->invoice->number,
        ]);
    }

    private function url(): string
    {
        return route('invoices.show', $this->invoice, absolute: false);
    }
}
