@extends('layouts.admin')

@section('title', 'Collections')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Collections</h1>
        <p class="mt-1 text-xs text-slate-500">Verified provider collections. Amounts are stored in minor units.</p>
    </div>
    <div class="flex gap-2">
        @foreach($collected as $currency => $total)
            @php $enum = \App\Enums\Currency::tryFrom((string) $currency); @endphp
            <span class="badge badge-green">{{ $currency }} {{ $enum ? \App\Support\Money::fromMinor((int) $total, $enum)->format(false) : $total }}</span>
        @endforeach
    </div>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-4">
        <div><label class="field-label" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Reference / provider txn"></div>
        <div><label class="field-label" for="currency">Currency</label><select class="input" id="currency" name="currency"><option value="">All</option>@foreach(['NGN','USD'] as $c)<option value="{{ $c }}" @selected(request('currency') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div><label class="field-label" for="status">Status</label><select class="input" id="status" name="status"><option value="">All</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.collections.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Reference</th><th>Order</th><th>Amount</th><th>Status</th><th>Provider txn</th><th>Paid at</th></tr></thead>
            <tbody>
                @forelse($collections as $collection)
                    <tr>
                        <td><a href="{{ route('admin.collections.show', $collection) }}" class="font-mono text-xs font-bold text-brand-900 hover:underline">{{ $collection->transaction_reference }}</a></td>
                        <td>@if($collection->order)<a href="{{ route('admin.orders.show', $collection->order) }}" class="font-mono text-[0.68rem] font-bold text-brand-900 hover:underline">{{ $collection->order->public_reference }}</a>@endif</td>
                        <td class="font-bold">{{ $collection->money()->format() }}</td>
                        <td><x-badge :tone="$collection->status->badgeTone()" :label="$collection->status->label()" /></td>
                        <td class="font-mono text-[0.65rem] text-slate-500">{{ $collection->provider_transaction_id }}</td>
                        <td class="text-xs text-slate-500">{{ $collection->paid_at?->format('j M Y g:ia') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No collections found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $collections->links() }}</div>
@endsection
