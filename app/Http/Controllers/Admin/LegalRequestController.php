<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\EvidenceAccessLink;
use App\Models\LegalHold;
use App\Models\LegalRequest;
use App\Models\PaymentOrder;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\AuditService;
use App\Services\Compliance\EvidencePackService;
use App\Support\SecureToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LegalRequestController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly AdminAlertService $alerts,
    ) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        return view('admin.legal-requests.index', [
            'requests' => LegalRequest::query()
                ->with(['order', 'beneficiary'])
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($query) use ($search): void {
                        $query->where('reference', 'like', '%'.$search.'%')
                            ->orWhere('agency', 'like', '%'.$search.'%')
                            ->orWhere('agency_case_number', 'like', '%'.$search.'%')
                            ->orWhereHas('order', fn ($order) => $order->where('public_reference', 'like', '%'.$search.'%'));
                    });
                })
                ->latest()
                ->paginate(30)
                ->withQueryString(),
            'status' => $status,
            'search' => $search,
            'statuses' => ['received', 'verified', 'processing', 'responded', 'rejected', 'closed'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'agency' => ['required', 'string', 'max:120'],
            'agency_case_number' => ['nullable', 'string', 'max:120'],
            'requester_name' => ['nullable', 'string', 'max:160'],
            'requester_email' => ['nullable', 'email:rfc', 'max:190'],
            'request_type' => ['required', Rule::in(['preservation', 'subpoena', 'court_order', 'informal', 'other'])],
            'legal_basis' => ['required', 'string', 'max:5000'],
            'subject_type' => ['required', Rule::in(['payment_order', 'beneficiary'])],
            'subject_id' => ['required', 'integer', 'min:1'],
            'due_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $subject = $validated['subject_type'] === 'payment_order'
            ? PaymentOrder::query()->find($validated['subject_id'])
            : Beneficiary::query()->find($validated['subject_id']);

        if ($subject === null) {
            return back()->withErrors(['subject_id' => 'The selected subject could not be found.']);
        }

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $legalRequest = LegalRequest::query()->create([
            'reference' => 'LEG-'.now()->format('Y').'-'.strtoupper(Str::random(6)),
            'agency' => $validated['agency'],
            'agency_case_number' => $validated['agency_case_number'] ?? null,
            'requester_name' => $validated['requester_name'] ?? null,
            'requester_email' => $validated['requester_email'] ?? null,
            'request_type' => $validated['request_type'],
            'legal_basis' => $validated['legal_basis'],
            'status' => 'received',
            'subject_type' => $validated['subject_type'],
            'subject_id' => $subject->getKey(),
            'payment_order_id' => $subject instanceof PaymentOrder ? $subject->id : null,
            'beneficiary_id' => $subject instanceof Beneficiary ? $subject->id : $subject->beneficiary_id,
            'received_at' => now(),
            'due_at' => $validated['due_at'] ?? null,
            'preservation_started_at' => now(),
            'notes' => $validated['notes'] ?? null,
            'created_by_admin_id' => $admin->id,
        ]);

        LegalHold::query()->create([
            'legal_request_id' => $legalRequest->id,
            'subject_type' => $validated['subject_type'] === 'payment_order' ? PaymentOrder::class : Beneficiary::class,
            'subject_id' => $subject->getKey(),
            'reason' => 'Legal preservation request '.$legalRequest->reference.' from '.$validated['agency'].'.',
            'status' => 'active',
            'placed_by_admin_id' => $admin->id,
        ]);

        $this->audit->log('legal.request_created', 'Created legal request '.$legalRequest->reference.'.', $legalRequest);
        $this->alerts->send('New legal preservation request', [
            'Reference: '.$legalRequest->reference,
            'Agency: '.$validated['agency'],
            'Request type: '.$validated['request_type'],
            'Preservation hold placed on '.$validated['subject_type'].' #'.$subject->getKey().'.',
        ], ['super_admin']);

        return redirect()->route('admin.legal-requests.show', $legalRequest)
            ->with('success', 'Legal request recorded and preservation hold placed.');
    }

    public function show(LegalRequest $legalRequest): View
    {
        $legalRequest->load(['order', 'beneficiary', 'holds', 'exports', 'accessLinks.createdBy']);

        return view('admin.legal-requests.show', [
            'legalRequest' => $legalRequest,
        ]);
    }

    public function createAccessLink(Request $request, LegalRequest $legalRequest): RedirectResponse
    {
        $validated = $request->validate([
            'recipient_name' => ['required', 'string', 'max:190'],
            'recipient_agency' => ['nullable', 'string', 'max:190'],
            'expires_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $token = SecureToken::generate(64);

        $link = EvidenceAccessLink::query()->create([
            'legal_request_id' => $legalRequest->id,
            'token_hash' => SecureToken::hash($token),
            'recipient_name' => $validated['recipient_name'],
            'recipient_agency' => $validated['recipient_agency'] ?? null,
            'expires_at' => now()->addHours((int) $validated['expires_hours']),
            'created_by_admin_id' => $admin->id,
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit->log('legal.evidence_link_created', 'Created evidence access link for '.$legalRequest->reference.'.', $legalRequest, [
            'access_link_id' => $link->id,
            'recipient' => $validated['recipient_name'],
        ]);

        return back()
            ->with('success', 'Evidence access link created. Copy it now; the token is shown once.')
            ->with('evidence_access_link', route('law-enforcement.evidence', ['token' => $token]));
    }

    public function revokeAccessLink(LegalRequest $legalRequest, EvidenceAccessLink $link): RedirectResponse
    {
        abort_unless($link->legal_request_id === $legalRequest->id, 404);

        $link->update(['revoked_at' => now()]);

        $this->audit->log('legal.evidence_link_revoked', 'Revoked evidence access link for '.$legalRequest->reference.'.', $legalRequest, [
            'access_link_id' => $link->id,
        ]);

        return back()->with('success', 'Evidence access link revoked.');
    }

    public function update(Request $request, LegalRequest $legalRequest): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['received', 'verified', 'processing', 'responded', 'rejected', 'closed'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $legalRequest->update([
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? $legalRequest->notes,
            'responded_at' => in_array($validated['status'], ['responded', 'rejected', 'closed'], true) ? now() : $legalRequest->responded_at,
        ]);

        $this->audit->log('legal.request_updated', 'Updated legal request '.$legalRequest->reference.' to '.$validated['status'].'.', $legalRequest);

        return back()->with('success', 'Legal request updated.');
    }

    public function export(Request $request, LegalRequest $legalRequest, EvidencePackService $evidence): StreamedResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $pack = $evidence->build($legalRequest);
        $json = json_encode($pack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $export = $evidence->recordExport($legalRequest, (string) $json, $admin->id);
        $this->audit->log('legal.evidence_exported', 'Exported evidence pack for '.$legalRequest->reference.'.', $legalRequest, ['export_id' => $export->id]);

        return response()->streamDownload(function () use ($json): void {
            echo $json;
        }, 'nara-evidence-'.$legalRequest->reference.'.json', [
            'Content-Type' => 'application/json',
            'X-Evidence-SHA256' => $export->file_hash,
        ]);
    }

    public function releaseHold(Request $request, LegalRequest $legalRequest, LegalHold $hold): RedirectResponse
    {
        abort_unless($hold->legal_request_id === $legalRequest->id, 404);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $hold->update([
            'status' => 'released',
            'released_by_admin_id' => $request->user('admin')?->id,
            'released_at' => now(),
        ]);

        $this->audit->log('legal.hold_released', 'Released legal hold for '.$legalRequest->reference.'.', $legalRequest, ['reason' => $validated['reason']]);

        return back()->with('success', 'Legal hold released.');
    }
}
