<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\AdminUser;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DeletionRequestController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', 'pending'));

        $requests = AccountDeletionRequest::query()
            ->with(['user', 'reviewedBy'])
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.deletion-requests.index', [
            'requests' => $requests,
            'status' => $status,
        ]);
    }

    public function approve(Request $request, AccountDeletionRequest $deletionRequest): RedirectResponse
    {
        if ($deletionRequest->status !== 'pending') {
            return back()->with('warning', 'This request has already been reviewed.');
        }

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        DB::transaction(function () use ($deletionRequest, $admin, $request): void {
            $user = $deletionRequest->user;

            $user->apiClients()->update(['active' => false]);

            $user->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted-'.$user->id.'@invalid.local',
                'company_name' => null,
                'phone' => null,
                'is_active' => false,
                'email_verified_at' => null,
                'password' => Str::random(40),
                'mfa_secret_encrypted' => null,
                'mfa_recovery_codes_encrypted' => null,
                'mfa_enabled' => false,
                'mfa_email_enabled' => false,
            ])->save();

            $deletionRequest->update([
                'status' => 'completed',
                'reviewed_at' => now(),
                'reviewed_by_admin_id' => $admin->id,
                'admin_notes' => trim((string) $request->input('admin_notes')) ?: null,
            ]);
        });

        $this->audit->log('account_deletion.completed', 'Completed account deletion request #'.$deletionRequest->id.'.', $deletionRequest);

        return back()->with('success', 'Account deactivated, API keys revoked and personal profile anonymised.');
    }

    public function reject(Request $request, AccountDeletionRequest $deletionRequest): RedirectResponse
    {
        if ($deletionRequest->status !== 'pending') {
            return back()->with('warning', 'This request has already been reviewed.');
        }

        $validated = $request->validate([
            'admin_notes' => ['required', 'string', 'max:1000'],
        ]);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $deletionRequest->update([
            'status' => 'rejected',
            'reviewed_at' => now(),
            'reviewed_by_admin_id' => $admin->id,
            'admin_notes' => $validated['admin_notes'],
        ]);

        $this->audit->log('account_deletion.rejected', 'Rejected account deletion request #'.$deletionRequest->id.'.', $deletionRequest, [
            'reason' => $validated['admin_notes'],
        ]);

        return back()->with('success', 'Deletion request rejected.');
    }
}
