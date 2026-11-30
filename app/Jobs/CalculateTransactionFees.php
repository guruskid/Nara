<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrder;
use App\Services\Settlements\SettlementService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CalculateTransactionFees implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public readonly int $orderId) {}

    public function handle(SettlementService $settlements): void
    {
        $order = PaymentOrder::query()->find($this->orderId);

        if ($order === null || $order->paid_at === null) {
            return;
        }

        if ($order->riskBlocksPayout() || $order->activeSettlementHold() !== null) {
            return;
        }

        $settlement = $settlements->prepare($order);

        if ($settlement->status === SettlementStatus::Paid) {
            return;
        }

        if ($settlement->status === SettlementStatus::AwaitingConversion) {
            ExecuteCurrencyConversion::dispatch($order->id)->onQueue('settlements');

            return;
        }

        InitiateBeneficiaryPayout::dispatch($settlement->id)->onQueue('payouts');
    }

    public function failed(\Throwable $exception): void
    {
        $order = PaymentOrder::query()->find($this->orderId);

        if ($order === null) {
            return;
        }

        $order->update([
            'status' => OrderStatus::RequiresReview->value,
            'requires_review' => true,
            'metadata' => array_merge($order->metadata ?? [], [
                'review_reason' => 'Settlement calculation failed: '.mb_substr($exception->getMessage(), 0, 500),
            ]),
        ]);

        Log::critical('Settlement calculation failed', ['order_id' => $this->orderId, 'message' => $exception->getMessage()]);
    }
}
