@extends('layouts.admin')

@section('title', 'Settlements')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Settlements</h1><p class="mt-1 text-xs text-slate-500">Commission, provider fees and net beneficiary payouts.</p></div>
    <div class="flex gap-2">@foreach($totals as $currency => $total)@php $enum = \App\Enums\Currency::tryFrom((string) $currency); @endphp<span class="badge badge-green">{{ $currency }} {{ $enum ? \App\Support\Money::fromMinor((int) $total, $enum)->format(false) : $total }}</span>@endforeach</div>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-4">
        <div><label class="field-label" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Order or payout reference"></div>
        <div><label class="field-label" for="status">Status</label><select class="input" id="status" name="status"><option value="">All</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
        <div><label class="field-label" for="currency">Currency</label><select class="input" id="currency" name="currency"><option value="">All</option>@foreach(['NGN','USD'] as $c)<option value="{{ $c }}" @selected(request('currency') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.settlements.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Order</th><th>Gross</th><th>Commission</th><th>Provider fee</th><th>Net</th><th>Status</th><th>Payout ref</th></tr></thead>
            <tbody>
                @forelse($settlements as $settlement)
                    <tr>
                        <td>@if($settlement->order)<a href="{{ route('admin.orders.show', $settlement->order) }}" class="font-mono text-[0.68rem] font-bold text-brand-900 hover:underline">{{ $settlement->order->public_reference }}</a>@endif<p class="mt-0.5 text-[0.65rem] text-slate-500">{{ $settlement->beneficiary?->bank_name }}</p></td>
                        <td class="font-bold">{{ $settlement->grossMoney()->format() }}</td>
                        <td>{{ \App\Support\Money::fromMinor($settlement->commission_minor, $settlement->settlement_currency)->format() }}</td>
                        <td>{{ \App\Support\Money::fromMinor($settlement->provider_fee_minor, $settlement->settlement_currency)->format() }}</td>
                        <td class="font-extrabold text-brand-900">{{ $settlement->netMoney()->format() }}</td>
                        <td><a href="{{ route('admin.settlements.show', $settlement) }}"><x-badge :tone="$settlement->status->badgeTone()" :label="$settlement->status->label()" /></a></td>
                        <td class="font-mono text-[0.65rem] text-slate-500">{{ $settlement->payout_reference ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No settlements found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $settlements->links() }}</div>
@endsection
