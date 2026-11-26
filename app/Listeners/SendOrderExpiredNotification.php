<?php

namespace App\Listeners;

use App\Events\OrderExpired;
use App\Services\Notifications\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendOrderExpiredNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(OrderExpired $event): void
    {
        $this->notifications->send($event->order, 'order_expired', [
            'reference' => $event->order->public_reference,
        ]);
    }
}
