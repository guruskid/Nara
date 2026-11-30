<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\ComplianceAuditLog;
use App\Models\ComplianceCase;
use App\Models\LegalHold;
use App\Models\PaymentOrder;
use App\Models\SarFiling;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\AuditService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FilingController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly AdminAlertService $alerts,
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');

        return view('admin.filings.index', [
            'filings' => SarFiling::query()
                ->with(['case', 'order'])
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($type !== '', fn ($query) => $query->where('filing_type', $type))
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'status' => $status,
            'type' => $type,
            'statuses' => SarFiling::STATUSES,
            'cases' => ComplianceCase::query()->latest()->limit(100)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'compliance_case_id' => ['nullable', 'integer', 'exists:compliance_cases,id'],
            'filing_type' => ['required', Rule::in(['sar', 'str'])],
            'narrative' => ['required', 'string', 'max:20000'],
            'amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'due_at' => ['nullable', 'date'],
        ]);

        $case = isset($validated['compliance_case_id'])
            ? ComplianceCase::query()->find($validated['compliance_case_id'])
            : null;

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $order = $case?->order ?? ($case?->payment_order_id ? PaymentOrder::query()->find($case->payment_order_id) : null);
        $beneficiary = $case?->beneficiary_id
            ? Beneficiary::query()->find($case->beneficiary_id)
            : $order?->beneficiary;

        $amountMinor = null;
        $currency = null;

        if ($validated['amount'] ?? null) {
            $currency = $order?->collection_currency;
            $amountMinor = $currency !== null
                ? (int) Money::fromDecimal($validated['amount'], $currency)->minor
                : null;
        } elseif ($order?->collection_amount_minor !== null) {
            $amountMinor = (int) $order->collection_amount_minor;
            $currency = $order->collection_currency;
        }

        $filing = SarFiling::query()->create([
            'compliance_case_id' => $case?->id,
            'payment_order_id' => $order?->id,
            'beneficiary_id' => $beneficiary?->id,
            'filing_type' => $validated['filing_type'],
            'status' => 'draft',
            'narrative' => $validated['narrative'],
            'subject_snapshot' => [
                'case_number' => $case?->case_number,
                'order_reference' => $order?->public_reference,
                'beneficiary_name' => $beneficiary?->full_name,
                'summary' => $case?->summary,
            ],
            'amount_minor' => $amountMinor,
            'currency' => $currency?->value,
            'due_at' => $validated['due_at'] ?? null,
        ]);

        if ($order !== null || $beneficiary !== null) {
            LegalHold::query()->create([
                'subject_type' => $order !== null ? PaymentOrder::class : Beneficiary::class,
                'subject_id' => $order?->id ?? $beneficiary?->id,
                'reason' => 'SAR/STR filing preservation hold.',
                'status' => 'active',
                'placed_by_admin_id' => $admin->id,
            ]);
        }

        $this->audit->log('filing.created', 'Created '.$validated['filing_type'].' filing #'.$filing->id.'.', $filing);

        return redirect()->route('admin.filings.show', $filing)->with('success', 'Draft filing created and preservation hold placed.');
    }

    public function show(SarFiling $filing): View
    {
        $filing->load(['case', 'order.beneficiary', 'beneficiary']);

        return view('admin.filings.show', ['filing' => $filing]);
    }

    public function update(Request $request, SarFiling $filing): RedirectResponse
    {
        if ($filing->status !== 'draft') {
            return back()->with('warning', 'Only draft filings can be edited.');
        }

        $validated = $request->validate([
            'narrative' => ['required', 'string', 'max:20000'],
            'status' => ['required', Rule::in(['draft', 'ready'])],
        ]);

        $filing->update($validated);
        $this->audit->log('filing.updated', 'Updated filing #'.$filing->id.'.', $filing);

        return back()->with('success', 'Filing updated.');
    }

    public function submit(Request $request, SarFiling $filing): RedirectResponse
    {
        if (! in_array($filing->status, ['draft', 'ready'], true)) {
            return back()->with('warning', 'This filing has already been submitted.');
        }

        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
        ]);

        $filing->update([
            'status' => 'submitted',
            'reference' => $validated['reference'],
            'submitted_at' => now(),
            'submitted_by_admin_id' => $request->user('admin')?->id,
        ]);

        ComplianceAuditLog::query()->create([
            'administrator_id' => $request->user('admin')?->id,
            'beneficiary_id' => $filing->beneficiary_id,
            'payment_order_id' => $filing->payment_order_id,
            'action' => 'filing.submitted',
            'new_state' => ['status' => 'submitted', 'reference' => $validated['reference']],
            'ip_address' => $request->ip(),
        ]);

        $this->audit->log('filing.submitted', 'Submitted '.$filing->filing_type.' filing #'.$filing->id.' with reference '.$validated['reference'].'.', $filing);
        $this->alerts->send('Compliance filing submitted', [
            'Type: '.strtoupper($filing->filing_type),
            'Reference: '.$validated['reference'],
            'Order: '.($filing->order?->public_reference ?? '—'),
        ], ['super_admin']);

        return back()->with('success', 'Filing marked as submitted.');
    }

    public function review(Request $request, SarFiling $filing): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['accepted', 'rejected'])],
            'rejection_reason' => ['nullable', 'required_if:status,rejected', 'string', 'max:2000'],
        ]);

        $filing->update([
            'status' => $validated['status'],
            'reviewed_by_admin_id' => $request->user('admin')?->id,
            'rejection_reason' => $validated['rejection_reason'] ?? null,
        ]);

        $this->audit->log('filing.reviewed', 'Filing #'.$filing->id.' marked '.$validated['status'].'.', $filing);

        return back()->with('success', 'Filing status updated.');
    }
}
