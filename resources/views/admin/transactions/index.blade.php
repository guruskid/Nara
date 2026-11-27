@extends('layouts.admin')

@section('title', 'Transactions')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Transactions</h1>
        <p class="mt-1 text-xs text-slate-500">Unified collection, settlement and payout view. Search by email, NARA reference, provider reference or bank transaction ID.</p>
    </div>
    <a href="{{ route('admin.reports.index') }}" class="btn btn-secondary btn-sm">Financial reports</a>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 md:grid-cols-6">
        <div class="md:col-span-2">
            <label class="field-label" for="q">Search</label>
            <input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Full email / NARA ref / transaction ID">
            <p class="help">Email search requires the complete email address.</p>
        </div>
        <div>
            <label class="field-label" for="currency">Currency</label>
            <select class="input" id="currency" name="currency">
                <option value="">All</option>
                @foreach(['NGN', 'USD', 'GHS', 'KES', 'ZAR', 'XOF', 'XAF', 'EGP', 'MAD'] as $currency)
                    <option value="{{ $currency }}" @selected(request('currency') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="status">Payment status</label>
            <select class="input" id="status" name="status">
                <option value="">All</option>
                @foreach($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="settlement_status">Settlement</label>
            <select class="input" id="settlement_status" name="settlement_status">
                <option value="">All</option>
                @foreach($settlementStatuses as $status)
                    <option value="{{ $status->value }}" @selected(request('settlement_status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2">
            <button class="btn btn-primary btn-sm" type="submit">Apply</button>
            <a href="{{ route('admin.transactions.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </div>
        <div>
            <label class="field-label" for="from">From</label>
            <input type="date" class="input" id="from" name="from" value="{{ request('from') }}">
        </div>
        <div>
            <label class="field-label" for="to">To</label>
            <input type="date" class="input" id="to" name="to" value="{{ request('to') }}">
        </div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>NARA reference</th>
                    <th>Transaction ID</th>
                    <th>Creator email</th>
                    <th>Amount</th>
                    <th>Payment</th>
                    <th>Settlement</th>
                    <th>Payout</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $order)
                    @php
                        $collection = $order->collections->sortByDesc('id')->first();
                        $payout = $order->settlement?->payouts?->sortByDesc('id')->first();
                    @endphp
                    <tr>
                        <td class="text-xs text-slate-500">{{ $order->created_at->format('j M Y') }}<br>{{ $order->created_at->format('g:ia') }}</td>
                        <td>
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-[0.68rem] font-bold text-brand-900 hover:underline">{{ $order->public_reference }}</a>
                            <p class="mt-0.5 text-[0.62rem] text-slate-500">{{ $order->payment_provider }}</p>
                        </td>
                        <td class="max-w-[11rem] break-all font-mono text-[0.62rem] text-slate-600">{{ $collection?->provider_transaction_id ?? $order->provider_reference ?? '—' }}</td>
                        <td class="max-w-[13rem] break-all text-[0.68rem]">{{ $order->creatorEmail() ?? '—' }}</td>
                        <td class="font-bold">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open' : $order->collectionMoney()->format() }}<p class="text-[0.62rem] font-normal text-slate-500">{{ $order->collection_currency->value }}</p></td>
                        <td><x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" /></td>
                        <td>
                            @if($order->settlement)
                                <x-badge :tone="$order->settlement->status->badgeTone()" :label="$order->settlement->status->label()" />
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endif
                        </td>
                        <td>
                            @if($payout)
                                <x-badge :tone="$payout->status->badgeTone()" :label="$payout->status->label()" />
                                <p class="mt-0.5 max-w-[9rem] break-all font-mono text-[0.58rem] text-slate-500">{{ $payout->provider_reference }}</p>
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-xs text-slate-500">No transactions matched these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $transactions->links() }}</div>
@endsection
