<?php

namespace App\Services\Settlements;

use App\Enums\CollectionStatus;
use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Events\SettlementCompleted;
use App\Events\SettlementFailed;
use App\Events\SettlementInitiated;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use App\Models\Payout;
use App\Models\Settlement;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class SettlementService
{
    public function __construct(
        private readonly CommissionService $commissions,
        private readonly LedgerService $ledger,
    ) {}

    public function prepare(PaymentOrder $order): Settlement
    {
        return DB::transaction(function () use ($order): Settlement {
            /** @var PaymentOrder $locked */
            $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $settlement = Settlement::query()->where('payment_order_id', $locked->id)->lockForUpdate()->first();

            if ($settlement !== null) {
                return $settlement;
            }

            $locked->update(['status' => OrderStatus::Processing->value]);

            if ($locked->collection_currency !== $locked->settlement_currency) {
                $settlement = Settlement::create([
                    'payment_order_id' => $locked->id,
                    'beneficiary_id' => $locked->beneficiary_id,
                    'gross_minor' => $locked->collection_amount_minor,
                    'gross_currency' => $locked->collection_currency->value,
                    'commission_minor' => 0,
                    'provider_fee_minor' => 0,
                    'net_minor' => 0,
                    'settlement_currency' => $locked->settlement_currency->value,
                    'status' => SettlementStatus::AwaitingConversion->value,
                    'idempotency_key' => 'settlement:'.$locked->id,
                    'metadata' => ['source' => 'conversion_required'],
                ]);

                $this->markEvent($locked, 'settlement.prepared', 'Settlement prepared; awaiting executable FX conversion.');

                return $settlement;
            }

            $collection = $locked->collections()
                ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
                ->latest('id')
                ->first();

            $gross = $collection?->money() ?? $locked->collectionMoney();
            $providerFee = $locked->isOpenAmount() ? null : $locked->providerFeeMoney();
            $breakdown = $this->commissions->calculateForOrder($locked, $gross, $providerFee);

            $settlement = Settlement::create([
                'payment_order_id' => $locked->id,
                'beneficiary_id' => $locked->beneficiary_id,
                'gross_minor' => $breakdown->gross->minor,
                'gross_currency' => $breakdown->currency->value,
                'commission_minor' => $breakdown->commission->minor,
                'provider_fee_minor' => $breakdown->providerFee->minor,
                'net_minor' => $breakdown->net->minor,
                'settlement_currency' => $locked->settlement_currency->value,
                'exchange_rate' => $locked->exchange_rate,
                'status' => SettlementStatus::Ready->value,
                'idempotency_key' => 'settlement:'.$locked->id,
                'metadata' => ['commission' => $breakdown->toArray()],
            ]);

            $locked->update([
                'settlement_amount_minor' => $breakdown->net->minor,
                'settlement_amount' => $breakdown->net->toDecimal(),
                'commission_amount_minor' => $breakdown->commission->minor,
                'provider_fee_minor' => $breakdown->providerFee->minor,
                'net_settlement_amount_minor' => $breakdown->net->minor,
            ]);

            $this->commissions->record($locked, $breakdown);
            $this->markEvent($locked, 'settlement.prepared', 'Settlement calculated and ready for payout.');

            return $settlement;
        });
    }

    public function applyConversion(PaymentOrder $order, Money $gross, Money $providerFee, string $rate): Settlement
    {
        return DB::transaction(function () use ($order, $gross, $providerFee, $rate): Settlement {
            /** @var Settlement $settlement */
            $settlement = Settlement::query()->where('payment_order_id', $order->id)->lockForUpdate()->firstOrFail();

            if ($settlement->status === SettlementStatus::Paid) {
                return $settlement;
            }

            $breakdown = $this->commissions->calculateForOrder($order->refresh(), $gross, $providerFee);

            $settlement->update([
                'gross_minor' => $gross->minor,
                'gross_currency' => $gross->currency->value,
                'commission_minor' => $breakdown->commission->minor,
                'provider_fee_minor' => $breakdown->providerFee->minor,
                'net_minor' => $breakdown->net->minor,
                'exchange_rate' => $rate,
                'status' => SettlementStatus::Ready->value,
                'metadata' => array_merge($settlement->metadata ?? [], [
                    'commission' => $breakdown->toArray(),
                    'converted_gross' => $gross->toDecimal(),
                ]),
            ]);

            $order->update([
                'status' => OrderStatus::Processing->value,
                'exchange_rate' => $rate,
                'settlement_amount_minor' => $breakdown->net->minor,
                'settlement_amount' => $breakdown->net->toDecimal(),
                'commission_amount_minor' => $breakdown->commission->minor,
                'provider_fee_minor' => $breakdown->providerFee->minor,
                'net_settlement_amount_minor' => $breakdown->net->minor,
            ]);

            $this->commissions->record($order, $breakdown);

            return $settlement->refresh();
        });
    }

    public function markPayoutProcessing(Settlement $settlement, Payout $payout): void
    {
        $settlement->update([
            'status' => SettlementStatus::PayoutProcessing->value,
            'payout_reference' => $payout->provider_reference,
            'initiated_at' => $settlement->initiated_at ?? now(),
            'attempts' => $settlement->attempts + 1,
        ]);

        event(new SettlementInitiated(
            $settlement->order()->firstOrFail(),
            $settlement->refresh(),
            $payout->refresh(),
        ));
    }

    public function payoutSucceeded(Settlement $settlement, Payout $payout): void
    {
        DB::transaction(function () use ($settlement, $payout): void {
            /** @var Settlement $locked */
            $locked = Settlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === SettlementStatus::Paid) {
                return;
            }

            $payout->update([
                'status' => PayoutStatus::Successful->value,
                'completed_at' => now(),
                'last_checked_at' => now(),
            ]);

            $locked->update([
                'status' => SettlementStatus::Paid->value,
                'payout_reference' => $payout->provider_reference,
                'completed_at' => now(),
            ]);

            $order = $locked->order()->lockForUpdate()->firstOrFail();
            $order->update([
                'status' => OrderStatus::Settled->value,
                'settled_at' => now(),
                'net_settlement_amount_minor' => $locked->net_minor,
                'settlement_amount_minor' => $locked->net_minor,
                'settlement_amount' => $locked->netMoney()->toDecimal(),
                'requires_review' => false,
            ]);

            $this->ledger->payoutCompleted($order, $locked->netMoney(), $payout->provider_reference);

            event(new SettlementCompleted($order->refresh(), $locked->refresh(), $payout->refresh()));
        });
    }

    public function payoutFailed(Settlement $settlement, Payout $payout, string $reason): void
    {
        DB::transaction(function () use ($settlement, $payout, $reason): void {
            /** @var Settlement $locked */
            $locked = Settlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === SettlementStatus::Paid) {
                return;
            }

            $payout->update([
                'status' => PayoutStatus::Failed->value,
                'failure_reason' => mb_substr($reason, 0, 2000),
                'last_checked_at' => now(),
            ]);

            $locked->update([
                'status' => SettlementStatus::Failed->value,
                'failure_reason' => mb_substr($reason, 0, 2000),
            ]);

            $order = $locked->order()->lockForUpdate()->firstOrFail();
            $order->update([
                'status' => OrderStatus::RequiresReview->value,
                'requires_review' => true,
                'metadata' => array_merge($order->metadata ?? [], [
                    'review_reason' => 'Beneficiary payout failed or was rejected by the provider.',
                    'review_flagged_at' => now()->toIso8601String(),
                ]),
            ]);

            Log::critical('Beneficiary payout failed', [
                'order_id' => $order->id,
                'settlement_id' => $locked->id,
                'payout_id' => $payout->id,
                'reason' => $reason,
            ]);

            event(new SettlementFailed($order->refresh(), $locked->refresh(), $payout->refresh(), $reason));
        });
    }

    private function markEvent(PaymentOrder $order, string $type, string $description): void
    {
        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => $type,
            'description' => $description,
            'actor_type' => 'system',
            'occurred_at' => now(),
        ]);
    }
}
