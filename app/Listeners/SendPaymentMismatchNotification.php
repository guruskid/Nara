<?php

namespace App\Listeners;

use App\Events\PaymentMismatchDetected;
use App\Services\Notifications\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendPaymentMismatchNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(PaymentMismatchDetected $event): void
    {
        $this->notifications->send($event->order, 'payment_mismatch', [
            'received' => $event->received->format(),
            'expected' => $event->order->collectionMoney()->format(),
            'reference' => $event->order->public_reference,
        ]);
    }
}
