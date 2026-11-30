<?php

namespace App\Listeners;

use App\Events\PaymentReceived;
use App\Services\Api\ApiWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;

class DispatchOrderPaidWebhook implements ShouldQueue
{
    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public function __construct(private readonly ApiWebhookService $webhooks) {}

    public function handle(PaymentReceived $event): void
    {
        $this->webhooks->dispatchForOrder($event->order, 'order.paid', [
            'collection_reference' => $event->collection->provider_transaction_id ?? null,
        ]);
    }
}
