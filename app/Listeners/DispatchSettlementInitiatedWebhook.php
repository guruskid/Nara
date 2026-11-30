<?php

namespace App\Listeners;

use App\Events\SettlementInitiated;
use App\Services\Api\ApiWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;

class DispatchSettlementInitiatedWebhook implements ShouldQueue
{
    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public function __construct(private readonly ApiWebhookService $webhooks) {}

    public function handle(SettlementInitiated $event): void
    {
        $this->webhooks->dispatchForOrder($event->order, 'order.processing', [
            'payout_reference' => $event->payout->provider_reference,
        ]);
    }
}
