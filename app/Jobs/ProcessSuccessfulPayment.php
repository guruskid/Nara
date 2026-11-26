<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessSuccessfulPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $orderId) {}

    public function handle(): void
    {
        $order = PaymentOrder::query()->find($this->orderId);

        if ($order === null || $order->paid_at === null) {
            return;
        }

        if ($order->status === OrderStatus::Settled || $order->settlement?->status === SettlementStatus::Paid) {
            return;
        }

        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => 'settlement.queued',
            'description' => 'Settlement pipeline queued after verified collection.',
            'actor_type' => 'system',
            'occurred_at' => now(),
        ]);

        CalculateTransactionFees::dispatch($order->id)->onQueue('settlements');
    }
}
