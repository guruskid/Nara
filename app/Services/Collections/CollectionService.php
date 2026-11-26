<?php

namespace App\Services\Collections;

use App\Enums\CollectionStatus;
use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Events\PaymentMismatchDetected;
use App\Events\PaymentReceived;
use App\Models\AdminUser;
use App\Models\Collection;
use App\Models\CollectionAttempt;
use App\Models\PaymentOrder;
use App\Models\ProviderTransaction;
use App\Models\WebhookEvent;
use App\Services\Orders\OrderEventRecorder;
use App\Services\Payments\DTO\ProviderWebhookEvent;
use App\Services\Settings\LedgerService;
use App\Services\Settlements\LedgerService as SettlementLedgerService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class CollectionService
{
    public function __construct(
        private readonly OrderEventRecorder $events,
        private readonly SettlementLedgerService $ledger,
    ) {}

    public function handleWebhook(ProviderWebhookEvent $event, WebhookEvent $webhook): string
    {
        if ($event->type !== ProviderWebhookEvent::COLLECTION_SUCCESSFUL) {
            return CollectionOutcome::IGNORED;
        }

        $order = $this->findOrder($event);

        if ($order === null) {
            CollectionAttempt::create([
                'payment_order_id' => null,
                'provider' => $webhook->provider,
                'provider_reference' => $event->orderReference,
                'amount_minor' => $event->amountMinor,
                'currency' => $event->currency?->value,
                'status' => 'unmatched',
                'failure_reason' => 'No NARA order matched this provider collection reference.',
                'payload' => $event->raw,
            ]);

            Log::warning('Unmatched provider collection', [
                'provider' => $webhook->provider,
                'reference' => $event->orderReference,
            ]);

            return CollectionOutcome::UNMATCHED;
        }

        return DB::transaction(function () use ($order, $event, $webhook): string {
            /** @var PaymentOrder $locked */
            $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $attempt = CollectionAttempt::create([
                'payment_order_id' => $locked->id,
                'provider' => $webhook->provider,
                'provider_reference' => $event->providerTransactionId ?? $event->orderReference,
                'amount_minor' => $event->amountMinor,
                'currency' => $event->currency?->value,
                'status' => 'received',
                'payload' => $event->raw,
            ]);

            if ($event->amountMinor === null || $event->currency === null) {
                $attempt->update([
                    'status' => 'failed',
                    'failure_reason' => 'Provider event did not include a valid amount and currency.',
                ]);

                $this->markForReview($locked, 'Payment event missing amount or currency.');

                return CollectionOutcome::FAILED;
            }

            if ($event->currency !== $locked->collection_currency) {
                $attempt->update([
                    'status' => 'mismatch',
                    'failure_reason' => 'Payment currency did not match the requested currency.',
                ]);

                $this->markForReview($locked, 'Payment currency mismatch.');

                return CollectionOutcome::MISMATCH;
            }

            if ($this->alreadyCollected($locked, $event)) {
                $attempt->update(['status' => 'duplicate', 'failure_reason' => 'Payment already recorded.']);

                return CollectionOutcome::DUPLICATE;
            }

            $received = Money::fromMinor($event->amountMinor, $event->currency);
            $expected = $locked->collectionMoney();

            if ($received->compareTo($expected) !== 0) {
                $attempt->update([
                    'status' => 'mismatch',
                    'failure_reason' => sprintf(
                        'Expected %s but received %s.',
                        $expected->format(),
                        $received->format(),
                    ),
                ]);

                $this->markForReview($locked, 'Payment amount does not match the requested amount.');

                event(new PaymentMismatchDetected($locked, $received));

                return CollectionOutcome::MISMATCH;
            }

            if ($locked->status === OrderStatus::Expired || $locked->isExpired()) {
                $attempt->update([
                    'status' => 'late',
                    'failure_reason' => 'Payment arrived after the payment request expired.',
                ]);

                $this->markForReview($locked, 'Late payment received after expiry.');

                event(new PaymentMismatchDetected($locked, $received));

                return CollectionOutcome::LATE;
            }

            if (in_array($locked->status, [OrderStatus::Cancelled, OrderStatus::Failed], true)) {
                $attempt->update([
                    'status' => 'review',
                    'failure_reason' => 'Payment received for a closed order.',
                ]);

                $this->markForReview($locked, 'Payment received for a closed order.');

                return CollectionOutcome::FAILED;
            }

            if (in_array($locked->status, [OrderStatus::Paid, OrderStatus::Processing, OrderStatus::Settled], true)) {
                $attempt->update(['status' => 'duplicate', 'failure_reason' => 'Order already paid.']);

                return CollectionOutcome::DUPLICATE;
            }

            $this->recordAcceptedCollection($locked, $received, $event, $webhook->provider, $attempt);

            return CollectionOutcome::ACCEPTED;
        });
    }

    public function acceptVerifiedException(
        PaymentOrder $order,
        Money $received,
        ?string $providerTransactionId,
        string $provider,
        AdminUser $admin,
        string $note,
        bool $allowPartial = false,
    ): PaymentOrder {
        return DB::transaction(function () use ($order, $received, $providerTransactionId, $provider, $admin, $note, $allowPartial): PaymentOrder {
            /** @var PaymentOrder $locked */
            $locked = PaymentOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [OrderStatus::Settled], true) || $locked->paid_at !== null) {
                throw ValidationException::withMessages(['order' => 'This order already has a recorded payment.']);
            }

            if ($received->currency !== $locked->collection_currency) {
                throw ValidationException::withMessages(['amount' => 'Verified amount currency does not match the order.']);
            }

            if ($received->compareTo($locked->collectionMoney()) < 0 && ! $allowPartial) {
                throw ValidationException::withMessages([
                    'amount' => 'The verified payment is less than the requested amount. Confirm partial settlement explicitly.',
                ]);
            }

            $attempt = CollectionAttempt::create([
                'payment_order_id' => $locked->id,
                'provider' => $provider,
                'provider_reference' => $providerTransactionId,
                'amount_minor' => $received->minor,
                'currency' => $received->currency->value,
                'status' => 'manual_approved',
                'failure_reason' => null,
                'payload' => ['note' => $note, 'admin_id' => $admin->id],
            ]);

            $this->recordAcceptedCollection(
                $locked,
                $received,
                new ProviderWebhookEvent(
                    type: ProviderWebhookEvent::COLLECTION_SUCCESSFUL,
                    orderReference: $locked->public_reference,
                    providerTransactionId: $providerTransactionId,
                    amountMinor: $received->minor,
                    currency: $received->currency,
                    providerReference: $locked->provider_reference,
                    paidAt: now()->toIso8601String(),
                    raw: ['manual_reconciliation' => true, 'note' => $note],
                ),
                $provider,
                $attempt,
                $admin,
                $note,
            );

            return $locked->refresh();
        });
    }

    private function recordAcceptedCollection(
        PaymentOrder $order,
        Money $received,
        ProviderWebhookEvent $event,
        string $provider,
        CollectionAttempt $attempt,
        ?AdminUser $admin = null,
        ?string $note = null,
    ): void {
        $transactionId = $event->providerTransactionId ?: 'nara-'.substr(hash('sha256', $order->public_reference.$event->paidAt), 0, 32);

        $collection = Collection::firstOrCreate(
            ['provider' => $provider, 'provider_transaction_id' => $transactionId],
            [
                'payment_order_id' => $order->id,
                'provider_reference' => $event->providerReference,
                'amount_minor' => $received->minor,
                'amount' => $received->toDecimal(),
                'currency' => $received->currency->value,
                'transaction_reference' => $order->public_reference,
                'status' => CollectionStatus::Received->value,
                'paid_at' => $event->paidAt ? now()->parse($event->paidAt) : now(),
                'raw_payload' => $event->raw,
            ],
        );

        if (! $collection->wasRecentlyCreated) {
            $attempt->update(['status' => 'duplicate', 'failure_reason' => 'Provider transaction already recorded.']);

            return;
        }

        $attempt->update(['status' => 'accepted']);

        $order->update([
            'status' => OrderStatus::Paid->value,
            'paid_at' => $collection->paid_at,
            'requires_review' => false,
        ]);

        ProviderTransaction::create([
            'payment_order_id' => $order->id,
            'provider' => $provider,
            'type' => 'collection',
            'provider_reference' => $event->providerReference,
            'provider_transaction_id' => $transactionId,
            'status' => 'successful',
            'amount_minor' => $received->minor,
            'currency' => $received->currency->value,
            'idempotency_key' => 'collection:'.$provider.':'.$transactionId,
            'request_payload' => null,
            'response_payload' => $event->raw,
        ]);

        $this->ledger->collectionReceived($order, $received, $provider);

        $this->events->record(
            $order,
            'payment.received',
            'Payment received and verified.',
            $admin ? 'admin' : 'system',
            $admin?->id ? (string) $admin->id : null,
            [
                'amount' => $received->toDecimal(),
                'currency' => $received->currency->value,
                'provider' => $provider,
                'provider_transaction_id' => $transactionId,
                'manual' => $admin !== null,
                'note' => $note,
            ],
        );

        event(new PaymentReceived($order->refresh(), $collection));
    }

    private function findOrder(ProviderWebhookEvent $event): ?PaymentOrder
    {
        if ($event->orderReference === '') {
            return null;
        }

        return PaymentOrder::query()
            ->where('public_reference', $event->orderReference)
            ->orWhere('provider_reference', $event->orderReference)
            ->first();
    }

    private function alreadyCollected(PaymentOrder $order, ProviderWebhookEvent $event): bool
    {
        if ($event->providerTransactionId !== null && Collection::query()
            ->where('provider', $order->payment_provider)
            ->where('provider_transaction_id', $event->providerTransactionId)
            ->exists()) {
            return true;
        }

        return $order->paid_at !== null;
    }

    private function markForReview(PaymentOrder $order, string $reason): void
    {
        if ($order->status === OrderStatus::Settled) {
            return;
        }

        $previousStatus = $order->status;

        $order->update([
            'status' => OrderStatus::RequiresReview->value,
            'requires_review' => true,
            'metadata' => array_merge($order->metadata ?? [], [
                'review_reason' => $reason,
                'review_flagged_at' => now()->toIso8601String(),
                'previous_status' => $previousStatus->value,
            ]),
        ]);

        $this->events->record($order, 'payment.exception', $reason, 'system', null, [
            'previous_status' => $previousStatus->value,
        ]);
    }
}
