<?php

namespace App\Listeners;

use App\Events\PaymentMismatchDetected;
use App\Services\Admin\AdminAlertService;
use Illuminate\Contracts\Queue\ShouldQueue;

class AlertAdminOnPaymentMismatch implements ShouldQueue
{
    public string $queue = 'notifications';

    public bool $afterCommit = true;

    public function __construct(private readonly AdminAlertService $alerts) {}

    public function handle(PaymentMismatchDetected $event): void
    {
        $this->alerts->send('Payment needs review', [
            'Order: '.$event->order->public_reference,
            'Expected: '.($event->order->isOpenAmount() ? 'open amount' : $event->order->collectionMoney()->format()),
            'Received: '.$event->received->format(),
            'Status: '.$event->order->status->label(),
        ]);
    }
}
