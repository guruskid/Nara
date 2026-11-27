<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Models\CollectionAttempt;
use App\Models\PaymentOrder;
use App\Models\Payout;
use App\Models\ReconciliationReport;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReconciliationController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.reconciliation.index', [
            'reviewOrders' => PaymentOrder::query()
                ->where('requires_review', true)
                ->orWhere('status', OrderStatus::RequiresReview->value)
                ->latest()
                ->paginate(15, ['*'], 'orders_page'),
            'unmatched' => CollectionAttempt::query()
                ->whereIn('status', ['unmatched', 'mismatch', 'late', 'failed', 'review'])
                ->latest('created_at')
                ->paginate(15, ['*'], 'attempts_page'),
            'problemPayouts' => Payout::query()
                ->whereIn('status', [PayoutStatus::Unknown->value, PayoutStatus::Failed->value, PayoutStatus::Reversed->value])
                ->latest()
                ->paginate(15, ['*'], 'payouts_page'),
            'webhookFailures' => WebhookEvent::query()
                ->whereIn('status', ['failed', 'invalid_signature'])
                ->latest()
                ->limit(10)
                ->get(),
            'reports' => ReconciliationReport::query()->latest('report_date')->limit(7)->get(),
        ]);
    }
}
