<?php

namespace App\Services\Risk;

use App\Enums\PayoutStatus;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\ComplianceAuditLog;
use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;
use App\Models\Payout;
use App\Models\PayoutDestinationAssessment;
use App\Models\Settlement;
use App\Services\Compliance\BeneficiaryVerificationService;
use Illuminate\Support\Facades\DB;

final class PayoutDestinationIntelligenceService
{
    /**
     * @return array{score: int, hold: bool, reasons: array<int, string>, approved: bool}
     */
    public function assess(PaymentOrder $order, ?Settlement $settlement = null): array
    {
        $beneficiary = $order->beneficiary;

        if ($beneficiary === null) {
            return ['score' => 100, 'hold' => true, 'reasons' => ['No beneficiary profile.'], 'approved' => false];
        }

        $score = 0;
        $reasons = [];
        $account = $beneficiary->bankAccounts()->where('is_primary', true)->first()
            ?? $beneficiary->bankAccounts()->latest('id')->first();

        $newAccountHours = (int) config('payout_intelligence.thresholds.new_account_hours', 24);
        $destinationCreatedAt = $account?->created_at ?? $beneficiary->created_at;

        if ($destinationCreatedAt !== null && $destinationCreatedAt->gt(now()->subHours($newAccountHours))) {
            $score += 40;
            $reasons[] = 'Destination bank account is new.';
        }

        $successfulPayouts = Payout::query()
            ->where('status', PayoutStatus::Successful->value)
            ->whereHas('settlement', fn ($query) => $query->where('beneficiary_id', $beneficiary->id))
            ->exists();

        if (! $successfulPayouts) {
            $score += 25;
            $reasons[] = 'First payout to this beneficiary account.';
        }

        $sharedProfiles = Beneficiary::query()
            ->where('account_number_hash', $beneficiary->account_number_hash)
            ->distinct()
            ->count('beneficiary_uuid');

        if ($sharedProfiles >= (int) config('payout_intelligence.thresholds.shared_account_profiles', 2)) {
            $score += 50;
            $reasons[] = 'Bank account is shared by multiple beneficiary profiles.';
        }

        $payoutVelocity = Payout::query()
            ->where('created_at', '>=', now()->subDay())
            ->whereHas('settlement', fn ($query) => $query->where('beneficiary_id', $beneficiary->id))
            ->count();

        if ($payoutVelocity >= (int) config('payout_intelligence.thresholds.payout_velocity_24h', 3)) {
            $score += 30;
            $reasons[] = 'High payout velocity for this beneficiary in 24 hours.';
        }

        if (in_array($beneficiary->bank_code, (array) config('payout_intelligence.high_risk_banks', []), true)) {
            $score += 30;
            $reasons[] = 'Destination bank is on the high-risk list.';
        }

        $nameA = $this->normalize($beneficiary->account_name);
        $nameB = $this->normalize($beneficiary->full_name ?: $beneficiary->account_name);
        similar_text($nameA, $nameB, $percent);

        if ($percent < (int) config('payout_intelligence.thresholds.name_similarity', 75)) {
            $score += 40;
            $reasons[] = 'Account name does not closely match the verified profile name.';
        }

        $destinationChanged = false;

        if ($order->paid_at !== null && $destinationCreatedAt !== null && $destinationCreatedAt->gt($order->paid_at)) {
            $score += 50;
            $destinationChanged = true;
            $reasons[] = 'Payout destination was created after the collection.';
        }

        $cooloffHours = (int) config('payout_intelligence.thresholds.bank_change_cooloff_hours', 0);

        if ($cooloffHours > 0 && $destinationCreatedAt !== null && $destinationCreatedAt->gt(now()->subHours($cooloffHours))) {
            $destinationChanged = true;
            $reasons[] = 'Payout destination is inside the bank-change cooling-off period.';
        }

        $score = min(100, $score);
        $approved = $account !== null && $this->hasValidApproval($beneficiary, $account->id);
        $hold = ($destinationChanged || $score >= (int) config('payout_intelligence.thresholds.hold_score', 70)) && ! $approved;

        PayoutDestinationAssessment::query()->create([
            'payment_order_id' => $order->id,
            'settlement_id' => $settlement?->id,
            'beneficiary_id' => $beneficiary->id,
            'beneficiary_bank_account_id' => $account?->id,
            'risk_score' => $score,
            'risk_level' => match (true) {
                $score >= 85 => 'critical',
                $score >= 70 => 'high',
                $score >= 50 => 'elevated',
                $score >= 30 => 'medium',
                default => 'low',
            },
            'triggered_rules' => $reasons,
            'assessed_at' => now(),
        ]);

        return ['score' => $score, 'hold' => $hold, 'reasons' => $reasons, 'approved' => $approved];
    }

