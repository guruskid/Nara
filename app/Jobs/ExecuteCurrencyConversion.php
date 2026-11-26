<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use App\Services\Conversions\CurrencyConversionService;
use App\Services\Settlements\LedgerService;
use App\Services\Settlements\SettlementService;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExecuteCurrencyConversion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(public readonly int $orderId) {}

    public function handle(
        CurrencyConversionService $conversions,
        SettlementService $settlements,
        LedgerService $ledger,
    ): void {
        $order = PaymentOrder::query()->find($this->orderId);

        if ($order === null || $order->paid_at === null) {
            return;
        }

        $conversion = $conversions->executeForOrder($order, $order->collectionMoney());

        if ($conversion->status === 'pending' || $conversion->status === 'processing') {
            $this->release(120);

            return;
        }

        if ($conversion->status === 'failed' || $conversion->destination_amount_minor === null) {
            $order->update([
                'status' => OrderStatus::RequiresReview->value,
                'requires_review' => true,
                'metadata' => array_merge($order->metadata ?? [], [
                    'review_reason' => 'Currency conversion did not complete. No payout was initiated.',
                ]),
            ]);

            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'conversion.failed',
                'description' => 'Currency conversion failed. Payout withheld for manual review.',
                'actor_type' => 'system',
                'occurred_at' => now(),
            ]);

            Log::critical('Currency conversion failed; payout withheld', [
                'order_id' => $order->id,
                'conversion_id' => $conversion->id,
            ]);

            return;
        }

        $gross = Money::fromMinor($conversion->destination_amount_minor, $conversion->destination_currency);

        $quote = $conversion->quote;
        $providerFee = Money::fromMinor(
            (int) ($conversion->fees_minor ?: $quote?->provider_fee_minor ?: 0),
            $order->settlement_currency,
        );

        $rate = (string) ($conversion->executed_rate ?: $conversion->quoted_rate ?: $quote?->rate);

        $settlement = $settlements->applyConversion($order, $gross, $providerFee, $rate);

        $ledger->conversionExecuted($order, $gross, $rate, (string) $conversion->provider_reference);

        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => 'conversion.completed',
            'description' => 'USD to NGN conversion completed.',
            'actor_type' => 'system',
            'metadata' => [
                'executed_rate' => $rate,
                'gross' => $gross->toDecimal(),
                'conversion_reference' => $conversion->provider_reference,
            ],
            'occurred_at' => now(),
        ]);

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
                'review_reason' => 'FX conversion failed after retries. No payout was initiated.',
            ]),
        ]);

        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => 'conversion.failed',
            'description' => 'FX conversion failed after retries. Payout withheld for manual review.',
            'actor_type' => 'system',
            'occurred_at' => now(),
        ]);

        Log::critical('FX conversion job exhausted retries', ['order_id' => $order->id, 'message' => $exception->getMessage()]);
    }
}
