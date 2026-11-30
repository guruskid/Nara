<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SettlementStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Dispute;
use App\Models\DisputeEvidence;
use App\Models\PaymentOrder;
use App\Services\Admin\AuditService;
use App\Services\Compliance\BeneficiaryVerificationService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DisputeController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly BeneficiaryVerificationService $verification,
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        return view('admin.disputes.index', [
            'disputes' => Dispute::query()
                ->with('order')
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('provider_reference', 'like', '%'.$search.'%')
                            ->orWhereHas('order', fn ($order) => $order->where('public_reference', 'like', '%'.$search.'%'));
                    });
                })
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'status' => $status,
            'search' => $search,
            'statuses' => Dispute::STATUSES,
        ]);
    }

    public function show(Dispute $dispute): View
    {
        $dispute->load(['order.beneficiary', 'collection', 'evidence']);

        return view('admin.disputes.show', [
            'dispute' => $dispute,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'payment_order_id' => ['required', 'integer', 'exists:payment_orders,id'],
            'amount' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:5000'],
            'provider' => ['nullable', 'string', 'max:40'],
            'provider_reference' => ['nullable', 'string', 'max:191'],
            'due_at' => ['nullable', 'date'],
        ]);

        $order = PaymentOrder::query()->findOrFail($validated['payment_order_id']);
        $amount = Money::fromDecimal($validated['amount'], $order->collection_currency);

        if ($order->collection_amount_minor !== null && $amount->minor > $order->collection_amount_minor) {
            return back()->withErrors(['amount' => 'The dispute amount cannot exceed the collection.']);
        }

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $dispute = Dispute::query()->create([
            'payment_order_id' => $order->id,
            'collection_id' => $order->collections()->latest('id')->value('id'),
            'provider' => $validated['provider'] ?? $order->payment_provider,
            'provider_reference' => $validated['provider_reference'] ?? null,
            'amount_minor' => $amount->minor,
            'currency' => $amount->currency->value,
            'reason' => $validated['reason'],
            'description' => $validated['description'] ?? null,
            'status' => 'open',
            'due_at' => $validated['due_at'] ?? null,
            'created_by_admin_id' => $admin->id,
        ]);

        if ($order->settlement?->status !== SettlementStatus::Paid && $order->activeSettlementHold() === null) {
            $this->verification->placeHold($order, 'Dispute/chargeback review: '.$validated['reason'], $admin);
        }

        $this->audit->log('dispute.created', 'Opened dispute #'.$dispute->id.' for '.$order->public_reference.'.', $dispute);

        return redirect()->route('admin.disputes.show', $dispute)->with('success', 'Dispute recorded. Settlement is held when funds are still unsettled.');
    }

    public function updateStatus(Request $request, Dispute $dispute): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(Dispute::STATUSES)],
            'resolution_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $dispute->update([
            'status' => $validated['status'],
            'resolution_notes' => $validated['resolution_notes'] ?? $dispute->resolution_notes,
            'resolved_at' => in_array($validated['status'], ['won', 'lost', 'accepted', 'rejected'], true) ? now() : null,
        ]);

        if (in_array($validated['status'], ['won', 'rejected'], true)) {
            $hold = $dispute->order->settlementHolds()
                ->where('hold_status', 'active')
                ->where('hold_reason', 'like', 'Dispute/chargeback review:%')
                ->latest('id')
                ->first();

            if ($hold !== null) {
                $this->verification->releaseHold($hold, $request->user('admin'), 'Dispute resolved in favour of the merchant.');
            }
        }

        $this->audit->log('dispute.updated', 'Updated dispute #'.$dispute->id.' to '.$validated['status'].'.', $dispute);

        return back()->with('success', 'Dispute updated.');
    }

    public function storeEvidence(Request $request, Dispute $dispute): RedirectResponse
    {
        $validated = $request->validate([
            'evidence' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,txt,csv', 'max:10240'],
        ]);

        $file = $validated['evidence'];
        $path = $file->storeAs('disputes/'.$dispute->id, uniqid('evidence-', true).'.'.$file->getClientOriginalExtension(), 'local');

        if ($path === false) {
            return back()->withErrors(['evidence' => 'The evidence file could not be stored.']);
        }

        DisputeEvidence::query()->create([
            'dispute_id' => $dispute->id,
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => $file->getSize() ?: 0,
            'uploaded_by_admin_id' => $request->user('admin')?->id,
        ]);

        $this->audit->log('dispute.evidence_added', 'Added evidence to dispute #'.$dispute->id.'.', $dispute);

        return back()->with('success', 'Evidence added.');
    }

    public function downloadEvidence(Request $request, Dispute $dispute, DisputeEvidence $evidence)
    {
        abort_unless($evidence->dispute_id === $dispute->id, 404);
        abort_unless($request->user('admin')?->canViewSensitiveData(), 403);
        abort_unless(Storage::disk('local')->exists($evidence->file_path), 404);

        $this->audit->log('dispute.evidence_downloaded', 'Downloaded dispute evidence.', $dispute, ['evidence_id' => $evidence->id]);

        return Storage::disk('local')->download($evidence->file_path, $evidence->original_name);
    }
}
