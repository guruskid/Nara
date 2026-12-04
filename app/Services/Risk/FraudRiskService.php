<?php

namespace App\Services\Risk;

use App\Enums\CollectionStatus;
use App\Enums\SettlementStatus;
use App\Jobs\InitiateBeneficiaryPayout;
use App\Jobs\ProcessSuccessfulPayment;
use App\Models\BlockedIdentity;
use App\Models\PaymentOrder;
use App\Models\RiskAlert;
use Illuminate\Support\Facades\Log;

final class FraudRiskService
{
    public function __construct(
        private readonly NetworkIntelligenceService $network,
        private readonly IdentityGraphService $identityGraph,
        private readonly BehaviouralIntelligenceService $behavioural,
        private readonly EmailDomainIntelligenceService $emailIntelligence,
        private readonly FraudWatchlistService $watchlist,
        private readonly TransactionLimitService $limits,
        private readonly TransactionMonitoringService $monitoring,
    ) {}

    /**
     * Assess an order before its collection account is issued.
     *
     * @return string clear|review|hold|blocked
     */
    public function assessOrder(PaymentOrder $order): string
    {
        $status = 'clear';
        $score = 0;
        $reasons = [];

        $amount = (int) ($order->collection_amount_minor ?? 0);
        $reviewThreshold = (int) config('fraud.thresholds.review_amount_minor', 200000000);
        $holdThreshold = (int) config('fraud.thresholds.hold_amount_minor', 1000000000);

        foreach ($this->identityValues($order) as $type => $hashes) {
            foreach ($hashes as $hash) {
                $blocked = BlockedIdentity::query()
                    ->where('type', $type)
                    ->where('value_hash', $hash)
                    ->where('active', true)
                    ->where(function ($query): void {
                        $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                    })
                    ->exists();

                if ($blocked) {
                    $status = 'blocked';
                    $score = 100;
                    $reasons[] = 'Blocked '.$type.' match.';

                    break;
                }
            }
        }

        if ($status !== 'blocked' && $amount >= $holdThreshold) {
            [$status, $score] = $this->escalate($status, $score, 'hold', 80);
            $reasons[] = 'Amount is above the payout hold threshold.';
        } elseif ($status !== 'blocked' && $amount >= $reviewThreshold) {
            [$status, $score] = $this->escalate($status, $score, 'review', 50);
            $reasons[] = 'Amount is above the review threshold.';
        }

        $watchlist = $this->watchlist->matchOrder($order);

        if ($watchlist['blocked']) {
            $status = 'blocked';
            $score = 100;
        } elseif ($watchlist['score'] >= 50) {
            [$status, $score] = $this->escalate($status, $score, 'review', $watchlist['score']);
        }

        $reasons = array_merge($reasons, $watchlist['reasons']);

        $priorPaid = PaymentOrder::query()
            ->where('creator_email_hash', $order->creator_email_hash)
            ->whereKeyNot($order->id)
            ->whereNotNull('paid_at')
            ->exists();

        if (! $priorPaid && $amount >= $reviewThreshold) {
            [$status, $score] = $this->escalate($status, $score, 'review', 55);
            $reasons[] = 'First paid order for this creator.';
        }

        $velocity = PaymentOrder::query()
            ->where('creator_email_hash', $order->creator_email_hash)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        if ($velocity > (int) config('fraud.thresholds.velocity_orders_24h', 20)) {
            [$status, $score] = $this->escalate($status, $score, 'review', 60);
            $reasons[] = 'High order velocity in 24 hours.';
        }

        $changedBeneficiary = PaymentOrder::query()
            ->where('creator_email_hash', $order->creator_email_hash)
            ->whereKeyNot($order->id)
            ->where('beneficiary_id', '!=', $order->beneficiary_id)
            ->where('created_at', '>=', now()->subHours((int) config('fraud.thresholds.beneficiary_change_hours', 48)))
            ->exists();

        if ($changedBeneficiary) {
            [$status, $score] = $this->escalate($status, $score, 'review', 65);
            $reasons[] = 'Beneficiary changed recently for this creator.';
        }

        $network = $this->network->assessOrder($order);

        if ($network['score'] >= 70) {
            [$status, $score] = $this->escalate($status, $score, 'hold', $network['score']);
        } elseif ($network['score'] >= 50) {
            [$status, $score] = $this->escalate($status, $score, 'review', $network['score']);
        }

        $reasons = array_merge($reasons, $network['reasons']);

        if ($order->beneficiary !== null) {
            $identity = $this->identityGraph->assess($order->beneficiary, $order);

            if ($identity['score'] >= 70) {
                [$status, $score] = $this->escalate($status, $score, 'hold', $identity['score']);
            } elseif ($identity['score'] >= 50) {
                [$status, $score] = $this->escalate($status, $score, 'review', $identity['score']);
            }

            $reasons = array_merge($reasons, $identity['reasons']);
        }

        $email = $this->emailIntelligence->assessOrder($order);

        if (($email['signals']['blocked_email'] ?? false) || ($email['signals']['blocked_domain'] ?? false)) {
            $status = 'blocked';
            $score = 100;
        } elseif ($email['score'] >= 70) {
            [$status, $score] = $this->escalate($status, $score, 'hold', $email['score']);
        } elseif ($email['score'] >= 50) {
            [$status, $score] = $this->escalate($status, $score, 'review', $email['score']);
        }

        $reasons = array_merge($reasons, $email['reasons']);

        $limits = $this->limits->assess($order);

        if ($limits['status'] === 'hold') {
            [$status, $score] = $this->escalate($status, $score, 'hold', 85);
        } elseif ($limits['status'] === 'review') {
            [$status, $score] = $this->escalate($status, $score, 'review', 55);
        }

        $reasons = array_merge($reasons, $limits['reasons']);

        $monitoring = $this->monitoring->assessOrder($order);

        if ($monitoring['status'] === 'review') {
            [$status, $score] = $this->escalate($status, $score, 'review', 55);
        }

        $reasons = array_merge($reasons, $monitoring['reasons']);

        $behavioural = $this->behavioural->assessOrder($order);

        if ($behavioural['score'] >= 70) {
            [$status, $score] = $this->escalate($status, $score, 'hold', $behavioural['score']);
        } elseif ($behavioural['score'] >= 50) {
            [$status, $score] = $this->escalate($status, $score, 'review', $behavioural['score']);
        }

        $reasons = array_merge($reasons, $behavioural['reasons']);

        if ($amount >= $reviewThreshold) {
            app(ScreeningService::class)->screen('payment_order', $order->id, $order->creator_name, [
                'amount_minor' => $amount,
                'currency' => $order->collection_currency->value,
            ]);
        }

        $this->apply($order, $status, $score, $reasons, 'order_assessment');

        return $status;
    }

