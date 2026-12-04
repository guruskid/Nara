<?php

namespace App\Services\Settlements;

use App\Enums\CollectionStatus;
use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\ProviderCapability;
use App\Models\AdminUser;
use App\Models\Collection;
use App\Models\CollectionAttempt;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use App\Models\Refund;
use App\Services\Payments\DTO\RefundRequest;
use App\Services\Payments\Exceptions\UnsupportedCapabilityException;
use App\Services\Payments\PaymentProviderManager;
use App\Support\Money;
use App\Support\SecureToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReconciliationService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
        private readonly LedgerService $ledger,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function providerLookup(PaymentOrder $order): array
    {
        $provider = $this->providers->driver($order->payment_provider);
        $reference = $order->provider_reference ?: $order->public_reference;
        $result = $provider->lookupCollection($reference);

        return [
            'status' => $result->status,
            'amount_minor' => $result->amountMinor,
            'currency' => $result->currency,
            'transaction_id' => $result->transactionId,
            'reference' => $result->reference,
            'paid_at' => $result->paidAt,
            'message' => $result->message,
            'provider' => $provider->slug(),
        ];
    }

    public function refund(
        PaymentOrder $order,
        AdminUser $admin,
        Money $amount,
        string $reason,
    ): Refund {
        $collection = $order->collections()->latest('id')->first();

        if ($collection === null) {
            $lookup = $this->providerLookup($order);

            if (($lookup['status'] ?? null) !== 'successful') {
                throw ValidationException::withMessages(['refund' => 'Provider does not confirm a successful collection to refund.']);
            }

            $collection = Collection::create([
                'payment_order_id' => $order->id,
                'provider' => $order->payment_provider,
                'provider_transaction_id' => (string) ($lookup['transaction_id'] ?? 'lookup-'.substr(hash('sha256', $order->public_reference), 0, 20)),
                'provider_reference' => (string) ($lookup['reference'] ?? $order->provider_reference),
                'amount_minor' => (int) $lookup['amount_minor'],
                'amount' => Money::fromMinor((int) $lookup['amount_minor'], Currency::from((string) $lookup['currency']))->toDecimal(),
                'currency' => (string) $lookup['currency'],
                'transaction_reference' => $order->public_reference,
                'status' => CollectionStatus::Received->value,
                'paid_at' => $lookup['paid_at'] ? Carbon::parse($lookup['paid_at']) : now(),
                'raw_payload' => ['reconciliation_lookup' => $lookup],
            ]);
        }

        $refundable = $order->refundableMoney();

        if ($amount->compareTo($refundable) > 0) {
            throw ValidationException::withMessages([
                'refund_amount' => 'Refund cannot exceed '.$refundable->format().' after retaining NARA commission.',
            ]);
        }

        $provider = $this->providers->driver($order->payment_provider);

        if (! $provider->capabilities()->supports(ProviderCapability::Refund)) {
            throw new UnsupportedCapabilityException($provider->name(), ProviderCapability::Refund);
        }

        $reference = 'NARAR-'.strtoupper(SecureToken::generate(8));

        $refund = Refund::create([
            'payment_order_id' => $order->id,
            'collection_id' => $collection->id,
            'provider' => $provider->slug(),
            'provider_reference' => $reference,
            'amount_minor' => $amount->minor,
            'currency' => $amount->currency->value,
            'status' => 'pending',
            'idempotency_key' => 'refund:'.$order->id.':'.$reference,
            'reason' => $reason,
            'requested_by_admin_id' => $admin->id,
        ]);

        try {
            $result = $provider->refund(new RefundRequest(
                reference: $reference,
                idempotencyKey: 'refund:'.$order->id.':'.$reference,
                providerTransactionId: $collection->provider_transaction_id,
                amount: $amount,
                reason: $reason,
            ));

            $refund->update([
                'status' => $result->isSuccessful() ? 'completed' : $result->status,
                'provider_reference' => $result->providerReference,
                'completed_at' => $result->isSuccessful() ? now() : null,
                'payload' => $result->raw,
            ]);

            if ($result->isSuccessful()) {
                $collection->update(['status' => CollectionStatus::Refunded->value]);
                $this->ledger->refundProcessed($order, $amount, $result->providerReference);

                CollectionAttempt::query()
                    ->where('payment_order_id', $order->id)
                    ->whereIn('status', ['unmatched', 'mismatch', 'late', 'failed', 'review', 'misrouted'])
                    ->update(['status' => 'resolved']);

                $order->update(['requires_review' => false]);
            }
        } catch (\Throwable $exception) {
            $refund->update([
                'status' => 'failed',
                'payload' => ['error' => $exception->getMessage()],
            ]);

            throw $exception;
        }

        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => 'refund.requested',
            'description' => 'Administrator requested a refund of '.$amount->format().'.',
            'actor_type' => 'admin',
            'actor_id' => (string) $admin->id,
            'metadata' => ['reason' => $reason, 'refund_reference' => $refund->provider_reference],
            'occurred_at' => now(),
        ]);

        return $refund->refresh();
    }

    public function hold(PaymentOrder $order, AdminUser $admin, string $note): void
    {
        DB::transaction(function () use ($order, $admin, $note): void {
            $order->update([
                'status' => OrderStatus::RequiresReview->value,
                'requires_review' => true,
                'metadata' => array_merge($order->metadata ?? [], [
                    'review_reason' => $note,
                    'review_held_at' => now()->toIso8601String(),
                ]),
            ]);

            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'order.review_held',
                'description' => 'Administrator kept this order under review: '.$note,
                'actor_type' => 'admin',
                'actor_id' => (string) $admin->id,
                'occurred_at' => now(),
            ]);
        });
    }
}
