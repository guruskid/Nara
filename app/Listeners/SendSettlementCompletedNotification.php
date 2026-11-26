<?php

namespace App\Listeners;

use App\Events\SettlementCompleted;
use App\Services\Notifications\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendSettlementCompletedNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(SettlementCompleted $event): void
    {
        $this->notifications->send($event->order, 'settlement_successful', [
            'amount' => $event->settlement->netMoney()->format(),
            'bank' => $event->order->beneficiary->maskedAccountNumber(),
            'reference' => $event->order->public_reference,
            'payout_reference' => $event->payout->provider_reference,
        ]);
    }
}
