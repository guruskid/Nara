<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\CollectionAttempt;
use App\Models\PaymentOrder;
use App\Models\PaymentRecovery;
use App\Services\Admin\AuditService;
use App\Services\Risk\ApprovalService;
use App\Services\Settlements\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RecoveryController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly LedgerService $ledger,
        private readonly ApprovalService $approvals,
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        return view('admin.recoveries.index', [
            'recoveries' => PaymentRecovery::query()
                ->with(['order', 'assignedTo', 'resolvedBy'])
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                    $query->where('provider_transaction_id', 'like', '%'.$search.'%')
                        ->orWhere('order_reference', 'like', '%'.$search.'%')
                        ->orWhere('provider_reference', 'like', '%'.$search.'%');
                }))
                ->latest('id')
                ->paginate(40)
                ->withQueryString(),
            'status' => $status,
            'search' => $search,
            'stats' => [
                'unmatched' => PaymentRecovery::query()->where('status', 'unmatched')->count(),
                'investigating' => PaymentRecovery::query()->where('status', 'investigating')->count(),
                'resolved' => PaymentRecovery::query()->whereIn('status', ['resolved', 'refunded', 'ignored'])->count(),
            ],
            'admins' => AdminUser::query()
                ->whereIn('role', ['super_admin', 'admin', 'finance', 'compliance'])
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role']),
        ]);
    }

    public function update(Request $request, PaymentRecovery $recovery): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['unmatched', 'investigating', 'resolved', 'refunded', 'ignored'])],
            'payment_order_id' => ['nullable', 'integer', 'exists:payment_orders,id'],
            'assigned_to_admin_id' => ['nullable', 'integer', 'exists:admin_users,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $resolved = in_array($validated['status'], ['resolved', 'refunded', 'ignored'], true);
        $creditAccount = $validated['status'] === 'refunded'
            ? 'provider_clearing:'.$recovery->provider
            : ($recovery->payment_order_id !== null ? 'client_funds_payable' : 'unclaimed_funds_payable');

        if ($resolved && in_array($validated['status'], ['resolved', 'refunded'], true) && $this->approvals->requiresApproval((int) $recovery->amount_minor)) {
            $approval = $this->approvals->request('recovery_resolution', $recovery, [
                'recovery_id' => $recovery->id,
                'status' => $validated['status'],
                'notes' => $validated['notes'] ?? $recovery->notes,
                'credit_account' => $creditAccount,
            ], $admin);

            $this->audit->log('recovery.approval_requested', 'Recovery #'.$recovery->id.' requires dual approval.', $recovery, [
                'approval_id' => $approval->id,
            ]);

            return back()->with('success', 'Recovery resolution requires approval from a different administrator.');
        }

        $recovery->update([
            'status' => $validated['status'],
            'payment_order_id' => $validated['payment_order_id'] ?? $recovery->payment_order_id,
            'assigned_to_admin_id' => array_key_exists('assigned_to_admin_id', $validated)
                ? $validated['assigned_to_admin_id']
                : $recovery->assigned_to_admin_id,
            'notes' => $validated['notes'] ?? $recovery->notes,
            'resolved_by_admin_id' => $resolved ? $admin->id : null,
            'resolved_at' => $resolved ? now() : null,
        ]);

        $this->audit->log('recovery.updated', 'Updated recovery #'.$recovery->id.' to '.$recovery->status.'.', $recovery, [
            'payment_order_id' => $recovery->payment_order_id,
            'notes' => $recovery->notes,
        ]);

        if ($resolved) {
            CollectionAttempt::query()
                ->where('payment_order_id', $recovery->payment_order_id)
                ->where('provider', $recovery->provider)
                ->where('provider_reference', $recovery->provider_transaction_id)
                ->update(['status' => 'resolved']);

            if ($recovery->payment_order_id !== null) {
                $order = PaymentOrder::query()->find($recovery->payment_order_id);

                if ($order !== null && ! PaymentRecovery::query()
                    ->where('payment_order_id', $order->id)
                    ->whereIn('status', ['unmatched', 'investigating'])
                    ->where('id', '!=', $recovery->id)
                    ->exists()) {
                    $updates = ['requires_review' => false];
                    $previousStatus = $order->metadata['previous_status'] ?? null;

                    if ($order->status === OrderStatus::RequiresReview && is_string($previousStatus)) {
                        $restored = OrderStatus::tryFrom($previousStatus);

                        if ($restored instanceof OrderStatus) {
                            $updates['status'] = $restored->value;
                        }
                    }

                    $order->update($updates);
                }
            }
        }

        if (in_array($recovery->status, ['resolved', 'refunded'], true)) {
            $this->ledger->recoveryResolved($recovery->refresh(), $creditAccount, [
                'resolved_by_admin_id' => $admin->id,
                'notes' => $recovery->notes,
            ]);
        }

        return back()->with('success', 'Recovery record updated.');
    }

    public function export(Request $request): StreamedResponse
    {
        $status = (string) $request->query('status', '');
        $recoveries = PaymentRecovery::query()
            ->with('order')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->get();

        $this->audit->log('recovery.exported', 'Exported '.$recoveries->count().' recovery records.', null, [
            'status' => $status ?: 'all',
        ]);

        return response()->streamDownload(function () use ($recoveries): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Recovery ID', 'Provider', 'Provider transaction', 'Order reference', 'Amount minor', 'Currency', 'Status', 'SLA due', 'Created', 'Reason', 'Notes']);

            foreach ($recoveries as $recovery) {
                fputcsv($handle, [
                    $recovery->id,
                    $recovery->provider,
                    $recovery->provider_transaction_id,
                    $recovery->order_reference,
                    $recovery->amount_minor,
                    $recovery->currency?->value,
                    $recovery->status,
                    $recovery->sla_due_at?->toIso8601String(),
                    $recovery->created_at?->toIso8601String(),
                    $recovery->reason,
                    $recovery->notes,
                ]);
            }

            fclose($handle);
        }, 'nara-recoveries-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
