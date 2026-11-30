<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\BeneficiaryKycRecord;
use App\Models\FraudWatchlistEntry;
use App\Models\SettlementHold;
use App\Services\Admin\AuditService;
use App\Services\Compliance\BeneficiaryVerificationService;
use App\Services\Compliance\Identity\IdentityVerificationService;
use App\Services\Risk\ApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BeneficiaryController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $query = Beneficiary::query()->withCount('orders');

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('account_name', 'like', '%'.$search.'%')
                    ->orWhere('full_name', 'like', '%'.$search.'%')
                    ->orWhere('bank_name', 'like', '%'.$search.'%')
                    ->orWhere('account_number_last4', $search)
                    ->orWhere('beneficiary_uuid', 'like', '%'.$search.'%');
            });
        }

        if ($status = $request->query('status')) {
            $query->where('verification_status', $status);
        }

        if ($kyc = $request->query('kyc')) {
            $query->where('kyc_status', $kyc);
        }

        return view('admin.beneficiaries.index', [
            'beneficiaries' => $query->latest()->paginate(20)->withQueryString(),
        ]);
    }

    public function show(Beneficiary $beneficiary): View
    {
        $beneficiary->load([
            'kycRecords', 'identityVerifications', 'bankAccounts', 'settlementHolds', 'riskAssessments',
        ]);

        return view('admin.beneficiaries.show', [
            'beneficiary' => $beneficiary,
            'orders' => $beneficiary->orders()->with(['collections', 'settlement'])->latest()->limit(25)->get(),
            'watchlistEntry' => FraudWatchlistEntry::query()
                ->where('beneficiary_id', $beneficiary->id)
                ->where('status', 'active')
                ->latest('id')
                ->first(),
        ]);
    }

    public function approve(Request $request, Beneficiary $beneficiary, BeneficiaryVerificationService $verification): RedirectResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $verification->approve($beneficiary, $admin, $validated['note'] ?? 'Manually approved by compliance.');
        $this->audit->log('beneficiary.kyc_approved', 'Approved beneficiary KYC.', $beneficiary);

        return back()->with('success', 'Beneficiary KYC approved. Eligible holds were released.');
    }

    public function reject(Request $request, Beneficiary $beneficiary, BeneficiaryVerificationService $verification): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $verification->reject($beneficiary, $admin, $validated['reason']);
        $this->audit->log('beneficiary.kyc_rejected', 'Rejected beneficiary KYC.', $beneficiary);

        return back()->with('success', 'Beneficiary KYC rejected.');
    }

    public function runIdentityChecks(Request $request, Beneficiary $beneficiary, IdentityVerificationService $identity): RedirectResponse
    {
        $validated = $request->validate([
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', 'in:nin,bvn,liveness,document,business'],
        ]);

        $identity->run($beneficiary, $validated['types']);
        $this->audit->log('beneficiary.identity_checks', 'Ran identity verification checks.', $beneficiary, ['types' => $validated['types']]);

        return back()->with('success', 'Identity checks recorded. Pending checks require compliance review.');
    }

    public function requestVerification(Beneficiary $beneficiary, BeneficiaryVerificationService $verification): RedirectResponse
    {
        $verification->requestVerification($beneficiary);
        $this->audit->log('beneficiary.verification_requested', 'Requested additional beneficiary verification.', $beneficiary);

        return back()->with('success', 'Verification invitation issued.');
    }

    public function requestResubmission(Request $request, Beneficiary $beneficiary, BeneficiaryVerificationService $verification): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        if (blank($beneficiary->email())) {
            return back()->with('error', 'This beneficiary has no email address. Add one before requesting a resubmission.');
        }

        $record = $beneficiary->kycRecords()->latest('id')->first();

        if ($record !== null) {
            $record->update([
                'verification_status' => 'rejected',
                'completed_at' => now(),
                'metadata' => array_merge((array) $record->metadata, [
                    'resubmission_requested' => true,
                    'review_note' => $validated['reason'],
                ]),
            ]);
        }

        $beneficiary->update([
            'kyc_status' => 'rejected',
            'last_reviewed_at' => now(),
        ]);

        $verification->requestVerification($beneficiary, null, $validated['reason']);

        $this->audit->log('beneficiary.kyc_resubmission_requested', 'Requested KYC resubmission.', $beneficiary, [
            'reason' => $validated['reason'],
        ]);

        return back()->with('success', 'KYC resubmission requested. A new verification link was sent to the beneficiary.');
    }

    public function suspend(Request $request, Beneficiary $beneficiary, BeneficiaryVerificationService $verification): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $verification->suspend($beneficiary, $admin, $validated['reason']);
        $this->audit->log('beneficiary.suspended', 'Suspended beneficiary.', $beneficiary);

        return back()->with('success', 'Beneficiary suspended.');
    }

    public function reactivate(Request $request, Beneficiary $beneficiary, BeneficiaryVerificationService $verification): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        $verification->reactivate($beneficiary, $admin, $validated['reason']);
        $this->audit->log('beneficiary.reactivated', 'Reactivated beneficiary.', $beneficiary);

        return back()->with('success', 'Beneficiary reactivated.');
    }

    public function releaseHold(Request $request, SettlementHold $hold, BeneficiaryVerificationService $verification): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        if (app(ApprovalService::class)->requiresApproval((int) $hold->amount_minor)) {
            $approval = app(ApprovalService::class)->request('release_hold', $hold, [
                'hold_id' => $hold->id,
                'reason' => $validated['reason'],
            ], $admin);

            $this->audit->log('settlement.hold_release_approval_requested', 'Hold release requires a second administrator.', $hold, ['approval_id' => $approval->id]);

            return back()->with('success', 'Hold release requires dual approval. Sign in as a different super admin or finance user and open Admin → Approvals to approve it.');
        }

        $verification->releaseHold($hold, $admin, $validated['reason']);
        $this->audit->log('settlement.hold_released', 'Released settlement hold.', $hold);

        return back()->with('success', 'Settlement hold released. Payout will be re-queued.');
    }

    public function downloadKycDocument(Request $request, Beneficiary $beneficiary, BeneficiaryKycRecord $record)
    {
        abort_unless($record->beneficiary_id === $beneficiary->id, 404);
        abort_unless($request->user('admin')?->canViewSensitiveData(), 403);
        abort_unless($record->document_path !== null && Storage::disk('local')->exists($record->document_path), 404);

        $this->audit->log('beneficiary.kyc_document_downloaded', 'Downloaded beneficiary KYC document.', $beneficiary, ['record_id' => $record->id]);

        return Storage::disk('local')->download($record->document_path, 'kyc-document-'.$record->id.'.'.pathinfo($record->document_path, PATHINFO_EXTENSION));
    }

    public function reveal(Request $request, Beneficiary $beneficiary): JsonResponse
    {
        abort_unless($request->user('admin')?->canViewSensitiveData(), 403);

        $this->audit->log('beneficiary.revealed', 'Revealed beneficiary bank account details.', $beneficiary);

        return response()->json([
            'account_number' => $beneficiary->accountNumber(),
            'account_name' => $beneficiary->account_name,
            'bank_name' => $beneficiary->bank_name,
            'bank_code' => $beneficiary->bank_code,
        ])->header('Cache-Control', 'no-store');
    }
}
