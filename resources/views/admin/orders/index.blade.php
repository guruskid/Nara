@extends('layouts.admin')

@section('title', 'Payment orders')

@php
    $hasFilters = collect(['q', 'currency', 'status', 'settlement_status', 'from', 'to'])
        ->contains(fn ($key) => filled(request($key))) || request()->boolean('review');
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Payment orders</h1>
        <p class="mt-1 text-sm text-slate-500">Search by public reference, provider reference, creator name or exact email.</p>
    </div>
    <a href="{{ route('admin.reconciliation.index') }}" class="btn btn-secondary btn-sm">Exception queue</a>
</div>

{{-- Filters --}}
<form method="GET" action="{{ route('admin.orders.index') }}" class="card mt-4 p-4" role="search" aria-label="Filter payment orders">
    <div class="flex flex-wrap items-end gap-3 xl:flex-nowrap">
        <div class="min-w-[14rem] flex-1">
            <label class="field-label" for="q">Search</label>
            <input class="input" id="q" name="q" type="search" value="{{ request('q') }}"
                   placeholder="NARA ref, bank txn, name or email" autocomplete="off">
        </div>

        <div class="w-28 shrink-0">
            <label class="field-label" for="currency">Currency</label>
            <select class="input" id="currency" name="currency">
                <option value="">All</option>
                @foreach(['NGN', 'USD'] as $currency)
                    <option value="{{ $currency }}" @selected(request('currency') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>

        <div class="w-36 shrink-0">
            <label class="field-label" for="status">Order status</label>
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
                @foreach(\App\Enums\SettlementStatus::cases() as $status)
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

        <label class="flex shrink-0 items-center gap-2 whitespace-nowrap pb-2 text-xs font-bold text-slate-600">
            <input type="checkbox" name="review" value="1" class="rounded border-line text-brand-900" @checked(request()->boolean('review'))>
            Review only
        </label>

        <div class="flex shrink-0 items-center gap-2">
            <button class="btn btn-primary btn-sm" type="submit">Apply</button>
            <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </div>
</form>

{{-- Results --}}
<p class="mt-4 text-sm text-slate-600" aria-live="polite">
    {{ number_format($orders->total()) }} {{ \Illuminate\Support\Str::plural('order', $orders->total()) }}
    @if($hasFilters) matching your filters @endif
</p>

<div class="card mt-2 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <caption class="sr-only">Payment orders with status and settlement</caption>
            <thead>
                <tr>
                    <th scope="col">Reference</th>
                    <th scope="col">Creator</th>
                    <th scope="col" class="text-right">Requested</th>
                    <th scope="col" class="text-right">Payout</th>
                    <th scope="col">Status</th>
                    <th scope="col">Settlement</th>
                    <th scope="col" class="whitespace-nowrap">Created</th>
                </tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td class="align-top">
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-xs font-bold text-brand-900 hover:underline focus-visible:underline">{{ $order->public_reference }}</a>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $order->payment_provider }}</p>
                        </td>
                        <td class="align-top">
                            <p class="text-sm font-bold text-brand-950">{{ $order->creator_name }}</p>
                            <p class="text-xs text-slate-500">{{ $order->beneficiary?->bank_name }}</p>
                        </td>
                        <td class="whitespace-nowrap text-right align-top text-sm font-bold tabular-nums">
                            {{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}
                        </td>
                        <td class="whitespace-nowrap text-right align-top text-sm font-bold tabular-nums text-slate-600">
                            {{ $order->netSettlementMoney()?->format() ?? '—' }}
                        </td>
                        <td class="align-top"><x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" /></td>
                        <td class="align-top">
                            @if($order->settlement)
                                <x-badge :tone="$order->settlement->status->badgeTone()" :label="$order->settlement->status->label()" />
                            @else
                                <span class="text-xs text-slate-500">Not settled</span>
                            @endif
                            @if($order->requires_review)
                                <span class="badge badge-red mt-1">Review</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap align-top text-xs text-slate-500">
                            <time datetime="{{ $order->created_at->toIso8601String() }}">
                                <span class="block font-medium text-slate-700">{{ $order->created_at->format('j M Y') }}</span>
                                {{ $order->created_at->format('g:ia') }}
                            </time>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center">
                            <p class="text-sm font-semibold text-slate-700">No orders found</p>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $hasFilters ? 'Try a different search or widen the date range.' : 'Orders will appear here once creators receive payment requests.' }}
                            </p>
                            @if($hasFilters)
                                <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary btn-sm mt-3">Clear filters</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4">{{ $orders->withQueryString()->links() }}</div>
@endsection