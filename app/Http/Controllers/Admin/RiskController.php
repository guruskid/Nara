<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\BlockedIdentity;
use App\Models\ComplianceCase;
use App\Models\ComplianceScreening;
use App\Models\DualApproval;
use App\Models\PaymentOrder;
use App\Models\RiskAlert;
use App\Models\SettlementHold;
use App\Services\Admin\AuditService;
use App\Services\Risk\ApprovalService;
use App\Services\Risk\FraudRiskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RiskController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(): View
    {
        return view('admin.risk.index', [
            'openAlerts' => RiskAlert::query()->where('status', 'open')->count(),
            'blockedOrders' => PaymentOrder::query()->where('risk_status', 'blocked')->count(),
            'holdOrders' => PaymentOrder::query()->where('risk_status', 'hold')->count(),
            'openCases' => ComplianceCase::query()->whereIn('status', ['open', 'investigating'])->count(),
            'pendingApprovals' => DualApproval::query()->where('status', 'pending')->count(),
            'unscreened' => ComplianceScreening::query()->whereIn('status', ['unscreened', 'error'])->count(),
            'verifiedBeneficiaries' => Beneficiary::query()->where('kyc_status', 'verified')->count(),
            'pendingKyc' => Beneficiary::query()->where('kyc_status', 'pending')->count(),
            'rejectedKyc' => Beneficiary::query()->where('kyc_status', 'rejected')->count(),
            'activeHolds' => SettlementHold::query()->where('hold_status', 'active')->count(),
            'fundsHeld' => (int) SettlementHold::query()->where('hold_status', 'active')->sum('amount_minor'),
            'highRiskBeneficiaries' => Beneficiary::query()->whereIn('risk_level', ['high', 'critical'])->count(),
            'recentAlerts' => RiskAlert::query()->with('order')->latest()->limit(10)->get(),
        ]);
    }

    public function alerts(Request $request): View
    {
        $status = (string) $request->query('status', 'open');
        $type = (string) $request->query('type', '');
        $openAlerts = RiskAlert::query()->where('status', 'open');

        return view('admin.risk.alerts', [
            'alerts' => RiskAlert::query()
                ->with('order')
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($type !== '', fn ($query) => $query->where('type', $type))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'status' => $status,
            'type' => $type,
            'types' => RiskAlert::query()->distinct()->orderBy('type')->pluck('type')->filter()->values(),
            'summary' => [
                'open' => (clone $openAlerts)->count(),
                'critical' => (clone $openAlerts)->where('severity', 'critical')->count(),
                'high' => (clone $openAlerts)->where('severity', 'high')->count(),
                'medium' => (clone $openAlerts)->where('severity', 'medium')->count(),
                'resolved' => RiskAlert::query()->where('status', 'resolved')->count(),
            ],
        ]);
    }

    public function resolveAlert(Request $request, RiskAlert $alert, FraudRiskService $risk): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:clear,hold,block'],
            'note' => ['required', 'string', 'max:1000'],
            'hold_hours' => ['nullable', 'integer', 'min:1', 'max:168'],
        ]);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        if ($alert->order !== null) {
            match ($validated['action']) {
                'clear' => $risk->clear($alert->order, $validated['note']),
                'hold' => $risk->hold($alert->order, $validated['note'], (int) ($validated['hold_hours'] ?? 24)),
                'block' => $risk->block($alert->order, $validated['note']),
            };
        }

        $alert->update([
            'status' => 'resolved',
            'resolution' => $validated['action'].': '.$validated['note'],
            'assigned_to_admin_id' => $admin->id,
            'resolved_at' => now(),
        ]);

        if ($validated['action'] === 'block' && $alert->order !== null) {
            $this->createCase($alert->order, 'fraud', 'high', 'Blocked order '.$alert->order->public_reference, $validated['note'], $admin);
        }

        $this->audit->log('risk.alert_resolved', 'Risk alert '.$alert->id.' marked '.$validated['action'].'.', $alert);

        return back()->with('success', 'Alert resolved.');
    }

    public function blocklist(): View
    {
        return view('admin.risk.blocklist', [
            'identities' => BlockedIdentity::query()->latest()->paginate(40),
        ]);
    }

    public function storeBlocklist(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['email', 'email_domain', 'phone', 'ip', 'device', 'bank_account'])],
            'value' => ['required', 'string', 'max:190'],
            'label' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:1000'],
            'expires_at' => ['nullable', 'date'],
        ]);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $value = trim($validated['value']);

        $valueHash = match ($validated['type']) {
            'device' => $value,
            'phone' => hash('sha256', preg_replace('/\D+/', '', $value)),
            default => hash('sha256', mb_strtolower($value)),
        };

        BlockedIdentity::query()->updateOrCreate(
            [
                'type' => $validated['type'],
                'value_hash' => $valueHash,
            ],
            [
                'label' => $validated['label'] ?? null,
                'reason' => $validated['reason'],
                'active' => true,
                'created_by_admin_id' => $admin->id,
                'expires_at' => $validated['expires_at'] ?? null,
            ],
        );

        $this->audit->log('risk.blocklist_added', 'Added '.$validated['type'].' to the blocklist.', null, [
            'label' => $validated['label'] ?? null,
        ]);

        return back()->with('success', 'Identity blocked.');
    }

    public function destroyBlocklist(BlockedIdentity $identity): RedirectResponse
    {
        $identity->update(['active' => false]);
        $this->audit->log('risk.blocklist_removed', 'Deactivated blocklist entry #'.$identity->id.'.', $identity);

        return back()->with('success', 'Blocklist entry deactivated.');
    }

    public function cases(Request $request): View
    {
        $status = (string) $request->query('status', '');

        return view('admin.risk.cases', [
            'cases' => ComplianceCase::query()
                ->with(['order', 'assignedTo', 'owner'])
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'status' => $status,
        ]);
    }

    public function storeCase(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['fraud', 'sar', 'str', 'sanctions', 'dispute'])],
            'severity' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
            'summary' => ['required', 'string', 'max:255'],
            'narrative' => ['nullable', 'string', 'max:10000'],
            'payment_order_id' => ['nullable', 'integer', 'exists:payment_orders,id'],
        ]);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $case = ComplianceCase::query()->create([
            'case_number' => $this->caseNumber(),
            'type' => $validated['type'],
            'status' => 'open',
            'severity' => $validated['severity'],
            'sla_due_at' => now()->addHours($this->caseSlaHours($validated['severity'])),
            'payment_order_id' => $validated['payment_order_id'] ?? null,
            'summary' => $validated['summary'],
            'narrative' => $validated['narrative'] ?? null,
            'assigned_to_admin_id' => $admin->id,
            'owner_admin_id' => $admin->id,
        ]);

        $this->audit->log('risk.case_created', 'Created compliance case '.$case->case_number.'.', $case);

        return back()->with('success', 'Compliance case created.');
    }

    public function updateCase(Request $request, ComplianceCase $case): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['open', 'investigating', 'closed', 'filed'])],
            'severity' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
            'narrative' => ['nullable', 'string', 'max:10000'],
            'referral_status' => ['nullable', Rule::in(['none', 'referred', 'accepted', 'declined', 'closed'])],
            'recovery_amount' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'victim_contacted' => ['nullable', 'boolean'],
            'post_incident_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $case->update([
            'status' => $validated['status'],
            'severity' => $validated['severity'],
            'narrative' => $validated['narrative'] ?? $case->narrative,
            'referral_status' => $validated['referral_status'] ?? $case->referral_status,
            'recovery_amount_minor' => isset($validated['recovery_amount'])
                ? (int) round(((float) $validated['recovery_amount']) * 100)
                : $case->recovery_amount_minor,
            'victim_contacted_at' => ($validated['victim_contacted'] ?? false) ? ($case->victim_contacted_at ?? now()) : $case->victim_contacted_at,
            'post_incident_notes' => $validated['post_incident_notes'] ?? $case->post_incident_notes,
        ]);

        $this->audit->log('risk.case_updated', 'Updated compliance case '.$case->case_number.'.', $case);

        return back()->with('success', 'Case updated.');
    }

    public function fileCase(Request $request, ComplianceCase $case): RedirectResponse
    {
        $validated = $request->validate([
            'filing_reference' => ['required', 'string', 'max:100'],
        ]);

        $case->update([
            'status' => 'filed',
            'filed_at' => now(),
            'filing_reference' => $validated['filing_reference'],
        ]);

        $this->audit->log('risk.case_filed', 'Marked case '.$case->case_number.' as filed.', $case, [
            'filing_reference' => $validated['filing_reference'],
        ]);

        return back()->with('success', 'Case marked as filed.');
    }

    public function screenings(Request $request): View
    {
        $status = (string) $request->query('status', '');

        return view('admin.risk.screenings', [
            'screenings' => ComplianceScreening::query()
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->latest()
                ->paginate(40)
                ->withQueryString(),
            'status' => $status,
        ]);
    }

    public function updateScreening(Request $request, ComplianceScreening $screening): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['clear', 'potential_match', 'blocked'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $results = (array) $screening->results;
        $results['manual_review'] = $validated['notes'] ?? 'Manually reviewed.';

        $screening->update([
            'status' => $validated['status'],
            'results' => $results,
            'screened_at' => now(),
        ]);

        if ($validated['status'] === 'blocked' && $screening->subject_type === 'payment_order') {
            $order = PaymentOrder::query()->find($screening->subject_id);

            if ($order !== null) {
                app(FraudRiskService::class)->block($order, 'Sanctions or PEP match confirmed manually.');
            }
        }

        $this->audit->log('risk.screening_updated', 'Screening #'.$screening->id.' marked '.$validated['status'].'.', $screening);

        return back()->with('success', 'Screening updated.');
    }

    public function approvals(): View
    {
        return view('admin.risk.approvals', [
            'approvals' => DualApproval::query()->with(['requester', 'approver'])->latest()->paginate(40),
        ]);
    }

    public function approveApproval(DualApproval $approval, ApprovalService $service): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $service->approve($approval, $admin);

        $this->audit->log('risk.approval_granted', 'Approved '.$approval->action.' #'.$approval->id.'.', $approval);

        return back()->with('success', 'Action approved and executed.');
    }

    public function rejectApproval(Request $request, DualApproval $approval, ApprovalService $service): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $service->reject($approval, $admin, $validated['notes']);

        $this->audit->log('risk.approval_rejected', 'Rejected '.$approval->action.' #'.$approval->id.'.', $approval);

        return back()->with('success', 'Action rejected.');
    }

    private function createCase(PaymentOrder $order, string $type, string $severity, string $summary, string $narrative, AdminUser $admin): void
    {
        ComplianceCase::query()->create([
            'case_number' => $this->caseNumber(),
            'type' => $type,
            'status' => 'open',
            'severity' => $severity,
            'payment_order_id' => $order->id,
            'summary' => $summary,
            'narrative' => $narrative,
            'assigned_to_admin_id' => $admin->id,
        ]);
    }

    private function caseNumber(): string
    {
        return 'CASE-'.now()->format('Y').'-'.strtoupper(Str::random(6));
    }

    private function caseSlaHours(string $severity): int
    {
        return match ($severity) {
            'critical' => 24,
            'high' => 72,
            'medium' => 168,
            default => 336,
        };
    }
}
