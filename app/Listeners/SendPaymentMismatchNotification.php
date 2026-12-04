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
        $template = $event->reason === 'late' ? 'payment_late' : 'payment_mismatch';

        $this->notifications->send($event->order, $template, [
            'received' => $event->received->format(),
            'expected' => $event->order->collectionMoney()->format(),
            'reference' => $event->order->public_reference,
        ]);
    }
}
