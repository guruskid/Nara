<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Services\Api\ApiWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;

class DispatchOrderCreatedWebhook implements ShouldQueue
{
    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public function __construct(private readonly ApiWebhookService $webhooks) {}

    public function handle(OrderCreated $event): void
    {
        $this->webhooks->dispatchForOrder($event->order, 'order.created');
    }
}
