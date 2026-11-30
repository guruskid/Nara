<?php

namespace App\Listeners;

use App\Events\SettlementFailed;
use App\Services\Api\ApiWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;

class DispatchSettlementFailedWebhook implements ShouldQueue
{
    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public function __construct(private readonly ApiWebhookService $webhooks) {}

    public function handle(SettlementFailed $event): void
    {
        $this->webhooks->dispatchForOrder($event->order, 'order.failed', [
            'payout_reference' => $event->payout->provider_reference,
            'reason' => mb_substr($event->reason, 0, 500),
        ]);
    }
}