    public function approve(PayoutDestinationAssessment $assessment, AdminUser $admin, string $note): void
    {
        if ($assessment->review_status === 'approved') {
            return;
        }

        DB::transaction(function () use ($assessment, $admin, $note): void {
            $assessment->update([
                'review_status' => 'approved',
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
                'review_note' => $note,
            ]);

            $order = $assessment->order;

            if ($order === null) {
                return;
            }

            $hold = $order->settlementHolds()
                ->where('hold_status', 'active')
                ->where('hold_reason', 'like', 'Payout destination review%')
                ->latest('id')
                ->first();

            if ($hold !== null) {
                app(BeneficiaryVerificationService::class)->releaseHold($hold, $admin, $note);
            }

            ComplianceAuditLog::query()->create([
                'administrator_id' => $admin->id,
                'beneficiary_id' => $assessment->beneficiary_id,
                'payment_order_id' => $order->id,
                'action' => 'payout_destination.approved',
                'new_state' => ['assessment_id' => $assessment->id, 'review_status' => 'approved'],
                'reason' => $note,
                'ip_address' => request()->ip(),
            ]);

            PaymentOrderEvent::query()->create([
                'payment_order_id' => $order->id,
                'event_type' => 'payout.destination_approved',
                'description' => 'Payout destination approved by compliance.',
                'actor_type' => 'admin',
                'actor_id' => (string) $admin->id,
                'metadata' => ['assessment_id' => $assessment->id, 'note' => $note],
                'occurred_at' => now(),
            ]);
        });
    }

    public function reject(PayoutDestinationAssessment $assessment, AdminUser $admin, string $note): void
    {
        $assessment->update([
            'review_status' => 'rejected',
            'reviewed_by_admin_id' => $admin->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ]);

        $order = $assessment->order;

        if ($order === null) {
            return;
        }

        ComplianceAuditLog::query()->create([
            'administrator_id' => $admin->id,
            'beneficiary_id' => $assessment->beneficiary_id,
            'payment_order_id' => $order->id,
            'action' => 'payout_destination.rejected',
            'new_state' => ['assessment_id' => $assessment->id, 'review_status' => 'rejected'],
            'reason' => $note,
            'ip_address' => request()->ip(),
        ]);

        PaymentOrderEvent::query()->create([
            'payment_order_id' => $order->id,
            'event_type' => 'payout.destination_rejected',
            'description' => 'Payout destination rejected by compliance.',
            'actor_type' => 'admin',
            'actor_id' => (string) $admin->id,
            'metadata' => ['assessment_id' => $assessment->id, 'note' => $note],
            'occurred_at' => now(),
        ]);
    }

    private function hasValidApproval(Beneficiary $beneficiary, int $bankAccountId): bool
    {
        $validDays = (int) config('payout_intelligence.thresholds.approval_valid_days', 30);

        return PayoutDestinationAssessment::query()
            ->where('beneficiary_id', $beneficiary->id)
            ->where('beneficiary_bank_account_id', $bankAccountId)
            ->where('review_status', 'approved')
            ->where('reviewed_at', '>=', now()->subDays(max(1, $validDays)))
            ->exists();
    }

    private function normalize(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($value)) ?: '';
    }
}
