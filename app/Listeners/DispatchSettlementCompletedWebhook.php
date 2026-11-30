<?php

namespace App\Listeners;

use App\Events\SettlementCompleted;
use App\Services\Api\ApiWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;

class DispatchSettlementCompletedWebhook implements ShouldQueue
{
    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public function __construct(private readonly ApiWebhookService $webhooks) {}

    public function handle(SettlementCompleted $event): void
    {
        $this->webhooks->dispatchForOrder($event->order, 'order.settled', [
            'payout_reference' => $event->payout->provider_reference,
        ]);
    }
}