    public function assessCollection(PaymentOrder $order): void
    {
        $reasons = [];
        $status = $order->risk_status === 'blocked' ? 'blocked' : 'clear';
        $score = (int) $order->risk_score;

        $payerCount = PaymentOrder::query()
            ->where('beneficiary_id', $order->beneficiary_id)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', now()->subDay())
            ->distinct()
            ->count('creator_email_hash');

        if ($payerCount > (int) config('fraud.thresholds.mule_payers_24h', 10)) {
            [$status, $score] = $this->escalate($status, $score, 'hold', 75);
            $reasons[] = 'Many distinct payers to one beneficiary in 24 hours.';
        }

        $collections = (int) $order->collections()
            ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
            ->sum('amount_minor');
        $refunds = (int) $order->refunds()
            ->whereIn('status', ['requested', 'pending', 'completed', 'successful'])
            ->sum('amount_minor');

        if ($collections > 0) {
            $ratio = ($refunds * 100) / $collections;

            if ($ratio >= (int) config('fraud.thresholds.refund_ratio_percent', 30) && $refunds > 0) {
                [$status, $score] = $this->escalate($status, $score, 'review', 60);
                $reasons[] = 'Refund ratio is above the configured threshold.';
            }
        }

        if ($reasons !== []) {
            $this->apply($order, $status, $score, $reasons, 'collection_assessment');
        }
    }

    public function assessRefund(PaymentOrder $order, int $amountMinor): void
    {
        $collected = (int) ($order->collection_amount_minor ?? 0);
        $reasons = [];

        if ($collected > 0 && $amountMinor * 100 / $collected >= 50) {
            $reasons[] = 'Large refund relative to the collection.';
        }

        if ($order->refunds()->exists()) {
            $reasons[] = 'Repeat refund request.';
        }

        if ($reasons !== []) {
            RiskAlert::query()->create([
                'payment_order_id' => $order->id,
                'type' => 'refund_abuse',
                'severity' => 'high',
                'status' => 'open',
                'score' => 65,
                'reasons' => $reasons,
                'metadata' => ['amount_minor' => $amountMinor],
            ]);
        }
    }

    public function hold(PaymentOrder $order, string $reason, int $hours = 24): void
    {
        $order->update([
            'risk_status' => 'hold',
            'risk_score' => max(80, (int) $order->risk_score),
            'risk_hold_until' => now()->addHours(max(1, $hours)),
            'risk_reason' => $reason,
            'requires_review' => true,
        ]);

        $this->alert($order, 'manual_hold', 'high', [$reason], ['hold_until' => now()->addHours($hours)->toIso8601String()]);
    }

