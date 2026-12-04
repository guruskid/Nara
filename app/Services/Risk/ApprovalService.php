<?php

namespace App\Services\Risk;

use App\Enums\Currency;
use App\Models\AdminUser;
use App\Models\DualApproval;
use App\Models\PaymentOrder;
use App\Models\PaymentRecovery;
use App\Models\Payout;
use App\Models\PayoutDestinationAssessment;
use App\Models\SettlementHold;
use App\Services\Compliance\BeneficiaryVerificationService;
use App\Services\Settlements\LedgerService;
use App\Services\Settlements\PayoutService;
use App\Services\Settlements\ReconciliationService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

final class ApprovalService
{
    public function __construct(
        private readonly ReconciliationService $refunds,
        private readonly PayoutService $payouts,
        private readonly BeneficiaryVerificationService $verification,
        private readonly PayoutDestinationIntelligenceService $destinations,
        private readonly LedgerService $ledger,
    ) {}

    public function requiresApproval(int $amountMinor): bool
    {
        return $amountMinor >= (int) config('fraud.thresholds.dual_approval_threshold_minor', 500000000);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function request(string $action, Model $subject, array $payload, AdminUser $requester): DualApproval
    {
        return DualApproval::query()->create([
            'action' => $action,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'payload' => $payload,
            'status' => 'pending',
            'requested_by_admin_id' => $requester->id,
            'expires_at' => now()->addHours(24),
        ]);
    }

    public function approve(DualApproval $approval, AdminUser $approver): void
    {
        if ($approval->status !== 'pending' || ($approval->expires_at !== null && $approval->expires_at->isPast())) {
            throw ValidationException::withMessages(['approval' => 'This approval is no longer pending.']);
        }

        if ($approval->requested_by_admin_id === $approver->id) {
            throw ValidationException::withMessages(['approval' => 'A different administrator must approve this action.']);
        }

        match ($approval->action) {
            'refund' => $this->approveRefund($approval, $approver),
            'payout_retry' => $this->approvePayoutRetry($approval, $approver),
            'release_hold' => $this->approveHoldRelease($approval, $approver),
            'approve_payout_destination' => $this->approvePayoutDestination($approval, $approver),
            'recovery_resolution' => $this->approveRecoveryResolution($approval, $approver),
            default => throw ValidationException::withMessages(['approval' => 'Unsupported approval action.']),
        };

        $approval->update([
            'status' => 'approved',
            'approved_by_admin_id' => $approver->id,
            'approved_at' => now(),
        ]);
    }

    public function reject(DualApproval $approval, AdminUser $approver, string $notes): void
    {
        if ($approval->requested_by_admin_id === $approver->id) {
            throw ValidationException::withMessages(['approval' => 'A different administrator must reject this action.']);
        }

        $approval->update([
            'status' => 'rejected',
            'approved_by_admin_id' => $approver->id,
            'approved_at' => now(),
            'notes' => $notes,
        ]);
    }

    private function approveRefund(DualApproval $approval, AdminUser $approver): void
    {
        $order = PaymentOrder::query()->findOrFail($approval->payload['order_id'] ?? 0);
        $amount = Money::fromMinor((int) ($approval->payload['amount_minor'] ?? 0), Currency::from((string) ($approval->payload['currency'] ?? $order->collection_currency->value)));

        $this->refunds->refund($order, $approver, $amount, (string) ($approval->payload['reason'] ?? 'Approved refund'));
        $approval->update(['notes' => 'Refund executed after dual approval.']);
    }

    private function approvePayoutRetry(DualApproval $approval, AdminUser $approver): void
    {
        $payout = Payout::query()->findOrFail($approval->payload['payout_id'] ?? 0);
        $this->payouts->retryManually($payout, $approver->id);
        $approval->update(['notes' => 'Payout retry executed after dual approval.']);
    }

    private function approveHoldRelease(DualApproval $approval, AdminUser $approver): void
    {
        $hold = SettlementHold::query()->findOrFail($approval->payload['hold_id'] ?? 0);
        $this->verification->releaseHold($hold, $approver, (string) ($approval->payload['reason'] ?? 'Approved by dual control'));
        $approval->update(['notes' => 'Settlement hold released after dual approval.']);
    }

    private function approvePayoutDestination(DualApproval $approval, AdminUser $approver): void
    {
        $assessment = PayoutDestinationAssessment::query()->findOrFail($approval->payload['assessment_id'] ?? 0);
        $this->destinations->approve($assessment, $approver, (string) ($approval->payload['reason'] ?? 'Approved by dual control'));
        $approval->update(['notes' => 'Payout destination approved after dual approval.']);
    }

    private function approveRecoveryResolution(DualApproval $approval, AdminUser $approver): void
    {
        $recovery = PaymentRecovery::query()->findOrFail($approval->payload['recovery_id'] ?? 0);
        $status = (string) ($approval->payload['status'] ?? 'resolved');

        $recovery->update([
            'status' => $status,
            'resolved_by_admin_id' => $approver->id,
            'resolved_at' => now(),
            'notes' => (string) ($approval->payload['notes'] ?? $recovery->notes),
        ]);

        $this->ledger->recoveryResolved($recovery->refresh(), (string) $approval->payload['credit_account'], [
            'dual_approval_id' => $approval->id,
            'approved_by_admin_id' => $approver->id,
        ]);

        $approval->update(['notes' => 'Recovery resolved after dual control.']);
    }
}
