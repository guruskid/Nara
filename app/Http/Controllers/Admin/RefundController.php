<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RefundController extends Controller
{
    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $search = trim((string) $request->query('q', ''));

        $refunds = Refund::query()
            ->with('order')
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('provider_reference', 'like', '%'.$search.'%')
                        ->orWhereHas('order', fn ($order) => $order->where('public_reference', 'like', '%'.$search.'%'));
                });
            })
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.refunds.index', [
            'refunds' => $refunds,
            'status' => $status,
            'search' => $search,
            'statuses' => Refund::query()->distinct()->orderBy('status')->pluck('status')->filter()->values(),
        ]);
    }
}
