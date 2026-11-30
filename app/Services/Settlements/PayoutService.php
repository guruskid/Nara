<?php

namespace App\Services\Settlements;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Enums\SettlementStatus;
use App\Exceptions\RiskHoldException;
use App\Models\PaymentOrderEvent;
use App\Models\Payout;
use App\Models\Settlement;
use App\Services\Admin\EmergencyControlService;
use App\Services\Compliance\BeneficiaryVerificationService;
use App\Services\Payments\DTO\PayoutRequest;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Risk\PayoutDestinationIntelligenceService;
use App\Services\Risk\TransactionLimitService;
use App\Support\SecureToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class PayoutService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
        private readonly SettlementService $settlements,
        private readonly PayoutDestinationIntelligenceService $destinationIntelligence,
        private readonly BeneficiaryVerificationService $verification,
        private readonly TransactionLimitService $limits,
    ) {}

    public function initiate(Settlement $settlement, bool $forceNew = false): Payout
    {
        $settlement->refresh();
        $order = $settlement->order;
        $beneficiary = $settlement->beneficiary;

        if (! $beneficiary->isVerified()) {
            throw new PaymentProviderException('Beneficiary bank account is not verified. Payout blocked.');
        }

        if (app(EmergencyControlService::class)->enabled('pause_payouts')) {
            $hold = $this->verification->placeHold($order, 'Emergency: provider payouts are paused.');

            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'payout.emergency_paused',
                'description' => 'Provider payouts paused by an emergency control.',
                'actor_type' => 'system',
                'metadata' => ['hold_id' => $hold->id],
                'occurred_at' => now(),
            ]);

            throw new RiskHoldException('Provider payouts are paused.');
        }

        if ($order->activeSettlementHold() !== null || $order->riskBlocksPayout()) {
            $settlement->update([
                'status' => SettlementStatus::OnHold->value,
                'failure_reason' => 'Payout held by risk controls: '.($order->risk_reason ?: 'manual review required'),
            ]);

            $order->update([
                'status' => OrderStatus::RequiresReview->value,
                'requires_review' => true,
            ]);

            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'payout.held',
                'description' => 'Payout held by risk controls.',
                'actor_type' => 'system',
                'metadata' => ['risk_status' => $order->risk_status],
                'occurred_at' => now(),
            ]);

            throw new RiskHoldException('Payout is on hold pending risk review.');
        }

        $limits = $this->limits->assess($order);

        if ($limits['status'] === 'hold') {
            $reason = 'Cumulative transaction limit: '.implode(' ', $limits['reasons']);
            $hold = $this->verification->placeHold($order, $reason);

            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'payout.limit_held',
                'description' => 'Payout held by cumulative transaction limits.',
                'actor_type' => 'system',
                'metadata' => ['reasons' => $limits['reasons'], 'hold_id' => $hold->id],
                'occurred_at' => now(),
            ]);

            throw new RiskHoldException('Cumulative transaction limit requires review.');
        }

        $cooloffHours = (int) config('payout_intelligence.thresholds.payout_cooloff_hours', 0);

        if ($cooloffHours > 0) {
            $collection = $order->collections()->latest('paid_at')->first();
            $paidAt = $collection?->paid_at ?? $order->paid_at;

            if ($paidAt !== null && $paidAt->gt(now()->subHours($cooloffHours))) {
                $until = $paidAt->copy()->addHours($cooloffHours);
                $reason = 'Payout cooling-off period until '.$until->toDayDateTimeString().'.';
                $hold = $this->verification->placeHold($order, $reason);

                PaymentOrderEvent::create([
                    'payment_order_id' => $order->id,
                    'event_type' => 'payout.cooloff_held',
                    'description' => $reason,
                    'actor_type' => 'system',
                    'metadata' => ['hold_id' => $hold->id, 'cooloff_until' => $until->toIso8601String()],
                    'occurred_at' => now(),
                ]);

                throw new RiskHoldException('Payout cooling-off period has not elapsed.');
            }
        }

        $destination = $this->destinationIntelligence->assess($order, $settlement);

        if ($destination['hold']) {
            $reason = 'Payout destination review: '.implode(' ', $destination['reasons']);

            $hold = $this->verification->placeHold($order, $reason);

            PaymentOrderEvent::create([
                'payment_order_id' => $order->id,
                'event_type' => 'payout.destination_held',
                'description' => 'Payout destination held for review.',
                'actor_type' => 'system',
                'metadata' => [
                    'score' => $destination['score'],
                    'reasons' => $destination['reasons'],
                    'hold_id' => $hold->id,
                ],
                'occurred_at' => now(),
            ]);

            throw new RiskHoldException('Payout destination requires review.');
        }

        $provider = $this->providers->forPayout($settlement->settlement_currency);
        $retryAttempt = $forceNew ? $settlement->attempts + 1 : 0;
        $clientReference = $forceNew
            ? 'NARP-'.$settlement->id.'-R'.$retryAttempt.'-'.strtoupper(SecureToken::generate(4))
            : 'NARP-'.$settlement->id.'-'.strtoupper(SecureToken::generate(6));
        $idempotencyKey = 'payout:settlement:'.$settlement->id.($forceNew ? ':retry:'.$retryAttempt : '');

        [$payout, $created] = DB::transaction(function () use ($settlement, $provider, $clientReference, $idempotencyKey, $forceNew): array {
            /** @var Settlement $locked */
            $locked = Settlement::query()->whereKey($settlement->id)->lockForUpdate()->firstOrFail();

            $existing = Payout::query()->where('settlement_id', $locked->id)->latest('id')->first();

            if (! $forceNew && $existing !== null) {
                return [$existing, false];
            }

            $payout = Payout::create([
                'settlement_id' => $locked->id,
                'provider' => $provider->slug(),
                'provider_reference' => $clientReference,
                'client_reference' => $clientReference,
                'idempotency_key' => $idempotencyKey,
                'amount_minor' => $locked->net_minor,
                'currency' => $locked->settlement_currency->value,
                'status' => PayoutStatus::Pending->value,
                'attempts' => 0,
                'requested_at' => now(),
            ]);

            $locked->update(['status' => SettlementStatus::PayoutQueued->value]);

            return [$payout, true];
        });

        if (! $created) {
            return $payout;
        }

        $settlement->refresh();

        try {
            $result = $provider->initiatePayout(new PayoutRequest(
                reference: $clientReference,
                idempotencyKey: $idempotencyKey,
                amount: $settlement->netMoney(),
                accountName: $beneficiary->account_name,
                accountNumber: $beneficiary->accountNumber(),
                bankCode: $beneficiary->bank_code,
                bankName: $beneficiary->bank_name,
                narration: 'NARA payout '.$order->public_reference,
                currency: $settlement->settlement_currency,
                country: $beneficiary->country,
                metadata: ['order_reference' => $order->public_reference],
            ));
        } catch (\Throwable $exception) {
            $definitiveFailure = $exception instanceof PaymentProviderException
                && $exception->providerStatusCode !== null
                && $exception->providerStatusCode >= 400
                && $exception->providerStatusCode < 500;

            if ($definitiveFailure) {
                $this->settlements->payoutFailed($settlement, $payout, $exception->getMessage());

                return $payout->refresh();
            }

            $payout->update([
                'status' => PayoutStatus::Unknown->value,
                'failure_reason' => mb_substr($exception->getMessage(), 0, 2000),
                'last_checked_at' => now(),
                'provider_payload' => ['error' => $exception->getMessage()],
            ]);

            $settlement->update(['status' => SettlementStatus::PayoutProcessing->value]);

            Log::critical('Payout initiation outcome unknown. Manual verification required before any retry.', [
                'settlement_id' => $settlement->id,
                'payout_id' => $payout->id,
                'message' => $exception->getMessage(),
            ]);

            return $payout->refresh();
        }

        $payout->update([
            'provider_reference' => $result->providerReference,
            'status' => $result->status->value,
            'attempts' => 1,
            'last_checked_at' => now(),
            'failure_reason' => $result->message,
            'provider_payload' => $result->raw,
            'completed_at' => $result->status === PayoutStatus::Successful ? now() : null,
        ]);

        if ($result->status === PayoutStatus::Successful) {
            $this->settlements->payoutSucceeded($settlement, $payout);
        } elseif ($result->status === PayoutStatus::Failed) {
            $this->settlements->payoutFailed($settlement, $payout, $result->message ?? 'Provider rejected the payout.');
        } else {
            $this->settlements->markPayoutProcessing($settlement, $payout);
        }

        return $payout->refresh();
    }

    public function verify(Payout $payout): Payout
    {
        $payout->refresh();

        if ($payout->status->isTerminal()) {
            return $payout;
        }

        $provider = $this->providers->driver($payout->provider);
        $settlement = $payout->settlement;

        try {
            $result = $provider->lookupPayout($payout->provider_reference ?: $payout->client_reference);
        } catch (\Throwable $exception) {
            $payout->update([
                'last_checked_at' => now(),
                'failure_reason' => mb_substr($exception->getMessage(), 0, 2000),
            ]);

            Log::warning('Payout status lookup failed', [
                'payout_id' => $payout->id,
                'message' => $exception->getMessage(),
            ]);

            return $payout->refresh();
        }

        if ($result->status === PayoutStatus::Successful) {
            if ($result->amount->isPositive() && $result->amount->compareTo($payout->amountMoney()) !== 0) {
                $this->settlements->payoutFailed(
                    $settlement,
                    $payout,
                    sprintf('Provider reported a successful payout of %s, expected %s.', $result->amount->format(), $payout->amountMoney()->format()),
                );

                return $payout->refresh();
            }

            $this->settlements->payoutSucceeded($settlement, $payout);
        } elseif ($result->status === PayoutStatus::Failed || $result->status === PayoutStatus::Reversed) {
            $this->settlements->payoutFailed(
                $settlement,
                $payout,
                $result->message ?? 'Provider reported the payout as '.$result->status->label().'.',
            );
        } else {
            $payout->update([
                'status' => $result->status->value,
                'last_checked_at' => now(),
                'attempts' => $payout->attempts + 1,
                'provider_payload' => $result->raw,
            ]);
        }

        return $payout->refresh();
    }

    public function retryManually(Payout $previous, int $adminId): Payout
    {
        $previous->refresh();
        $settlement = $previous->settlement;
        $order = $settlement->order;

        if ($previous->status === PayoutStatus::Successful) {
            throw new PaymentProviderException('This payout is already successful. A retry would duplicate funds.');
        }

        if ($previous->status === PayoutStatus::Unknown || $previous->status === PayoutStatus::Processing) {
            throw new PaymentProviderException('Payout status is not confirmed. Query the provider and resolve the existing payout before retrying.');
        }

        $confirmed = $this->verify($previous);

        if ($confirmed->status !== PayoutStatus::Failed && $confirmed->status !== PayoutStatus::Reversed) {
            throw new PaymentProviderException('Provider does not confirm this payout as failed. No retry was created.');
        }

        $settlement->update([
            'status' => SettlementStatus::Ready->value,
            'failure_reason' => null,
        ]);
        $order->update(['status' => OrderStatus::Processing->value, 'requires_review' => false]);

        PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => 'payout.retry_approved',
            'description' => 'Administrator approved a payout retry after verifying the previous payout failed.',
            'actor_type' => 'admin',
            'actor_id' => (string) $adminId,
            'occurred_at' => now(),
        ]);

        return $this->initiate($settlement->refresh(), true);
    }
}
