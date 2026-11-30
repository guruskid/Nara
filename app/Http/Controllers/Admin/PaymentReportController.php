<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\PayerReportReply;
use App\Models\AdminUser;
use App\Models\PaymentReport;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;

class PaymentReportController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', 'open'));

        $reports = PaymentReport::query()
            ->with('order')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.reports.payer', [
            'reports' => $reports,
            'status' => $status,
            'openCount' => PaymentReport::query()->where('status', 'open')->count(),
        ]);
    }

    public function reply(Request $request, PaymentReport $report): RedirectResponse
    {
        $validated = $request->validate([
            'admin_reply' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $report->update([
            'admin_reply' => $validated['admin_reply'],
            'replied_at' => now(),
            'replied_by_admin_id' => $admin->id,
            'status' => 'resolved',
            'resolved_at' => now(),
            'resolved_by_admin_id' => $admin->id,
        ]);

        if ($report->reporter_email !== null) {
            try {
                Mail::to($report->reporter_email)->queue(new PayerReportReply($report->refresh(), $validated['admin_reply']));
            } catch (\Throwable $exception) {
                Log::warning('Payer report reply email failed', ['report_id' => $report->id, 'message' => $exception->getMessage()]);
            }
        }

        $this->audit->log('payment_report.replied', 'Replied to payer report for '.($report->order?->public_reference ?? 'order #'.$report->payment_order_id).'.', $report);

        return back()->with('success', 'Reply recorded and the payer was emailed when an address was available.');
    }

    public function resolve(PaymentReport $report): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $report->update([
            'status' => 'resolved',
            'resolved_at' => now(),
            'resolved_by_admin_id' => $admin->id,
        ]);

        $this->audit->log('payment_report.resolved', 'Resolved payer report for '.($report->order?->public_reference ?? 'order #'.$report->payment_order_id).'.', $report);

        return back()->with('success', 'Payer report marked as resolved.');
    }
}
