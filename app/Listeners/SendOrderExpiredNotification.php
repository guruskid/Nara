<?php

namespace App\Listeners;

use App\Events\OrderExpired;
use App\Services\Notifications\NotificationService;
use App\Services\SettingService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendOrderExpiredNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SettingService $settings,
    ) {}

    public function handle(OrderExpired $event): void
    {
        $order = $event->order;

        if ($order->expiry_notice_sent_at !== null) {
            return;
        }

        $template = $order->canBeKeptAlive() && $order->extension_count < $this->settings->maxExtensions()
            ? 'order_expired_keep_alive'
            : 'order_expired';

        $this->notifications->send($order, $template, [
            'reference' => $order->public_reference,
            'expires_at' => $order->payment_expires_at?->format('j M Y, g:ia'),
            'grace_days' => $this->settings->expiryGraceDays(),
            'grace_minutes' => $this->settings->expiryGraceMinutes(),
            'keep_alive_url' => $order->keepAliveUrl(),
            'keep_alive_options' => $this->settings->keepAliveOptions(),
        ]);

        if ($template === 'order_expired_keep_alive'
            && $order->expiry_notice_sent_at === null
            && $this->notifications->emailWasSent($order, $template)) {
            $order->update(['expiry_notice_sent_at' => now()]);
        }
    }
}
