<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\PaymentRecovery;
use App\Services\Admin\AuditService;
use App\Services\Settlements\LedgerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RecoveryController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly LedgerService $ledger,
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

        $recovery->update([
            'status' => $validated['status'],
            'payment_order_id' => $validated['payment_order_id'] ?? $recovery->payment_order_id,
            'assigned_to_admin_id' => $validated['assigned_to_admin_id'] ?? $recovery->assigned_to_admin_id,
            'notes' => $validated['notes'] ?? $recovery->notes,
            'resolved_by_admin_id' => $resolved ? $admin->id : null,
            'resolved_at' => $resolved ? now() : null,
        ]);

        $this->audit->log('recovery.updated', 'Updated recovery #'.$recovery->id.' to '.$recovery->status.'.', $recovery, [
            'payment_order_id' => $recovery->payment_order_id,
            'notes' => $recovery->notes,
        ]);

        if (in_array($recovery->status, ['resolved', 'refunded'], true)) {
            $creditAccount = $recovery->status === 'refunded'
                ? 'provider_clearing:'.$recovery->provider
                : ($recovery->payment_order_id !== null ? 'client_funds_payable' : 'unclaimed_funds_payable');

            $this->ledger->recoveryResolved($recovery->refresh(), $creditAccount, [
                'resolved_by_admin_id' => $admin->id,
                'notes' => $recovery->notes,
            ]);
        }

        return back()->with('success', 'Recovery record updated.');
    }
}
