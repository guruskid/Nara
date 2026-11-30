@extends('layouts.app')

@section('title', 'Enter amount')
@section('content')
<div class="container-nara max-w-3xl py-10 sm:py-14">
    <x-wizard-progress :steps="[1 => 'Currency', 2 => 'Amount', 3 => 'Bank', 4 => 'Review']" :current="2" />

    <div class="mt-8 flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Step 2 of 4</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">How much do you want to receive?</h1>
            <p class="mt-2 text-sm text-slate-600">Enter the exact {{ $collectionCurrency->value }} amount you want your payer to send.</p>
        </div>
        <span class="badge badge-green">{{ $collectionCurrency->flag() }} {{ $collectionCurrency->value }}</span>
    </div>

    @include('partials.flashes')

    @include('partials.settlement-country')

    <form method="POST" action="{{ route('create.amount.store') }}" class="mt-7 space-y-6" x-data="{ submitting: false, openAmount: @js($isOpenAmount) }" @submit="submitting = true">
        @csrf
        <div class="card p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <label class="field-label" for="amount">Collection amount <span class="font-normal text-slate-400">(optional)</span></label>
                    <p class="text-[0.7rem] text-slate-500">Enter the exact amount or let your payer choose.</p>
                </div>
                <label class="flex items-center gap-2 rounded-lg bg-brand-50 px-3 py-2 text-[0.7rem] font-extrabold text-brand-900">
                    <input type="checkbox" x-model="openAmount" @change="if (openAmount) document.getElementById('amount').value = ''" class="rounded border-brand-200 text-brand-900 focus:ring-brand-600">
                    Payer chooses amount
                </label>
            </div>

            <div class="relative mt-4">
                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-2xl font-extrabold text-brand-900">{{ $collectionCurrency->symbol() }}</span>
                <input
                    id="amount"
                    name="amount"
                    inputmode="decimal"
                    autocomplete="off"
                    value="{{ old('amount', $amount) }}"
                    placeholder="0.00"
                    class="input h-16 pl-12 text-2xl font-extrabold tracking-tight disabled:bg-slate-50 disabled:text-slate-400 @error('amount') input-error @enderror"
                    :disabled="openAmount"
                    autofocus
                >
            </div>
            @error('amount')<p class="error">{{ $message }}</p>@enderror
            <p class="help" x-show="!openAmount">
                Minimum {{ \App\Support\Money::fromMinor($limits['min_minor'], $collectionCurrency)->format() }} ·
                Maximum {{ \App\Support\Money::fromMinor($limits['max_minor'], $collectionCurrency)->format() }} ·
                Up to {{ $collectionCurrency->precision() }} decimal places
            </p>
            <p class="help" x-show="openAmount" x-cloak>Your payer will choose the amount. Commission is calculated from the amount actually received and shown after payment.</p>

            <div class="mt-4 flex flex-wrap gap-2" x-show="!openAmount">
                @foreach([1000, 5000, 10000, 50000, 100000] as $quick)
                    @php $quickMinor = \App\Support\Money::fromDecimal((string) $quick, $collectionCurrency)->minor; @endphp
                    @if($quickMinor >= $limits['min_minor'] && $quickMinor <= $limits['max_minor'])
                        <button type="button" class="rounded-lg border border-line bg-canvas px-3 py-1.5 text-xs font-extrabold text-slate-600 hover:border-brand-600 hover:text-brand-900" @click="document.getElementById('amount').value = '{{ number_format($quick, $collectionCurrency->precision(), '.', '') }}'">
                            {{ $collectionCurrency->symbol() }}{{ number_format($quick) }}
                        </button>
                    @endif
                @endforeach
            </div>
        </div>

        @if($collectionCurrency !== \App\Enums\Currency::NGN)
            <div class="rounded-xl border border-brand-100 bg-brand-50 p-4">
                <p class="text-xs font-extrabold uppercase tracking-wider text-brand-900">Settlement: NGN</p>
                <p class="mt-1 text-sm text-brand-900/80">Your {{ $collectionCurrency->value }} collection settles in <strong>naira</strong>. The payout is calculated from an executable provider quote at settlement. Other settlement currencies will be added later.</p>
            </div>
        @endif

        <div class="card p-6">
            <label class="field-label" for="expiry_minutes">How long should this request stay open?</label>
            <select id="expiry_minutes" name="expiry_minutes" class="input @error('expiry_minutes') input-error @enderror">
                @foreach($expiryOptions as $minutes)
                    <option value="{{ $minutes }}" @selected((int) old('expiry_minutes', $defaultExpiry) === (int) $minutes)>{{ $minutes < 60 ? $minutes.' minutes' : ($minutes === 60 ? '1 hour' : ($minutes < 1440 ? intdiv($minutes, 60).' hours' : intdiv($minutes, 1440).' day(s)')) }}</option>
                @endforeach
            </select>
            @error('expiry_minutes')<p class="error">{{ $message }}</p>@enderror
            <p class="help">The temporary account and payment page close at the displayed expiry. A late transfer is never discarded; it is flagged for review.</p>
        </div>

        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
            <a href="{{ route('create.start', ['new' => 1]) }}" class="text-sm font-bold text-slate-500 hover:text-brand-900">← Change currency</a>
            <button type="submit" class="btn btn-primary h-12 px-8" :disabled="submitting">
                <span x-show="!submitting">Continue to bank details</span>
                <span x-show="submitting" x-cloak>Please wait…</span>
            </button>
        </div>
    </form>
</div>
@endsection
