@extends('layouts.admin')

@section('title', 'Refunds')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Refunds</h1>
        <p class="mt-1 text-xs text-slate-500">Provider refund attempts recorded against payment orders.</p>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.refunds.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <input class="input max-w-xs" name="q" value="{{ $search }}" placeholder="Order or provider reference">
        <select class="input max-w-[12rem]" name="status">
            <option value="">All statuses</option>
            @foreach($statuses as $option)
                <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
        @if($search !== '' || $status !== '')
            <a href="{{ route('admin.refunds.index') }}" class="btn btn-secondary btn-sm">Clear</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Date</th><th>Order</th><th>Amount</th><th>Status</th><th>Provider reference</th><th>Completed</th><th></th></tr></thead>
            <tbody>
                @forelse($refunds as $refund)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $refund->created_at?->format('j M Y, g:ia') }}</td>
                        <td class="font-mono text-[0.65rem] font-bold text-brand-950">{{ $refund->order?->public_reference ?? '—' }}</td>
                        <td class="font-bold">{{ \App\Support\Money::fromMinor($refund->amount_minor, $refund->currency)->format() }}</td>
                        <td><span class="badge {{ in_array($refund->status, ['completed', 'successful'], true) ? 'badge-green' : (in_array($refund->status, ['failed', 'rejected'], true) ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($refund->status) }}</span></td>
                        <td class="max-w-[14rem] break-all font-mono text-[0.65rem] text-slate-600">{{ $refund->provider_reference ?? '—' }}</td>
                        <td class="text-xs text-slate-500">{{ $refund->completed_at?->format('j M Y, g:ia') ?? '—' }}</td>
                        <td>
                            @if($refund->order)
                                <a href="{{ route('admin.orders.show', $refund->order) }}" class="btn btn-secondary btn-sm">Order</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No refunds recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-line p-4">{{ $refunds->links() }}</div>
</div>
@endsection
