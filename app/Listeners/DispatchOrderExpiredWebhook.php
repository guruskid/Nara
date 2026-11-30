<?php

namespace App\Listeners;

use App\Events\OrderExpired;
use App\Services\Api\ApiWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;

class DispatchOrderExpiredWebhook implements ShouldQueue
{
    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public function __construct(private readonly ApiWebhookService $webhooks) {}

    public function handle(OrderExpired $event): void
    {
        $this->webhooks->dispatchForOrder($event->order, 'order.expired');
    }
}
