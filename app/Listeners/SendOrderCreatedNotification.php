<?php

namespace App\Listeners;

use App\Events\OrderCreated;
use App\Services\Notifications\NotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

class SendOrderCreatedNotification implements ShouldQueue
{
    public string $queue = 'notifications';

    public function __construct(private readonly NotificationService $notifications) {}

    public function handle(OrderCreated $event): void
    {
        $order = $event->order;
        $account = $order->virtualAccount;

        $this->notifications->send($order, 'order_created', [
            'account_number' => $account?->accountNumber(),
            'bank_name' => $account?->bank_name,
            'pay_url' => $order->shortPayUrl(),
            'expires_at' => $order->payment_expires_at->toDayDateTimeString(),
        ]);
    }
}
