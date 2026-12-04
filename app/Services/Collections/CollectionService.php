<?php

namespace App\Services\Collections;

use App\Enums\CollectionStatus;
use App\Enums\OrderStatus;
use App\Events\PaymentMismatchDetected;
use App\Events\PaymentReceived;
use App\Models\AdminUser;
use App\Models\Collection;
use App\Models\CollectionAttempt;
use App\Models\PaymentOrder;
use App\Models\PaymentRecovery;
use App\Models\ProviderTransaction;
use App\Models\VirtualAccount;
use App\Models\WebhookEvent;
use App\Services\Orders\OrderEventRecorder;
use App\Services\Payments\DTO\ProviderWebhookEvent;
use App\Services\Risk\FraudRiskService;
use App\Services\Settlements\LedgerService as SettlementLedgerService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class CollectionService
{
    public function __construct(
        private readonly OrderEventRecorder $events,
        private readonly SettlementLedgerService $ledger,
        private readonly FraudRiskService $risk,
    ) {}

    public function handleWebhook(ProviderWebhookEvent $event, WebhookEvent $webhook): string
    {
        if ($event->type !== ProviderWebhookEvent::COLLECTION_SUCCESSFUL) {
            return CollectionOutcome::IGNORED;
        }

        $order = $this->findOrder($event);
        $receivingAccount = $this->resolveReceivingAccount($event, $webhook->provider, $order);
        $misrouteReason = $this->misrouteReason($order, $receivingAccount);

        if ($misrouteReason !== null) {
            return $this->recordMisrouted($event, $webhook, $order, $receivingAccount, $misrouteReason);
        }

        if ($order === null && $receivingAccount !== null) {
            $order = $receivingAccount->order;
        }

        if ($order === null) {
            return DB::transaction(function () use ($event, $webhook): string {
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

                $providerTransactionId = (string) ($event->providerTransactionId ?? $event->orderReference);

                PaymentRecovery::query()->firstOrCreate(
                    [
                        'provider' => $webhook->provider,
                        'provider_transaction_id' => $providerTransactionId,
                    ],
                    [
                        'provider_reference' => $event->providerReference,
                        'order_reference' => $event->orderReference,
                        'amount_minor' => (int) ($event->amountMinor ?? 0),
                        'currency' => $event->currency?->value,
                        'receiving_account' => (string) ($event->raw['account_number'] ?? $event->raw['accountNumber'] ?? $event->raw['destination_account'] ?? '') ?: null,
                        'status' => 'unmatched',
                        'reason' => 'No NARA order matched this provider collection reference.',
                        'payload' => $event->raw,
                    ],
                );

                if ($event->amountMinor !== null && $event->amountMinor > 0 && $event->currency !== null) {
                    $this->ledger->unmatchedCollection(
                        $webhook->provider,
                        $providerTransactionId,
                        Money::fromMinor((int) $event->amountMinor, $event->currency),
                        ['provider_reference' => $event->providerReference, 'order_reference' => $event->orderReference],
                    );
                }

                Log::warning('Unmatched provider collection', [
                    'provider' => $webhook->provider,
                    'reference' => $event->orderReference,
                ]);

                return CollectionOutcome::UNMATCHED;
            });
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
                $received = Money::fromMinor((int) $event->amountMinor, $event->currency);
                $attempt->update([
                    'status' => 'mismatch',
                    'failure_reason' => 'Payment currency did not match the requested currency.',
                ]);

                $this->recordRecovery($locked, $received, $event, $webhook->provider, 'Payment currency did not match the requested currency.');
                $this->markForReview($locked, 'Payment currency mismatch.');

                return CollectionOutcome::MISMATCH;
            }

            if ($this->alreadyCollected($locked, $event)) {
                $received = Money::fromMinor((int) $event->amountMinor, $event->currency);
                $attempt->update(['status' => 'duplicate', 'failure_reason' => 'Payment already recorded.']);
                $this->recordRecovery($locked, $received, $event, $webhook->provider, 'A duplicate payment was received for an already-paid order.');

                return CollectionOutcome::DUPLICATE;
            }

            $received = Money::fromMinor($event->amountMinor, $event->currency);

            if ($received->minor <= 0) {
                $attempt->update(['status' => 'failed', 'failure_reason' => 'Payment amount must be greater than zero.']);
                $this->markForReview($locked, 'Payment event contained a zero or negative amount.');

                return CollectionOutcome::FAILED;
            }

            if (! $locked->isOpenAmount()) {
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

                    $this->recordRecovery($locked, $received, $event, $webhook->provider, 'Payment amount did not match the requested amount.');
                    $this->recordExceptionCollection($locked, $received, $event, $webhook->provider, CollectionStatus::Mismatch, 'Payment amount did not match the requested amount.');
                    $this->markForReview($locked, 'Payment amount does not match the requested amount.');
                    $this->events->record($locked, 'payment.mismatch', 'Payment received with a different amount; manual review required.', 'system', null, [
                        'expected' => $expected->toDecimal(),
                        'received' => $received->toDecimal(),
                    ]);

                    event(new PaymentMismatchDetected($locked, $received));

                    return CollectionOutcome::MISMATCH;
                }
            }

            if ($locked->status === OrderStatus::Expired || $locked->isExpired()) {
                $attempt->update([
                    'status' => 'late',
                    'failure_reason' => 'Payment arrived after the payment request expired.',
                ]);

                $this->recordRecovery($locked, $received, $event, $webhook->provider, 'Payment arrived after the payment request expired.');
                $this->recordExceptionCollection($locked, $received, $event, $webhook->provider, CollectionStatus::Late, 'Payment arrived after the request expired.');
                $this->markForReview($locked, 'Late payment received after expiry.');
                $this->events->record($locked, 'payment.late', 'Late payment recorded after expiry; manual reconciliation required.', 'system', null, [
                    'amount' => $received->toDecimal(),
                    'expired_at' => $locked->payment_expires_at->toIso8601String(),
                ]);

                event(new PaymentMismatchDetected($locked, $received, 'late'));

                return CollectionOutcome::LATE;
            }

            if (in_array($locked->status, [OrderStatus::Cancelled, OrderStatus::Failed], true)) {
                $attempt->update([
                    'status' => 'review',
                    'failure_reason' => 'Payment received for a closed order.',
                ]);

                $this->recordRecovery($locked, $received, $event, $webhook->provider, 'Payment received for a closed order.');
                $this->recordExceptionCollection($locked, $received, $event, $webhook->provider, CollectionStatus::Mismatch, 'Payment received for a closed order.');
                $this->markForReview($locked, 'Payment received for a closed order.');
                $this->events->record($locked, 'payment.closed_order', 'Payment recorded for a closed order; manual review required.', 'system', null, [
                    'amount' => $received->toDecimal(),
                ]);

                return CollectionOutcome::FAILED;
            }

            if (in_array($locked->status, [OrderStatus::Paid, OrderStatus::Processing, OrderStatus::Settled], true)) {
                $received = Money::fromMinor((int) $event->amountMinor, $event->currency);
                $attempt->update(['status' => 'duplicate', 'failure_reason' => 'Order already paid.']);
                $this->recordRecovery($locked, $received, $event, $webhook->provider, 'Payment received for an order that is already paid or settled.');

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

            CollectionAttempt::query()
                ->where('payment_order_id', $locked->id)
                ->whereIn('status', ['unmatched', 'mismatch', 'late', 'failed', 'review', 'misrouted'])
                ->update(['status' => 'resolved']);

            return $locked->refresh();
        });
    }

    private function recordExceptionCollection(
        PaymentOrder $order,
        Money $received,
        ProviderWebhookEvent $event,
        string $provider,
        CollectionStatus $status,
        string $reason,
    ): Collection {
        $transactionId = $event->providerTransactionId ?: 'nara-'.substr(hash('sha256', $order->public_reference.($event->paidAt ?? '')), 0, 32);

        return Collection::firstOrCreate(
            ['provider' => $provider, 'provider_transaction_id' => $transactionId],
            [
                'payment_order_id' => $order->id,
                'provider_reference' => $event->providerReference,
                'amount_minor' => $received->minor,
                'amount' => $received->toDecimal(),
                'currency' => $received->currency->value,
                'transaction_reference' => $order->public_reference,
                'status' => $status->value,
                'paid_at' => $event->paidAt ? Carbon::parse($event->paidAt) : now(),
                'raw_payload' => array_merge($event->raw, ['exception_reason' => $reason]),
            ],
        );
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
                'paid_at' => $event->paidAt ? Carbon::parse($event->paidAt) : now(),
                'raw_payload' => $event->raw,
            ],
        );

        if (! $collection->wasRecentlyCreated) {
            if (! in_array($collection->status, [CollectionStatus::Late, CollectionStatus::Mismatch], true)) {
                $attempt->update(['status' => 'duplicate', 'failure_reason' => 'Provider transaction already recorded.']);

                return;
            }

            $collection->update([
                'status' => CollectionStatus::Received->value,
                'provider_reference' => $event->providerReference,
                'paid_at' => $event->paidAt ? Carbon::parse($event->paidAt) : now(),
                'raw_payload' => $event->raw,
            ]);
        }

        $attempt->update(['status' => 'accepted']);

        $order->update([
            'status' => OrderStatus::Paid->value,
            'paid_at' => $collection->paid_at,
            'requires_review' => false,
            'collection_amount_minor' => $received->minor,
            'collection_amount' => $received->toDecimal(),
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

        $riskOrder = $order->refresh();
        $this->risk->assessCollection($riskOrder);

        event(new PaymentReceived($riskOrder->refresh(), $collection));
    }

    /**
     * Resolve the NARA virtual account that actually received the money.
     *
     * Webhooks may not include an order reference, and a provider can recycle
     * a retired account number for another merchant. Resolving the receiving
     * account lets NARA refuse to credit the wrong request.
     */
    private function resolveReceivingAccount(ProviderWebhookEvent $event, string $provider, ?PaymentOrder $order): ?VirtualAccount
    {
        $raw = $event->raw;

        if (isset($raw['receiving_account_fingerprint']) && is_string($raw['receiving_account_fingerprint'])) {
            $account = VirtualAccount::query()
                ->where('provider', $provider)
                ->where('account_number_fingerprint', $raw['receiving_account_fingerprint'])
                ->latest('id')
                ->first();

            if ($account !== null) {
                return $account;
            }
        }

        $accountNumber = trim((string) (
            $raw['account_number']
            ?? $raw['accountNumber']
            ?? $raw['destination_account']
            ?? $raw['destinationAccount']
            ?? ''
        ));

        if ($accountNumber === '' || $accountNumber === '***') {
            return null;
        }

        $currency = $event->currency?->value ?? $order?->collection_currency->value;

        if ($currency === null) {
            return null;
        }

        $fingerprint = VirtualAccount::fingerprintFor($provider, $currency, $accountNumber);

        $account = VirtualAccount::query()
            ->where('provider', $provider)
            ->where('account_number_fingerprint', $fingerprint)
            ->latest('id')
            ->first();

        if ($account !== null) {
            return $account;
        }

        $bankCode = trim((string) ($raw['bank_code'] ?? $raw['bankCode'] ?? ''));

        if ($bankCode === '') {
            return null;
        }

        $legacyHash = hash('sha256', implode('|', [$provider, $bankCode, $currency, $accountNumber]));

        return VirtualAccount::query()
            ->where('provider', $provider)
            ->where('account_number_hash', $legacyHash)
            ->latest('id')
            ->first();
    }

    /**
     * Explain why a payment must not be credited to the referenced order.
     */
    private function misrouteReason(?PaymentOrder $order, ?VirtualAccount $account): ?string
    {
        if ($account === null) {
            return null;
        }

        $isClosed = $account->isRetired() || $account->status === 'expired';

        if ($isClosed) {
            if ($order !== null && $order->id === $account->payment_order_id) {
                return null;
            }

            return 'Payment landed in a closed temporary account. That account number is permanently retired and is never credited to another request.';
        }

        if ($order !== null && $order->id !== $account->payment_order_id) {
            return 'Payment reference did not match the receiving account. The collection was held for review instead of crediting the referenced request.';
        }

        return null;
    }

    /**
     * Hold a misrouted collection in suspense without crediting any order.
     */
    private function recordMisrouted(
        ProviderWebhookEvent $event,
        WebhookEvent $webhook,
        ?PaymentOrder $referencedOrder,
        VirtualAccount $receivingAccount,
        string $reason,
    ): string {
        return DB::transaction(function () use ($event, $webhook, $referencedOrder, $receivingAccount, $reason): string {
            $providerTransactionId = (string) ($event->providerTransactionId ?? $event->providerReference ?? $event->orderReference);
            $accountOrder = $receivingAccount->order;

            CollectionAttempt::create([
                'payment_order_id' => $referencedOrder?->id ?? $receivingAccount->payment_order_id,
                'provider' => $webhook->provider,
                'provider_reference' => $providerTransactionId,
                'amount_minor' => $event->amountMinor,
                'currency' => $event->currency?->value,
                'status' => 'misrouted',
                'failure_reason' => $reason,
                'payload' => array_merge($event->raw, [
                    'referenced_order_reference' => $event->orderReference,
                    'receiving_account_last4' => substr($receivingAccount->accountNumber(), -4),
                    'receiving_account_order_reference' => $accountOrder?->public_reference,
                ]),
            ]);

            PaymentRecovery::query()->firstOrCreate(
                [
                    'provider' => $webhook->provider,
                    'provider_transaction_id' => $providerTransactionId,
                ],
                [
                    'payment_order_id' => $receivingAccount->payment_order_id,
                    'provider_reference' => $event->providerReference,
                    'order_reference' => $event->orderReference,
                    'amount_minor' => (int) ($event->amountMinor ?? 0),
                    'currency' => $event->currency?->value,
                    'receiving_account' => $receivingAccount->accountNumber(),
                    'status' => 'unmatched',
                    'reason' => $reason,
                    'payload' => array_merge($event->raw, [
                        'misrouted' => true,
                        'referenced_order_id' => $referencedOrder?->id,
                        'referenced_order_reference' => $event->orderReference,
                        'receiving_account_order_id' => $receivingAccount->payment_order_id,
                        'receiving_account_order_reference' => $accountOrder?->public_reference,
                    ]),
                ],
            );

            if ($event->amountMinor !== null && $event->amountMinor > 0 && $event->currency !== null) {
                $this->ledger->unmatchedCollection(
                    $webhook->provider,
                    $providerTransactionId,
                    Money::fromMinor((int) $event->amountMinor, $event->currency),
                    [
                        'misrouted' => true,
                        'provider_reference' => $event->providerReference,
                        'referenced_order_reference' => $event->orderReference,
                        'receiving_account_order_reference' => $accountOrder?->public_reference,
                        'reason' => $reason,
                    ],
                );
            }

            $metadata = [
                'amount' => $event->amountMinor,
                'currency' => $event->currency?->value,
                'receiving_account_last4' => substr($receivingAccount->accountNumber(), -4),
                'receiving_account_order_reference' => $accountOrder?->public_reference,
                'referenced_order_reference' => $event->orderReference,
            ];

            if ($referencedOrder !== null) {
                $this->events->record($referencedOrder, 'payment.misrouted', $reason, 'system', null, $metadata);
            }

            if ($accountOrder !== null && $accountOrder->id !== $referencedOrder?->id) {
                $this->events->record($accountOrder, 'payment.misrouted', $reason, 'system', null, $metadata);
            }

            Log::warning('Misrouted provider collection held in suspense', [
                'provider' => $webhook->provider,
                'provider_transaction_id' => $providerTransactionId,
                'referenced_order_reference' => $event->orderReference,
                'receiving_account_order_reference' => $accountOrder?->public_reference,
            ]);

            return CollectionOutcome::MISROUTED;
        });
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

    private function recordRecovery(
        PaymentOrder $order,
        Money $received,
        ProviderWebhookEvent $event,
        string $provider,
        string $reason,
    ): void {
        $providerTransactionId = (string) ($event->providerTransactionId ?? $event->providerReference ?? $event->orderReference);

        PaymentRecovery::query()->firstOrCreate(
            [
                'provider' => $provider,
                'provider_transaction_id' => $providerTransactionId,
            ],
            [
                'payment_order_id' => $order->id,
                'provider_reference' => $event->providerReference,
                'order_reference' => $order->public_reference,
                'amount_minor' => $received->minor,
                'currency' => $received->currency->value,
                'status' => 'unmatched',
                'reason' => $reason,
                'payload' => $event->raw,
            ],
        );

        $this->ledger->unmatchedCollection($provider, $providerTransactionId, $received, [
            'payment_order_id' => $order->id,
            'order_reference' => $order->public_reference,
            'reason' => $reason,
        ]);
    }
}
