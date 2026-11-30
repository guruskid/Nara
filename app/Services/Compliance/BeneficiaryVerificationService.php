<?php

namespace App\Services\Compliance;

use App\Enums\CollectionStatus;
use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Enums\VerificationStatus;
use App\Jobs\ProcessSuccessfulPayment;
use App\Mail\BeneficiaryKycRequired;
use App\Mail\BeneficiaryVerificationApproved;
use App\Mail\BeneficiaryVerificationRejected;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\BeneficiaryVerificationToken;
use App\Models\Collection;
use App\Models\ComplianceAuditLog;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use App\Models\RiskAlert;
use App\Models\RiskAssessment;
use App\Models\SettlementHold;
use App\Services\Risk\ScreeningService;
use App\Services\Risk\TransactionLimitService;
use App\Services\SettingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class BeneficiaryVerificationService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly BeneficiaryTokenService $tokens,
        private readonly TransactionLimitService $limits,
    ) {}

    /**
     * @return array{hold: bool, reason: ?string, threshold: int, cumulative: int, required: bool}
     */
    public function evaluatePayment(PaymentOrder $order): array
    {
        $beneficiary = $order->beneficiary;

        if ($beneficiary === null) {
            return ['hold' => true, 'reason' => 'Beneficiary profile is missing.', 'threshold' => 0, 'cumulative' => 0, 'required' => true];
        }

        $this->syncContactDetails($beneficiary, $order);

        $amount = (int) ($order->collection_amount_minor ?? 0);
        $cumulative = $this->cumulativeReceived($beneficiary, $order->id) + $amount;
        $threshold = $this->settings->beneficiaryKycThreshold($order->collection_currency);

        $reverificationDue = $beneficiary->isKycVerified()
            && $beneficiary->verified_at !== null
            && $beneficiary->verified_at->lt(now()->subDays($this->settings->int('beneficiary_kyc_reverification_days', (int) config('compliance.beneficiary_kyc.reverification_days', 365))));

        $thresholdTriggered = ($amount >= $threshold || $cumulative >= $threshold)
            && ! $beneficiary->isKycVerified();

        $kycRequired = $this->settings->beneficiaryKycMandatory()
            || $thresholdTriggered
            || $reverificationDue
            || in_array($beneficiary->kyc_status, ['pending', 'rejected', 'expired'], true)
            || $beneficiary->verification_status !== VerificationStatus::Verified
            || $beneficiary->isSuspended();

        $riskScore = max((int) $beneficiary->risk_score, (int) $order->risk_score);
        $riskLevel = $this->riskLevel($riskScore);
        $complianceReview = $riskScore >= 70
            || $order->risk_status === 'blocked'
            || in_array($beneficiary->sanctions_status, ['potential_match', 'blocked'], true)
            || $order->activeSettlementHold() !== null;
        $limitAssessment = $this->limits->assess($order);
        $limitHold = $limitAssessment['status'] === 'hold';

        if ($limitHold) {
            $complianceReview = true;
        }

        $required = $kycRequired || $complianceReview;

        $rules = $limitAssessment['reasons'];

        if ($thresholdTriggered && $amount >= $threshold) {
            $rules[] = 'Single payment is at or above the KYC threshold.';
        }

        if ($thresholdTriggered && $cumulative >= $threshold && $amount < $threshold) {
            $rules[] = 'Cumulative payments are at or above the KYC threshold.';
        }

        if ($reverificationDue) {
            $rules[] = 'Beneficiary reverification interval has elapsed.';
        }

        if (in_array($beneficiary->sanctions_status, ['potential_match', 'blocked'], true)) {
            $rules[] = 'Sanctions screening requires review.';
        }

        if (! $beneficiary->isKycVerified() && ($thresholdTriggered || $reverificationDue)) {
            $rules[] = 'Beneficiary KYC is not verified.';
        }

        if ($beneficiary->verification_status !== VerificationStatus::Verified) {
            $rules[] = 'Destination bank account is not verified.';
        }

        if ($beneficiary->isSuspended()) {
            $rules[] = 'Beneficiary account is suspended.';
        }

        if ($riskScore >= 70) {
            $rules[] = 'Risk score requires compliance review.';
        }

        RiskAssessment::query()->create([
            'beneficiary_id' => $beneficiary->id,
            'payment_order_id' => $order->id,
            'risk_score' => $riskScore,
            'risk_level' => $riskLevel,
            'triggered_rules' => $rules,
            'assessment_result' => $complianceReview ? 'compliance_review' : ($kycRequired ? 'verification_required' : 'normal'),
            'assessed_at' => now(),
        ]);

        $beneficiary->update([
            'risk_score' => $riskScore,
            'risk_level' => $riskLevel,
            'last_reviewed_at' => now(),
        ]);

        if (! $required) {
            return ['hold' => false, 'reason' => null, 'threshold' => $threshold, 'cumulative' => $cumulative, 'required' => false];
        }

        $reason = $limitHold
            ? 'Cumulative transaction limit reached before settlement.'
            : (($kycRequired && ! $beneficiary->isKycVerified())
                ? 'Beneficiary identity verification is required before settlement.'
                : ($complianceReview
                    ? 'Compliance review required before settlement.'
                    : 'Beneficiary identity verification is required before settlement.'));

        $this->hold($order, $beneficiary, $amount, $order->collection_currency->value, $reason);

        if ($thresholdTriggered) {
            $this->holdOutstandingOrders($beneficiary, $order, $reason);
        }

        if ($kycRequired && ! $beneficiary->isKycVerified()) {
            $this->requestVerification($beneficiary, $order);
        }

        return ['hold' => true, 'reason' => $reason, 'threshold' => $threshold, 'cumulative' => $cumulative, 'required' => true];
    }

    public function requestVerification(Beneficiary $beneficiary, ?PaymentOrder $order = null, ?string $reason = null): void
    {
        if ($beneficiary->kyc_status === 'verified' && $beneficiary->isActive()) {
            return;
        }

        $issued = $this->tokens->issue($beneficiary, $order);
        $url = route('beneficiary.verify.show', ['token' => $issued['token']]);

        $beneficiary->update(['kyc_status' => $beneficiary->kyc_status === 'rejected' ? 'pending' : $beneficiary->kyc_status]);

        $email = $beneficiary->email();

        if (blank($email)) {
            Log::warning('Beneficiary KYC invitation not sent because no email is available', ['beneficiary_id' => $beneficiary->id]);

            return;
        }

        try {
            Mail::to($email)->queue(new BeneficiaryKycRequired($beneficiary, $url, $reason));
        } catch (\Throwable $exception) {
            Log::warning('Beneficiary KYC email failed', ['beneficiary_id' => $beneficiary->id, 'message' => $exception->getMessage()]);
        }
    }

    public function approve(Beneficiary $beneficiary, ?AdminUser $admin = null, string $note = 'Manual KYC approval'): void
    {
        DB::transaction(function () use ($beneficiary, $admin, $note): void {
            $previous = $beneficiary->only(['kyc_status', 'status', 'verified_at']);

            $beneficiary->update([
                'kyc_status' => 'verified',
                'status' => 'active',
                'verified_at' => now(),
                'last_reviewed_at' => now(),
            ]);

            $beneficiary->kycRecords()->latest('id')->first()?->update([
                'verification_status' => 'verified',
                'completed_at' => now(),
            ]);

            ComplianceAuditLog::query()->create([
                'administrator_id' => $admin?->id,
                'beneficiary_id' => $beneficiary->id,
                'action' => 'beneficiary.kyc_approved',
                'previous_state' => $previous,
                'new_state' => $beneficiary->only(['kyc_status', 'status', 'verified_at']),
                'reason' => $note,
                'ip_address' => request()->ip(),
            ]);

        });

        $screening = app(ScreeningService::class)->screen('beneficiary', $beneficiary->id, $beneficiary->full_name, [
            'email' => $beneficiary->email(),
            'phone' => $beneficiary->phone(),
        ]);

        $sanctionsStatus = match ($screening->status) {
            'clear' => 'clear',
            'blocked' => 'blocked',
            'potential_match' => 'potential_match',
            default => 'unscreened',
        };

        $beneficiary->update([
            'sanctions_status' => $sanctionsStatus,
            'last_screened_at' => now(),
        ]);

        if ($this->settings->settlementAutoReleaseEnabled() && ! in_array($sanctionsStatus, ['potential_match', 'blocked'], true)) {
            $this->releaseKycHolds($beneficiary, $admin, $note);
        }

        $email = $beneficiary->email();

        if (filled($email)) {
            try {
                Mail::to($email)->queue(new BeneficiaryVerificationApproved($beneficiary));
            } catch (\Throwable $exception) {
                Log::warning('Beneficiary approval email failed', ['beneficiary_id' => $beneficiary->id, 'message' => $exception->getMessage()]);
            }
        }
    }

    public function reject(Beneficiary $beneficiary, ?AdminUser $admin, string $reason): void
    {
        $previous = $beneficiary->only(['kyc_status', 'status']);

        $beneficiary->update([
            'kyc_status' => 'rejected',
            'last_reviewed_at' => now(),
        ]);

        $beneficiary->kycRecords()->latest('id')->first()?->update([
            'verification_status' => 'rejected',
            'completed_at' => now(),
            'metadata' => array_merge((array) $beneficiary->kycRecords()->latest('id')->first()?->metadata, ['rejection_reason' => $reason]),
        ]);

        ComplianceAuditLog::query()->create([
            'administrator_id' => $admin?->id,
            'beneficiary_id' => $beneficiary->id,
            'action' => 'beneficiary.kyc_rejected',
            'previous_state' => $previous,
            'new_state' => $beneficiary->only(['kyc_status']),
            'reason' => $reason,
            'ip_address' => request()->ip(),
        ]);

        $email = $beneficiary->email();

        if (filled($email)) {
            try {
                Mail::to($email)->queue(new BeneficiaryVerificationRejected($beneficiary));
            } catch (\Throwable $exception) {
                Log::warning('Beneficiary rejection email failed', ['beneficiary_id' => $beneficiary->id, 'message' => $exception->getMessage()]);
            }
        }
    }

    public function suspend(Beneficiary $beneficiary, AdminUser $admin, string $reason): void
    {
        $beneficiary->update(['status' => 'suspended', 'last_reviewed_at' => now()]);

        ComplianceAuditLog::query()->create([
            'administrator_id' => $admin->id,
            'beneficiary_id' => $beneficiary->id,
            'action' => 'beneficiary.suspended',
            'new_state' => ['status' => 'suspended'],
            'reason' => $reason,
            'ip_address' => request()->ip(),
        ]);
    }

    public function reactivate(Beneficiary $beneficiary, AdminUser $admin, string $reason): void
    {
        $beneficiary->update(['status' => 'active', 'last_reviewed_at' => now()]);

        ComplianceAuditLog::query()->create([
            'administrator_id' => $admin->id,
            'beneficiary_id' => $beneficiary->id,
            'action' => 'beneficiary.reactivated',
            'new_state' => ['status' => 'active'],
            'reason' => $reason,
            'ip_address' => request()->ip(),
        ]);
    }

    public function placeHold(PaymentOrder $order, string $reason, ?AdminUser $admin = null): SettlementHold
    {
        $hold = $this->hold(
            $order,
            $order->beneficiary,
            (int) ($order->collection_amount_minor ?? 0),
            $order->collection_currency->value,
            $reason,
        );

        ComplianceAuditLog::query()->create([
            'administrator_id' => $admin?->id,
            'beneficiary_id' => $order->beneficiary_id,
            'payment_order_id' => $order->id,
            'action' => 'settlement.hold_placed',
            'new_state' => ['hold_id' => $hold->id, 'hold_status' => 'active'],
            'reason' => $reason,
            'ip_address' => request()->ip(),
        ]);

        return $hold;
    }

    public function releaseHold(SettlementHold $hold, ?AdminUser $admin, string $reason): void
    {
        DB::transaction(function () use ($hold, $admin, $reason): void {
            $hold->update([
                'hold_status' => 'released',
                'released_by' => $admin?->id,
                'released_at' => now(),
                'release_reason' => $reason,
            ]);

            $order = $hold->order;

            if ($order === null) {
                return;
            }

            $remaining = $order->settlementHolds()->where('hold_status', 'active')->exists();

            if (! $remaining) {
                $blocked = $order->risk_status === 'blocked';

                $order->update([
                    'requires_review' => false,
                    'risk_status' => $blocked ? 'blocked' : 'clear',
                    'risk_reason' => $blocked ? $order->risk_reason : null,
                    'risk_score' => $blocked ? (int) $order->risk_score : 0,
                ]);

                if (! $blocked) {
                    $beneficiary = $order->beneficiary;

                    if ($beneficiary !== null && ! SettlementHold::query()
                        ->where('beneficiary_id', $beneficiary->id)
                        ->where('hold_status', 'active')
                        ->exists()) {
                        $beneficiary->update([
                            'risk_score' => 0,
                            'risk_level' => 'low',
                        ]);
                    }
                }
            }

            $settlement = $order->settlement;

            if (! $remaining && $order->paid_at !== null && $order->status !== OrderStatus::Settled) {
                $shouldQueue = $settlement === null || $settlement->status === SettlementStatus::OnHold;

                if ($settlement !== null && $settlement->status === SettlementStatus::OnHold) {
                    $settlement->update(['status' => SettlementStatus::Ready->value, 'failure_reason' => null]);
                }

                if ($shouldQueue) {
                    DB::afterCommit(fn () => ProcessSuccessfulPayment::dispatch($order->id)->onQueue('settlements'));
                }
            }

            ComplianceAuditLog::query()->create([
                'administrator_id' => $admin?->id,
                'beneficiary_id' => $hold->beneficiary_id,
                'payment_order_id' => $order->id,
                'action' => 'settlement.hold_released',
                'new_state' => ['hold_status' => 'released'],
                'reason' => $reason,
                'ip_address' => request()->ip(),
            ]);
        });
    }

    public function activeHold(PaymentOrder $order): ?SettlementHold
    {
        return $order->settlementHolds()->where('hold_status', 'active')->latest('id')->first();
    }

    private function hold(PaymentOrder $order, Beneficiary $beneficiary, int $amount, string $currency, string $reason): SettlementHold
    {
        $existing = $order->settlementHolds()->where('hold_status', 'active')->first();

        if ($existing !== null) {
            return $existing;
        }

        $hold = SettlementHold::query()->create([
            'payment_order_id' => $order->id,
            'beneficiary_id' => $beneficiary->id,
            'amount_minor' => $amount,
            'currency' => $currency,
            'hold_reason' => $reason,
            'hold_status' => 'active',
        ]);

        $order->update([
            'requires_review' => true,
            'risk_status' => $order->risk_status === 'blocked' ? 'blocked' : 'review',
            'risk_reason' => $reason,
        ]);

        $order->settlement?->update([
            'status' => SettlementStatus::OnHold->value,
            'failure_reason' => $reason,
        ]);

        RiskAlert::query()->create([
            'payment_order_id' => $order->id,
            'beneficiary_id' => $beneficiary->id,
            'type' => 'beneficiary_verification',
            'severity' => 'high',
            'status' => 'open',
            'score' => max(50, (int) $beneficiary->risk_score),
            'reasons' => [$reason],
            'metadata' => ['hold_id' => $hold->id],
        ]);

        PaymentOrderEvent::query()->create([
            'payment_order_id' => $order->id,
            'event_type' => 'settlement.held',
            'description' => $reason,
            'actor_type' => 'system',
            'occurred_at' => now(),
        ]);

        return $hold;
    }

    private function holdOutstandingOrders(Beneficiary $beneficiary, PaymentOrder $current, string $reason): void
    {
        $orders = PaymentOrder::query()
            ->whereKeyNot($current->id)
            ->whereHas('beneficiary', fn ($query) => $query->where('beneficiary_uuid', $beneficiary->beneficiary_uuid))
            ->whereNotNull('paid_at')
            ->whereNotIn('status', [OrderStatus::Settled->value, OrderStatus::Cancelled->value, OrderStatus::Expired->value])
            ->get();

        foreach ($orders as $order) {
            if ($order->settlement?->status === SettlementStatus::Paid) {
                continue;
            }

            $this->hold(
                $order,
                $beneficiary,
                (int) ($order->collection_amount_minor ?? 0),
                $order->collection_currency->value,
                $reason,
            );
        }
    }

    private function releaseKycHolds(Beneficiary $beneficiary, ?AdminUser $admin, string $reason): void
    {
        $kycOrderIds = BeneficiaryVerificationToken::query()
            ->where('beneficiary_id', $beneficiary->id)
            ->whereNotNull('payment_order_id')
            ->pluck('payment_order_id')
            ->unique();

        $holds = SettlementHold::query()
            ->where('beneficiary_id', $beneficiary->id)
            ->where('hold_status', 'active')
            ->where(function ($query) use ($kycOrderIds): void {
                $query->where('hold_reason', 'like', 'Beneficiary identity verification%');

                if ($kycOrderIds->isNotEmpty()) {
                    $query->orWhere(function ($query) use ($kycOrderIds): void {
                        $query->where('hold_reason', 'Compliance review required before settlement.')
                            ->whereIn('payment_order_id', $kycOrderIds);
                    });
                }
            })
            ->get();

        if ($holds->isNotEmpty()) {
            $beneficiary->update(['risk_score' => 0, 'risk_level' => 'low']);
        }

        foreach ($holds as $hold) {
            $order = $hold->order;

            $remaining = $order !== null
                && $order->settlementHolds()
                    ->where('hold_status', 'active')
                    ->whereKeyNot($hold->id)
                    ->exists();

            if ($order !== null && ! $remaining && $order->risk_status !== 'blocked') {
                $order->update([
                    'risk_status' => 'clear',
                    'risk_score' => 0,
                    'risk_reason' => null,
                    'requires_review' => false,
                ]);
            }

            $this->releaseHold($hold, $admin, $reason);
        }
    }

    private function syncContactDetails(Beneficiary $beneficiary, PaymentOrder $order): void
    {
        $email = $beneficiary->email() ?: $order->creatorEmail();
        $phone = $beneficiary->phone() ?: $order->creatorPhone();

        if (filled($email) && blank($beneficiary->email_hash)) {
            $beneficiary->update([
                'email_encrypted' => mb_strtolower(trim((string) $email)),
                'email_hash' => hash('sha256', mb_strtolower(trim((string) $email))),
                'phone_encrypted' => $phone,
                'full_name' => $beneficiary->full_name ?: $beneficiary->account_name,
            ]);
        }
    }

    private function cumulativeReceived(Beneficiary $beneficiary, ?int $excludeOrderId = null): int
    {
        $orderIds = PaymentOrder::query()
            ->where('beneficiary_id', $beneficiary->id)
            ->orWhereHas('beneficiary', fn ($query) => $query->where('beneficiary_uuid', $beneficiary->beneficiary_uuid))
            ->when($excludeOrderId !== null, fn ($query) => $query->whereKeyNot($excludeOrderId))
            ->pluck('id');

        return (int) Collection::query()
            ->whereIn('payment_order_id', $orderIds)
            ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
            ->sum('amount_minor');
    }

    private function riskLevel(int $score): string
    {
        return match (true) {
            $score >= 85 => 'critical',
            $score >= 70 => 'high',
            $score >= 50 => 'elevated',
            $score >= 30 => 'medium',
            default => 'low',
        };
    }
}