    public function block(PaymentOrder $order, string $reason): void
    {
        $order->update([
            'risk_status' => 'blocked',
            'risk_score' => 100,
            'risk_hold_until' => null,
            'risk_reason' => $reason,
            'requires_review' => true,
        ]);

        $this->alert($order, 'manual_block', 'critical', [$reason]);
    }

    public function clear(PaymentOrder $order, string $reason = 'Cleared by compliance review.'): void
    {
        $order->update([
            'risk_status' => 'clear',
            'risk_score' => 0,
            'risk_hold_until' => null,
            'risk_reason' => null,
            'requires_review' => false,
        ]);

        RiskAlert::query()
            ->where('payment_order_id', $order->id)
            ->where('status', 'open')
            ->update([
                'status' => 'resolved',
                'resolution' => $reason,
                'resolved_at' => now(),
            ]);

        $settlement = $order->settlement;

        if ($settlement !== null && $settlement->status === SettlementStatus::OnHold) {
            $settlement->update([
                'status' => SettlementStatus::Ready->value,
                'failure_reason' => null,
            ]);

            InitiateBeneficiaryPayout::dispatch($settlement->id)->onQueue('payouts');

            return;
        }

        if ($settlement === null && $order->paid_at !== null) {
            ProcessSuccessfulPayment::dispatch($order->id)->onQueue('settlements');
        }
    }

    public function isBlocked(PaymentOrder $order): bool
    {
        return $order->risk_status === 'blocked';
    }

    /**
     * Return every canonical hash used for an identity so a block matches
     * regardless of whether it was created from a raw value or a stored hash.
     *
     * @return array<string, array<int, string>>
     */
    private function identityValues(PaymentOrder $order): array
    {
        $metadata = (array) ($order->metadata ?? []);
        $beneficiary = $order->beneficiary;

        $email = $order->creatorEmail();
        $phone = $order->creatorPhone();
        $phoneDigits = $phone !== null ? preg_replace('/\D+/', '', $phone) : null;
        $accountNumber = $beneficiary?->accountNumber();

        $values = [
            'email' => array_filter([
                $order->creator_email_hash,
                $email !== null ? $this->hash($email) : null,
            ]),
            'phone' => array_filter([
                $beneficiary?->phone_hash,
                $phoneDigits !== null && $phoneDigits !== '' ? hash('sha256', $phoneDigits) : null,
                $phone !== null ? $this->hash($phone) : null,
            ]),
            'ip' => isset($metadata['ip']) ? [hash('sha256', (string) $metadata['ip'])] : [],
            'device' => filled($order->device_hash) ? [trim((string) $order->device_hash)] : [],
            'bank_account' => array_filter([
                $beneficiary?->account_number_hash,
                $accountNumber !== null && $accountNumber !== '' ? $this->hash($accountNumber) : null,
            ]),
        ];

        return array_map(
            fn (array $hashes): array => array_values(array_unique($hashes)),
            $values,
        );
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function escalate(string $current, int $score, string $next, int $nextScore): array
    {
        $rank = ['clear' => 0, 'review' => 1, 'hold' => 2, 'blocked' => 3];

        if ($rank[$next] > $rank[$current]) {
            return [$next, max($score, $nextScore)];
        }

        return [$current, max($score, $nextScore)];
    }

    /**
     * @param  array<int, string>  $reasons
     * @param  array<string, mixed>  $metadata
     */
    private function apply(PaymentOrder $order, string $status, int $score, array $reasons, string $type): void
    {
        if ($status === 'clear' || $reasons === []) {
            return;
        }

        $order->update([
            'risk_status' => $status,
            'risk_score' => $score,
            'risk_reason' => implode(' ', $reasons),
            'requires_review' => true,
            'risk_hold_until' => $status === 'hold' ? now()->addHours(24) : null,
        ]);

        $this->alert($order, $type, $status === 'blocked' ? 'critical' : ($status === 'hold' ? 'high' : 'medium'), $reasons);
    }

    /**
     * @param  array<int, string>  $reasons
     * @param  array<string, mixed>  $metadata
     */
    private function alert(PaymentOrder $order, string $type, string $severity, array $reasons, array $metadata = []): void
    {
        RiskAlert::query()->create([
            'payment_order_id' => $order->id,
            'type' => $type,
            'severity' => $severity,
            'status' => 'open',
            'score' => (int) $order->risk_score,
            'reasons' => $reasons,
            'metadata' => $metadata,
        ]);

        Log::warning('Risk alert raised', [
            'order_id' => $order->id,
            'type' => $type,
            'severity' => $severity,
            'reasons' => $reasons,
        ]);
    }

    private function hash(string $value): string
    {
        return hash('sha256', mb_strtolower(trim($value)));
    }
}
