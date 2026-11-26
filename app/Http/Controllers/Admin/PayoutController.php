<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PayoutStatus;
use App\Http\Controllers\Controller;
use App\Jobs\VerifyPayoutStatus;
use App\Models\Payout;
use App\Services\Admin\AuditService;
use App\Services\Settlements\PayoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PayoutController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $query = Payout::query()->with(['settlement.order', 'settlement.beneficiary']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($provider = $request->query('provider')) {
            $query->where('provider', $provider);
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('provider_reference', 'like', '%'.$search.'%')
                    ->orWhere('client_reference', 'like', '%'.$search.'%')
                    ->orWhereHas('settlement.order', fn ($order) => $order->where('public_reference', 'like', '%'.$search.'%'));
            });
        }

        return view('admin.payouts.index', [
            'payouts' => $query->latest()->paginate(25)->withQueryString(),
            'statuses' => PayoutStatus::cases(),
        ]);
    }

    public function check(Payout $payout, PayoutService $payouts): RedirectResponse
    {
        $updated = $payouts->verify($payout);

        $this->audit->log('payout.status_checked', 'Queried payout status from provider.', $payout, [
            'status' => $updated->status->value,
        ]);

        return back()->with('success', 'Provider status queried. Current status: '.$updated->status->label().'.');
    }

    public function query(Payout $payout): RedirectResponse
    {
        $payout->update(['last_checked_at' => null]);
        VerifyPayoutStatus::dispatch($payout->id, 1)->onQueue('payouts');

        return back()->with('success', 'Payout status verification queued.');
    }
}
