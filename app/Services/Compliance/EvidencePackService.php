<?php

namespace App\Services\Compliance;

use App\Models\Beneficiary;
use App\Models\ComplianceCase;
use App\Models\EvidenceExport;
use App\Models\LegalRequest;
use App\Models\PaymentOrder;
use Illuminate\Support\Facades\DB;

final class EvidencePackService
{
    /**
     * @return array<string, mixed>
     */
    public function build(LegalRequest $request): array
    {
        $request->load(['order.beneficiary', 'order.collections', 'order.settlement.payouts', 'beneficiary']);

        $order = $request->order;

        $pack = [
            'generated_at' => now()->toIso8601String(),
            'legal_request' => [
                'reference' => $request->reference,
                'agency' => $request->agency,
                'agency_case_number' => $request->agency_case_number,
                'request_type' => $request->request_type,
                'legal_basis' => $request->legal_basis,
                'status' => $request->status,
                'received_at' => $request->received_at?->toIso8601String(),
                'due_at' => $request->due_at?->toIso8601String(),
            ],
            'payment_order' => $order !== null ? $this->orderData($order) : null,
            'beneficiary' => $this->beneficiaryData($request->beneficiary ?? $order?->beneficiary),
            'cases' => $this->casesFor($request, $order),
            'audit_logs' => $this->auditLogsFor($request, $order),
        ];

        $pack['integrity'] = [
            'sha256' => hash('sha256', (string) json_encode($pack, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'generated_by' => 'NARA',
        ];

        return $pack;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function casesFor(LegalRequest $request, ?PaymentOrder $order): array
    {
        $query = ComplianceCase::query();

        if ($order !== null || $request->beneficiary_id !== null) {
            $query->where(function ($query) use ($order, $request): void {
                if ($order !== null) {
                    $query->where('payment_order_id', $order->id);
                }

                if ($request->beneficiary_id !== null) {
                    $order !== null
                        ? $query->orWhere('beneficiary_id', $request->beneficiary_id)
                        : $query->where('beneficiary_id', $request->beneficiary_id);
                }
            });
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query->latest()->get()
            ->map(fn (ComplianceCase $case): array => $case->only(['case_number', 'type', 'status', 'severity', 'summary', 'narrative', 'filing_reference', 'filed_at', 'created_at']))
            ->all();
    }

    /**
     * @return array<int, object>
     */
    private function auditLogsFor(LegalRequest $request, ?PaymentOrder $order): array
    {
        $query = DB::table('compliance_audit_logs');

        if ($order !== null || $request->beneficiary_id !== null) {
            $query->where(function ($query) use ($order, $request): void {
                if ($order !== null) {
                    $query->where('payment_order_id', $order->id);
                }

                if ($request->beneficiary_id !== null) {
                    $order !== null
                        ? $query->orWhere('beneficiary_id', $request->beneficiary_id)
                        : $query->where('beneficiary_id', $request->beneficiary_id);
                }
            });
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query->latest('id')->limit(500)->get()->all();
    }

    public function recordExport(LegalRequest $request, string $json, ?int $adminId): EvidenceExport
    {
        return EvidenceExport::query()->create([
            'legal_request_id' => $request->id,
            'exported_by_admin_id' => $adminId,
            'format' => 'json',
            'file_hash' => hash('sha256', $json),
            'size' => strlen($json),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderData(PaymentOrder $order): array
    {
        return [
            'reference' => $order->public_reference,
            'status' => $order->status->value,
            'risk_status' => $order->risk_status,
            'risk_score' => $order->risk_score,
            'risk_reason' => $order->risk_reason,
            'collection_currency' => $order->collection_currency->value,
            'collection_amount' => $order->collection_amount,
            'settlement_currency' => $order->settlement_currency->value,
            'settlement_amount' => $order->settlement_amount,
            'commission_amount' => $order->commission_amount_minor,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'settled_at' => $order->settled_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'beneficiary_id' => $order->beneficiary_id,
            'collections' => $order->collections->map(fn ($collection): array => $collection->only([
                'provider', 'provider_transaction_id', 'provider_reference', 'amount_minor',
                'currency', 'transaction_reference', 'status', 'paid_at', 'created_at',
            ]))->all(),
            'settlement' => $order->settlement?->only([
                'status', 'gross_minor', 'gross_currency', 'commission_minor',
                'provider_fee_minor', 'net_minor', 'settlement_currency', 'exchange_rate',
                'payout_reference', 'initiated_at', 'completed_at', 'failure_reason',
            ]),
            'payouts' => $order->settlement?->payouts?->map(fn ($payout): array => $payout->only([
                'provider', 'provider_reference', 'client_reference', 'amount_minor',
                'currency', 'status', 'attempts', 'failure_reason', 'requested_at', 'completed_at',
            ]))->all() ?? [],
            'events' => $order->events()->limit(500)->get()->map(fn ($event): array => $event->only([
                'event_type', 'description', 'actor_type', 'actor_id', 'metadata', 'occurred_at',
            ]))->all(),
            'risk_alerts' => $order->riskAlerts()->latest()->limit(200)->get()->map(fn ($alert): array => $alert->only([
                'type', 'severity', 'status', 'score', 'reasons', 'metadata', 'resolution', 'created_at',
            ]))->all(),
            'risk_assessments' => $order->riskAssessments()->latest()->limit(100)->get()->map(fn ($assessment): array => $assessment->only([
                'risk_score', 'risk_level', 'triggered_rules', 'assessment_result', 'assessed_at',
            ]))->all(),
            'refunds' => $order->refunds()->latest()->get()->map(fn ($refund): array => $refund->only([
                'provider', 'provider_reference', 'amount_minor', 'currency', 'status', 'reason',
                'requested_by_admin_id', 'requested_by_user_id', 'completed_at', 'created_at',
            ]))->all(),
            'reports' => $order->reports()->latest()->get()->map(fn ($report): array => $report->only([
                'reason', 'message', 'reporter_email', 'status', 'admin_reply', 'resolved_at', 'created_at',
            ]))->all(),
            'disputes' => $order->disputes()->latest()->get()->map(fn ($dispute): array => $dispute->only([
                'provider', 'provider_reference', 'amount_minor', 'currency', 'reason', 'description',
                'status', 'due_at', 'resolved_at', 'resolution_notes', 'created_at',
            ]))->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function beneficiaryData(?Beneficiary $beneficiary): ?array
    {
        if ($beneficiary === null) {
            return null;
        }

        $beneficiary->load(['bankAccounts', 'kycRecords']);

        return [
            'uuid' => $beneficiary->beneficiary_uuid,
            'full_name' => $beneficiary->full_name,
            'email' => $beneficiary->email(),
            'phone' => $beneficiary->phone(),
            'kyc_status' => $beneficiary->kyc_status,
            'risk_level' => $beneficiary->risk_level,
            'risk_score' => $beneficiary->risk_score,
            'sanctions_status' => $beneficiary->sanctions_status,
            'status' => $beneficiary->status,
            'verified_at' => $beneficiary->verified_at?->toIso8601String(),
            'bank_accounts' => $beneficiary->bankAccounts->map(fn ($account): array => [
                'bank_name' => $account->bank_name,
                'bank_code' => $account->bank_code,
                'account_number_last4' => $account->account_number_last4,
                'account_name' => $account->account_name,
                'verification_status' => $account->verification_status,
                'provider_reference' => $account->provider_reference,
                'is_primary' => $account->is_primary,
                'verified_at' => $account->verified_at?->toIso8601String(),
            ])->all(),
            'kyc_records' => $beneficiary->kycRecords->map(fn ($record): array => [
                'provider' => $record->provider,
                'provider_reference' => $record->provider_reference,
                'verification_type' => $record->verification_type,
                'verification_status' => $record->verification_status,
                'full_name' => $record->full_name,
                'id_type' => $record->id_type,
                'submitted_at' => $record->submitted_at?->toIso8601String(),
                'completed_at' => $record->completed_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
