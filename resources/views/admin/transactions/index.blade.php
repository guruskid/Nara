@extends('layouts.admin')

@section('title', 'Transactions')

@php
    $hasFilters = collect(['q', 'currency', 'status', 'settlement_status', 'from', 'to'])
        ->contains(fn ($key) => filled(request($key)));
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Transactions</h1>
        <p class="mt-1 text-sm text-slate-500">
            Track each payment from collection to settlement and payout. Search by creator email, NARA reference, provider reference or bank transaction ID.
        </p>
    </div>
    <a href="{{ route('admin.reports.index') }}" class="btn btn-secondary btn-sm">Financial reports</a>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.transactions.index') }}" class="card mt-4 p-4" role="search" aria-label="Filter transactions">
    <div class="flex flex-wrap items-end gap-3 xl:flex-nowrap">
        <div class="min-w-[14rem] flex-1">
            <label class="field-label" for="q">Search</label>
            <input class="input" id="q" name="q" type="search" value="{{ request('q') }}"
                    placeholder="Search by email, NARA ref or transaction ID"
                   title="Email search needs the complete address" autocomplete="off">
        </div>

        <div class="w-28 shrink-0">
            <label class="field-label" for="currency">Currency</label>
            <select class="input" id="currency" name="currency">
                <option value="">All</option>
                @foreach(['NGN', 'USD', 'GHS', 'KES', 'ZAR', 'XOF', 'XAF', 'EGP', 'MAD'] as $currency)
                    <option value="{{ $currency }}" @selected(request('currency') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-36 shrink-0">
            <label class="field-label" for="status">Payment</label>
            <select class="input" id="status" name="status">
                <option value="">All</option>
                @foreach($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-36 shrink-0">
            <label class="field-label" for="settlement_status">Settlement</label>
            <select class="input" id="settlement_status" name="settlement_status">
                <option value="">All</option>
                @foreach($settlementStatuses as $status)
                    <option value="{{ $status->value }}" @selected(request('settlement_status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-36 shrink-0">
            <label class="field-label" for="from">From</label>
            <input type="date" class="input" id="from" name="from" value="{{ request('from') }}"
                   @if(request('to')) max="{{ request('to') }}" @endif>
        </div>

        <div class="w-36 shrink-0">
            <label class="field-label" for="to">To</label>
            <input type="date" class="input" id="to" name="to" value="{{ request('to') }}"
                   @if(request('from')) min="{{ request('from') }}" @endif>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <button class="btn btn-primary btn-sm" type="submit">Apply</button>
            <a href="{{ route('admin.transactions.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </div>
</form>

{{-- Results --}}
<div class="mt-4 flex items-center justify-between gap-3">
    <p class="text-sm text-slate-600" aria-live="polite">
        {{ number_format($transactions->total()) }} {{ \Illuminate\Support\Str::plural('transaction', $transactions->total()) }}
        @if($hasFilters) matching your filters @endif
    </p>
</div>

<div class="card mt-2 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <caption class="sr-only">Transactions with payment, settlement and payout status</caption>
            <thead>
                <tr>
                    <th scope="col" class="whitespace-nowrap">Date</th>
                    <th scope="col">NARA reference</th>
                    <th scope="col">Transaction ID</th>
                    <th scope="col">Creator email</th>
                    <th scope="col" class="text-right">Amount</th>
                    <th scope="col">Payment</th>
                    <th scope="col">Settlement</th>
                    <th scope="col">Payout</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $order)
                    @php
                        $collection = $order->collections->sortByDesc('id')->first();
                        $payout = $order->settlement?->payouts?->sortByDesc('id')->first();
                        $transactionId = $collection?->provider_transaction_id ?? $order->provider_reference;
                    @endphp
                    <tr>
                        <td class="whitespace-nowrap align-top text-xs text-slate-500">
                            <time datetime="{{ $order->created_at->toIso8601String() }}">
                                <span class="block font-medium text-slate-700">{{ $order->created_at->format('j M Y') }}</span>
                                {{ $order->created_at->format('g:ia') }}
                            </time>
                        </td>

                        <td class="align-top">
                            <a href="{{ route('admin.orders.show', $order) }}"
                               class="font-mono text-xs font-bold text-brand-900 hover:underline focus-visible:underline">
                                {{ $order->public_reference }}
                            </a>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $order->payment_provider }}</p>
                        </td>

                        <td class="max-w-[12rem] break-all align-top font-mono text-xs text-slate-600">
                            {{ $transactionId ?? '—' }}
                        </td>

                        <td class="max-w-[14rem] break-words align-top text-xs text-slate-700">
                            {{ $order->creatorEmail() ?? '—' }}
                        </td>

                        <td class="whitespace-nowrap text-right align-top tabular-nums">
                            <span class="text-sm font-bold">
                                {{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}
                            </span>
                            <p class="text-xs font-normal text-slate-500">{{ $order->collection_currency->value }}</p>
                        </td>

                        <td class="align-top">
                            <x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" />
                        </td>

                        <td class="align-top">
                            @if($order->settlement)
                                <x-badge :tone="$order->settlement->status->badgeTone()" :label="$order->settlement->status->label()" />
                            @else
                                <span class="text-xs text-slate-500">Not settled</span>
                            @endif
                        </td>

                        <td class="align-top">
                            @if($payout)
                                <x-badge :tone="$payout->status->badgeTone()" :label="$payout->status->label()" />
                                @if($payout->provider_reference)
                                    <p class="mt-1 max-w-[10rem] break-all font-mono text-xs text-slate-500">{{ $payout->provider_reference }}</p>
                                @endif
                            @else
                                <span class="text-xs text-slate-500">No payout</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-10 text-center">
                            <p class="text-sm font-semibold text-slate-700">No transactions found</p>
                            <p class="mt-1 text-xs text-slate-500">
                                @if($hasFilters)
                                    Try a different search or widen the date range.
                                @else
                                    Transactions will appear here once payments are collected.
                                @endif
                            </p>
                            @if($hasFilters)
                                <a href="{{ route('admin.transactions.index') }}" class="btn btn-secondary btn-sm mt-3">Clear filters</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4">{{ $transactions->withQueryString()->links() }}</div>
@endsection
