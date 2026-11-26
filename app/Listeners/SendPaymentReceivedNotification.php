<?php

namespace App\Listeners;

use App\Events\PaymentReceived;
use App\Services\Notifications\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendPaymentReceivedNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(PaymentReceived $event): void
    {
        $this->notifications->send($event->order, 'payment_received', [
            'amount' => $event->collection->money()->format(),
            'reference' => $event->order->public_reference,
        ]);
    }
}
