@extends('layouts.app')

@section('title', 'Receipt '.$order->public_reference)
@section('description', 'NARA payment receipt.')

@section('content')
<div class="container-nara max-w-2xl py-10">
    <div class="mb-4 flex items-center justify-between no-print">
        <a href="{{ $isPublic ? route('pay.show', ['token' => $order->publicToken()]) : route('orders.show', ['token' => request()->route('token')]) }}" class="text-sm font-bold text-slate-500 hover:text-brand-900">← Back</a>
        <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Print / save PDF</button>
    </div>

    <div class="card p-6 sm:p-8">
        <div class="flex items-start justify-between gap-4 border-b border-line pb-6">
            <x-logo />
            <div class="text-right">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.14em] text-slate-500">Receipt</p>
                <p class="mt-1 font-mono text-xs font-bold text-brand-950">{{ $order->public_reference }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ ($order->settled_at ?? $order->paid_at ?? $order->created_at)->format('j M Y') }}</p>
            </div>
        </div>

        <div class="grid gap-6 py-6 sm:grid-cols-2">
            <div>
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Requested by</p>
                <p class="mt-1 text-sm font-extrabold text-brand-950">{{ $order->creator_name }}</p>
                <p class="mt-0.5 text-xs text-slate-500">No NARA account</p>
            </div>
            <div>
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Settlement</p>
                <p class="mt-1 text-sm font-extrabold text-brand-950">{{ $order->beneficiary->account_name }}</p>
                <p class="mt-0.5 text-xs text-slate-500">{{ $order->beneficiary->bank_name }} · {{ $order->beneficiary->maskedAccountNumber() }}</p>
            </div>
        </div>

        <div class="rounded-xl bg-brand-900 p-5 text-white">
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.14em] text-brand-100/70">Amount paid</p>
                    <p class="mt-1 text-3xl font-extrabold tracking-tight">{{ $order->collectionMoney()->format() }}</p>
                </div>
                <span class="badge {{ $order->status === \App\Enums\OrderStatus::Settled ? 'badge-green' : 'badge-blue' }}">{{ $order->status->label() }}</span>
            </div>
        </div>

        <dl class="mt-6 space-y-3 text-sm">
            <div class="flex justify-between gap-4 border-b border-line pb-3"><dt class="text-slate-500">Collection currency</dt><dd class="font-extrabold text-brand-950">{{ $order->collection_currency->value }}</dd></div>
            @if($order->exchange_rate)
                <div class="flex justify-between gap-4 border-b border-line pb-3"><dt class="text-slate-500">Exchange rate</dt><dd class="font-extrabold text-brand-950">₦{{ number_format((float) $order->exchange_rate, 2) }} / {{ $order->collection_currency->value }} 1</dd></div>
            @endif
            @unless($isPublic)
                <div class="flex justify-between gap-4 border-b border-line pb-3"><dt class="text-slate-500">NARA commission</dt><dd class="font-extrabold text-brand-950">{{ $order->commissionMoney()->format() }}</dd></div>
                @if($order->providerFeeMoney()->isPositive())
                    <div class="flex justify-between gap-4 border-b border-line pb-3"><dt class="text-slate-500">Provider fees</dt><dd class="font-extrabold text-brand-950">{{ $order->providerFeeMoney()->format() }}</dd></div>
                @endif
                <div class="flex justify-between gap-4 border-b border-line pb-3"><dt class="text-slate-500">Net payout</dt><dd class="font-extrabold text-brand-950">{{ $order->netSettlementMoney()?->format() ?? '—' }}</dd></div>
            @endunless
            <div class="flex justify-between gap-4 border-b border-line pb-3"><dt class="text-slate-500">Payment received</dt><dd class="font-extrabold text-brand-950">{{ $order->paid_at?->toDayDateTimeString() ?? '—' }}</dd></div>
            <div class="flex justify-between gap-4 border-b border-line pb-3"><dt class="text-slate-500">Settlement confirmed</dt><dd class="font-extrabold text-brand-950">{{ $order->settled_at?->toDayDateTimeString() ?? 'Pending' }}</dd></div>
            @if($order->settlement?->payout_reference)
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Payout reference</dt><dd class="font-mono text-xs font-bold text-brand-950">{{ $order->settlement->payout_reference }}</dd></div>
            @endif
        </dl>

        <div class="mt-6 border-t border-line pt-5 text-[0.65rem] leading-relaxed text-slate-500">
            <p>This receipt reflects the server-verified status in NARA at the time it was generated. It is not a bank statement. NARA is a payment technology platform and does not provide banking services.</p>
            <p class="mt-2">{{ config('nara.brand.company') }} · {{ config('nara.brand.domain') }}</p>
        </div>
    </div>
</div>
@endsection
