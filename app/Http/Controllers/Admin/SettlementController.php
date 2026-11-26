<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SettlementStatus;
use App\Http\Controllers\Controller;
use App\Models\Settlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettlementController extends Controller
{
    public function index(Request $request): View
    {
        $query = Settlement::query()->with(['order', 'beneficiary', 'payouts']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($currency = $request->query('currency')) {
            $query->where('settlement_currency', $currency);
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->whereHas('order', fn ($builder) => $builder->where('public_reference', 'like', '%'.$search.'%'))
                ->orWhere('payout_reference', 'like', '%'.$search.'%');
        }

        $totals = DB::table('settlements')
            ->where('status', SettlementStatus::Paid->value)
            ->selectRaw('settlement_currency, sum(net_minor) as total')
            ->groupBy('settlement_currency')
            ->pluck('total', 'settlement_currency');

        return view('admin.settlements.index', [
            'settlements' => $query->latest()->paginate(25)->withQueryString(),
            'statuses' => SettlementStatus::cases(),
            'totals' => $totals,
        ]);
    }

    public function show(Settlement $settlement): View
    {
        $settlement->load(['order', 'beneficiary', 'payouts', 'order.events', 'order.conversions']);

        return view('admin.settlements.show', ['settlement' => $settlement]);
    }
}
