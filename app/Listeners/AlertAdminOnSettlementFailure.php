<?php

namespace App\Listeners;

use App\Events\SettlementFailed;
use App\Services\Admin\AdminAlertService;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;

class AlertAdminOnSettlementFailure implements ShouldQueue
{
    public string $queue = 'notifications';

    public bool $afterCommit = true;

    public function __construct(private readonly AdminAlertService $alerts) {}

    public function handle(SettlementFailed $event): void
    {
        $this->alerts->send('Payout failed', [
            'Order: '.$event->order->public_reference,
            'Payout reference: '.($event->payout->provider_reference ?? 'not assigned'),
            'Amount: '.Money::fromMinor($event->payout->amount_minor, $event->payout->currency)->format(),
            'Reason: '.mb_substr($event->reason, 0, 500),
        ]);
    }
}
