<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\DeveloperLiveDocument;
use App\Models\DeveloperLiveRequest;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LiveAccessController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $query = DeveloperLiveRequest::query()->with(['user', 'reviewer']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return view('admin.live-requests.index', [
            'requests' => $query->latest()->paginate(25)->withQueryString(),
        ]);
    }

    public function show(DeveloperLiveRequest $liveRequest): View
    {
        $liveRequest->load(['user', 'reviewer', 'documents']);
        $this->audit->log('live_access.viewed', 'Viewed live access application for '.$liveRequest->user->email.'.', $liveRequest);

        return view('admin.live-requests.show', ['liveRequest' => $liveRequest]);
    }

    public function download(DeveloperLiveRequest $liveRequest, DeveloperLiveDocument $document): BinaryFileResponse
    {
        abort_unless($document->developer_live_request_id === $liveRequest->id, 404);

        $path = Storage::disk('local')->path($document->path);
        abort_unless(is_file($path), 404);

        $this->audit->log('live_access.document_downloaded', 'Downloaded '.$document->label().' for '.$liveRequest->user->email.'.', $liveRequest, [
            'document_id' => $document->id,
            'type' => $document->type,
        ]);

        return response()->download($path, $document->original_name, [
            'Content-Type' => $document->mime_type,
        ]);
    }

    public function approve(Request $request, DeveloperLiveRequest $liveRequest): RedirectResponse
    {
        if ($liveRequest->status !== 'pending') {
            return back()->withErrors(['status' => 'Only pending applications can be approved.']);
        }

        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        DB::transaction(function () use ($liveRequest, $admin, $validated): void {
            $liveRequest->update([
                'status' => 'approved',
                'admin_notes' => $validated['admin_notes'] ?? null,
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $liveRequest->user->update([
                'live_access_status' => 'approved',
                'live_access_approved_at' => now(),
                'live_access_rejection_reason' => null,
            ]);
        });

        $this->audit->log('live_access.approved', 'Approved live access for '.$liveRequest->user->email.'.', $liveRequest, [
            'notes' => $validated['admin_notes'] ?? null,
        ]);

        $this->emailDeveloper($liveRequest->fresh(['user']), true, $validated['admin_notes'] ?? null);

        return back()->with('success', 'Live access approved. The developer can now create a live API key from their dashboard.');
    }

    public function reject(Request $request, DeveloperLiveRequest $liveRequest): RedirectResponse
    {
        if ($liveRequest->status !== 'pending') {
            return back()->withErrors(['status' => 'Only pending applications can be rejected.']);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        DB::transaction(function () use ($liveRequest, $admin, $validated): void {
            $liveRequest->update([
                'status' => 'rejected',
                'admin_notes' => $validated['reason'],
                'reviewed_by_admin_id' => $admin->id,
                'reviewed_at' => now(),
            ]);

            $liveRequest->user->update([
                'live_access_status' => 'rejected',
                'live_access_rejection_reason' => $validated['reason'],
            ]);
        });

        $this->audit->log('live_access.rejected', 'Rejected live access for '.$liveRequest->user->email.'.', $liveRequest, [
            'reason' => $validated['reason'],
        ]);

        $this->emailDeveloper($liveRequest->fresh(['user']), false, $validated['reason']);

        return back()->with('success', 'Live access application rejected and the developer notified.');
    }

    private function emailDeveloper(DeveloperLiveRequest $liveRequest, bool $approved, ?string $note): void
    {
        $subject = $approved ? 'Your NARA live access is approved' : 'NARA live access application update';
        $body = $approved
            ? "Hello {$liveRequest->user->name},\n\nYour live access request for {$liveRequest->legal_name} has been approved. Sign in to your developer dashboard to create a live API key.\n\nLive keys use real funds. Start with a small controlled transaction."
            : "Hello {$liveRequest->user->name},\n\nWe could not approve live access for {$liveRequest->legal_name} at this time.\n\nReason: {$note}\n\nYou can update your information and apply again.";

        try {
            Mail::raw($body, fn ($message) => $message->to($liveRequest->user->email)->subject($subject));
        } catch (\Throwable $exception) {
            Log::warning('Live access decision email failed', ['message' => $exception->getMessage()]);
        }
    }
}
