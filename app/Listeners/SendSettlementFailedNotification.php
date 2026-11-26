<?php

namespace App\Listeners;

use App\Events\SettlementFailed;
use App\Services\Notifications\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendSettlementFailedNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(SettlementFailed $event): void
    {
        $this->notifications->send($event->order, 'settlement_failed', [
            'reference' => $event->order->public_reference,
            'reason' => 'Our payout provider could not complete the transfer. No funds have been lost; support has been alerted.',
        ]);
    }
}
