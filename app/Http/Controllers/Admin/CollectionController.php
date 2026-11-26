<?php

namespace App\Http\Controllers\Admin;

use App\Enums\CollectionStatus;
use App\Http\Controllers\Controller;
use App\Models\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CollectionController extends Controller
{
    public function index(Request $request): View
    {
        $query = Collection::query()->with(['order.beneficiary']);

        if ($currency = $request->query('currency')) {
            $query->where('currency', $currency);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('transaction_reference', 'like', '%'.$search.'%')
                    ->orWhere('provider_transaction_id', 'like', '%'.$search.'%')
                    ->orWhereHas('order', fn ($order) => $order->where('public_reference', 'like', '%'.$search.'%'));
            });
        }

        $collected = DB::table('collections')
            ->whereIn('status', [CollectionStatus::Received->value, CollectionStatus::Confirmed->value])
            ->selectRaw('currency, sum(amount_minor) as total')
            ->groupBy('currency')
            ->pluck('total', 'currency');

        return view('admin.collections.index', [
            'collections' => $query->latest()->paginate(25)->withQueryString(),
            'collected' => $collected,
            'statuses' => CollectionStatus::cases(),
        ]);
    }

    public function show(Collection $collection): View
    {
        $collection->load(['order.beneficiary', 'order.settlement', 'order.events']);

        return view('admin.collections.show', ['collection' => $collection]);
    }
}
