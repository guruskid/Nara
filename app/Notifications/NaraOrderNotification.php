<?php

namespace App\Notifications;

use App\Models\PaymentOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NaraOrderNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public readonly string $template,
        public readonly PaymentOrder $order,
        public readonly array $data = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = match ($this->template) {
            'order_created' => 'Your NARA payment request is ready',
            'payment_received' => 'Payment received for '.$this->order->public_reference,
            'payment_mismatch' => 'Action needed: payment mismatch on '.$this->order->public_reference,
            'order_expiring' => 'Your NARA payment request is about to expire',
            'order_expired' => 'Your NARA payment request expired',
            'order_kept_alive' => 'Your NARA payment request is active again',
            'order_expired_keep_alive' => 'Your NARA payment request expired — keep it alive',
            'settlement_initiated' => 'NARA has sent your payout',
            'settlement_successful' => 'Your NARA payout is complete',
            'settlement_failed' => 'Action needed: your NARA payout failed',
            'refund_completed' => 'Your NARA refund is complete',
            default => 'NARA update for '.$this->order->public_reference,
        };

        return (new MailMessage)
            ->subject($subject)
            ->view('emails.order-notification', [
                'template' => $this->template,
                'order' => $this->order,
                'data' => $this->data,
                'subject' => $subject,
            ]);
    }
}
