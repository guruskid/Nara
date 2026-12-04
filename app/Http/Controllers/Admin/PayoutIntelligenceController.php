<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Models\PayoutDestinationAssessment;
use App\Services\Risk\ApprovalService;
use App\Services\Risk\PayoutDestinationIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PayoutIntelligenceController extends Controller
{
    public function index(Request $request): View
    {
        $minScore = max(0, (int) $request->query('min_score', 50));
        $orderId = $request->query('order_id');

        return view('admin.risk.payout-destinations', [
            'assessments' => PayoutDestinationAssessment::query()
                ->with(['order.beneficiary', 'reviewer'])
                ->where('risk_score', '>=', $minScore)
                ->when($orderId !== null, fn ($query) => $query->where('payment_order_id', $orderId))
                ->latest('id')
                ->paginate(40)
                ->withQueryString(),
            'minScore' => $minScore,
        ]);
    }

    public function approve(Request $request, PayoutDestinationAssessment $assessment, ApprovalService $approvals): RedirectResponse
    {
        $validated = $request->validate(['note' => ['required', 'string', 'max:1000']]);

        /** @var AdminUser|null $admin */
        $admin = $request->user('admin');
        abort_unless($admin !== null, 403);

        if ($assessment->review_status !== 'pending') {
            return back()->with('error', 'This destination assessment has already been reviewed.');
        }

        $order = $assessment->order;

        if ($order === null) {
            return back()->with('error', 'The related order no longer exists.');
        }

        if ($approvals->requiresApproval((int) ($order->collection_amount_minor ?? 0))) {
            $approvals->request('approve_payout_destination', $assessment, [
                'assessment_id' => $assessment->id,
                'reason' => $validated['note'],
            ], $admin);

            return back()->with('success', 'Destination approval requires dual approval. Sign in as a different super admin or finance user and open Admin → Approvals to approve it.');
        }

        app(PayoutDestinationIntelligenceService::class)->approve($assessment, $admin, $validated['note']);

        return back()->with('success', 'Payout destination approved. Settlement will be re-queued.');
    }

    public function reject(Request $request, PayoutDestinationAssessment $assessment): RedirectResponse
    {
        $validated = $request->validate(['note' => ['required', 'string', 'max:1000']]);

        /** @var AdminUser|null $admin */
        $admin = $request->user('admin');
        abort_unless($admin !== null, 403);

        if ($assessment->review_status !== 'pending') {
            return back()->with('error', 'This destination assessment has already been reviewed.');
        }

        app(PayoutDestinationIntelligenceService::class)->reject($assessment, $admin, $validated['note']);

        return back()->with('success', 'Payout destination rejected. The settlement hold remains in place.');
    }
}
