@extends('layouts.app')

@section('title', 'Review payment request')
@section('content')
<div class="container-nara max-w-3xl py-10 sm:py-14">
    <x-wizard-progress :steps="[1 => 'Currency', 2 => 'Amount', 3 => 'Bank', 4 => 'Review']" :current="4" />

    <div class="mt-8">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Step 4 of 4</p>
        <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Review your request</h1>
        <p class="mt-2 text-sm text-slate-600">Check the account and settlement amounts. Commission is locked in when you create the request.</p>
    </div>

    @include('partials.flashes')

    @include('partials.settlement-country')

    <div class="mt-7 grid gap-4">
        <div class="card overflow-hidden">
            <div class="border-b border-line px-6 py-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">You are requesting</p>
                        <p class="mt-1 text-3xl font-extrabold tracking-tight text-brand-950">{{ $isOpenAmount ? 'Open amount' : $amount->format() }}</p>
                        @if($isOpenAmount)<p class="mt-1 text-xs text-slate-500">Your payer chooses the amount.</p>@endif
                    </div>
                    <span class="badge badge-green">{{ $collectionCurrency->flag() }} {{ $collectionCurrency->value }}</span>
                </div>
            </div>

            <dl class="divide-y divide-line px-6 text-sm">
                <div class="flex items-start justify-between gap-4 py-4">
                    <dt class="text-slate-500">Settlement to</dt>
                    <dd class="text-right">
                        <p class="font-extrabold text-brand-950">{{ $draft['account_name'] }}</p>
                        <p class="mt-0.5 text-xs text-slate-500">{{ $draft['bank_name'] }} · {{ '••••'.substr((string) $draft['account_number'], -4) }}</p>
                        <span class="mt-1 inline-flex items-center gap-1 text-[0.65rem] font-extrabold uppercase tracking-wide text-brand-700">
                            <svg viewBox="0 0 20 20" class="h-3 w-3" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                            Bank account verified
                        </span>
                    </dd>
                </div>

                @if($estimate->rate)
                    <div class="flex items-center justify-between gap-4 py-4">
                        <dt class="text-slate-500">Provider rate ({{ $collectionCurrency->value }} → NGN)</dt>
                        <dd class="font-extrabold text-brand-950">₦{{ number_format((float) $estimate->rate, 2) }} / $1</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4 py-4">
                        <dt class="text-slate-500">Converted gross</dt>
                        <dd class="font-extrabold text-brand-950">{{ $estimate->gross->format() }}</dd>
                    </div>
                @endif

                <div class="flex items-center justify-between gap-4 py-4">
                    <dt class="text-slate-500">NARA commission</dt>
                    <dd class="font-extrabold text-brand-950">{{ $isOpenAmount ? 'Calculated from amount received' : $estimate->commission()->format() }}</dd>
                </div>

                @if($estimate->providerFee()->isPositive())
                    <div class="flex items-center justify-between gap-4 py-4">
                        <dt class="text-slate-500">Provider / conversion fee</dt>
                        <dd class="font-extrabold text-brand-950">{{ $isOpenAmount ? 'From provider quote at settlement' : $estimate->providerFee()->format() }}</dd>
                    </div>
                @endif

                <div class="flex items-center justify-between gap-4 py-4">
                    <dt class="font-extrabold text-brand-950">Estimated payout</dt>
                    <dd class="text-xl font-extrabold text-brand-900">{{ $isOpenAmount ? 'Calculated after payment' : $estimate->net->format() }}</dd>
                </div>

                <div class="flex items-center justify-between gap-4 py-4">
                    <dt class="text-slate-500">Request expires</dt>
                    <dd class="font-extrabold text-brand-950">In {{ $expiryLabel }}</dd>
                </div>
            </dl>
        </div>

        @if($estimate->quote?->expires_at)
            <div class="rounded-xl border border-brand-100 bg-brand-50 p-4" x-data="countdown(@js($estimate->quote->expires_at->toIso8601String()))" x-init="init()">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <p class="font-extrabold text-brand-900">FX quote locked for this review</p>
                    <p class="font-mono font-bold text-brand-950" x-text="remaining">—</p>
                </div>
                <p class="mt-1 text-[0.68rem] leading-relaxed text-brand-900/70">If the quote expires before settlement, NARA obtains a fresh executable quote. The final quoted and executed rates are stored on the order.</p>
            </div>
        @endif

        @if($collectionCurrency !== \App\Enums\Currency::NGN)
            <x-notice title="Cross-border payout is quote-based">
                The naira payout is calculated from an executable provider quote at settlement. NARA stores the quoted rate, executed rate and all fees. If the quote expires, a fresh executable quote is obtained.
            </x-notice>
        @endif

        @if($isOpenAmount)
            <x-notice title="Open amount request">
                No fixed amount is locked into this request. Once the payer transfers, NARA records the amount received, applies the same commission rule and calculates the naira payout after conversion where applicable.
            </x-notice>
        @endif

        <form method="POST" action="{{ route('orders.store') }}" class="card p-6" x-data="{ submitting: false }" @submit="submitting = true">
            @csrf
            <label class="flex items-start gap-3 text-xs leading-relaxed text-slate-600">
                <input type="checkbox" name="terms_accepted" value="1" class="mt-0.5 h-4 w-4 rounded border-line text-brand-900 focus:ring-brand-600" required>
                <span>I confirm that I am authorised to receive funds into this bank account and I agree to the <a href="{{ route('terms') }}" target="_blank" class="font-extrabold text-brand-900 underline">Terms &amp; Conditions</a>, <a href="{{ route('privacy') }}" target="_blank" class="font-extrabold text-brand-900 underline">Privacy Policy</a> and <a href="{{ route('refunds') }}" target="_blank" class="font-extrabold text-brand-900 underline">Refund Policy</a>.</span>
            </label>
            @error('terms_accepted')<p class="error">{{ $message }}</p>@enderror
            @error('order')<p class="error mt-3">{{ $message }}</p>@enderror

            <div class="mt-5 space-y-4">
                <x-turnstile />

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-wrap gap-4"><a href="{{ route('create.beneficiary') }}" class="text-sm font-bold text-slate-500 hover:text-brand-900">← Change bank details</a><a href="{{ route('create.amount') }}" class="text-sm font-bold text-slate-500 hover:text-brand-900">Change amount</a></div>
                    <button type="submit" class="btn btn-primary h-12 px-8" :disabled="submitting">
                        <span x-show="!submitting">Create payment request</span>
                        <span x-show="submitting" x-cloak>Creating…</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
