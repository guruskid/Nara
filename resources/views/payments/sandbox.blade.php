@extends('layouts.app')

@section('title', 'Sandbox simulator')
@section('content')
<div class="container-nara max-w-2xl py-10">
    <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        <p class="font-extrabold">Development sandbox — no real money.</p>
        <p class="mt-1 leading-relaxed">This tool creates a signed test provider event for the NARA sandbox. It is disabled in production and never touches a real bank account.</p>
    </div>

    @if(session('sandbox_result'))
        <x-alert :message="session('sandbox_result')" class="mt-4" />
    @endif

    <div class="card mt-5 p-5">
        <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Order</p>
        <p class="mt-1 font-mono text-sm font-bold">{{ $order->public_reference }}</p>
        <p class="mt-3 text-2xl font-extrabold text-brand-950">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</p>
        <p class="mt-1 text-xs text-slate-500">{{ $order->status->label() }} · {{ $order->collection_currency->value }}</p>

        <form method="POST" action="{{ route('sandbox.pay', ['token' => $publicToken]) }}" class="mt-5 space-y-3">
            @csrf
            @if($order->isOpenAmount())
                <div>
                    <label class="field-label" for="amount">Sandbox amount ({{ $order->collection_currency->value }})</label>
                    <input class="input" id="amount" name="amount" inputmode="decimal" value="{{ old('amount', $order->collection_currency->value === 'NGN' ? '10000.00' : '100.00') }}" required>
                    @error('amount')<p class="error">{{ $message }}</p>@enderror
                </div>
            @endif
            <button type="submit" class="btn btn-primary w-full">Simulate successful payment</button>
        </form>

        <p class="mt-4 text-xs leading-relaxed text-slate-500">Processing runs through the queue. Run <code class="rounded bg-slate-100 px-1 py-0.5">php artisan queue:work --queue=default,webhooks,settlements,payouts,notifications</code> to see the full payment → conversion → payout flow.</p>
    </div>

    <a href="{{ route('pay.show', ['token' => $publicToken]) }}" class="mt-5 inline-flex text-sm font-bold text-brand-900 hover:underline">← Back to payment page</a>
</div>
@endsection
