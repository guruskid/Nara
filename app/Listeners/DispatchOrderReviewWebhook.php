<?php

namespace App\Listeners;

use App\Events\PaymentMismatchDetected;
use App\Services\Api\ApiWebhookService;
use Illuminate\Contracts\Queue\ShouldQueue;

class DispatchOrderReviewWebhook implements ShouldQueue
{
    public string $queue = 'webhooks';

    public bool $afterCommit = true;

    public function __construct(private readonly ApiWebhookService $webhooks) {}

    public function handle(PaymentMismatchDetected $event): void
    {
        $this->webhooks->dispatchForOrder($event->order, 'order.requires_review', [
            'received_amount' => $event->received->toDecimal(),
        ]);
    }
}
