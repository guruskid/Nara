<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CurrencyConversion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ConversionController extends Controller
{
    public function index(Request $request): View
    {
        $query = CurrencyConversion::query()->with(['order', 'quote']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->whereHas('order', fn ($builder) => $builder->where('public_reference', 'like', '%'.$search.'%'))
                ->orWhere('provider_reference', 'like', '%'.$search.'%');
        }

        $volume = DB::table('currency_conversions')
            ->whereIn('status', ['completed', 'successful'])
            ->selectRaw('destination_currency, sum(destination_amount_minor) as total')
            ->groupBy('destination_currency')
            ->pluck('total', 'destination_currency');

        return view('admin.conversions.index', [
            'conversions' => $query->latest()->paginate(25)->withQueryString(),
            'volume' => $volume,
        ]);
    }

    public function show(CurrencyConversion $conversion): View
    {
        $conversion->load(['order', 'quote']);

        return view('admin.conversions.show', ['conversion' => $conversion]);
    }
}
