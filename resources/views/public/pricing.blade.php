@extends('layouts.app')

@section('title', 'Pricing')
@section('description', 'Simple, transparent NARA commission. No hidden deductions.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara py-16 sm:py-20">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Pricing</p>
        <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">One clear commission. Shown before you create.</h1>
        <p class="mt-5 max-w-2xl text-base leading-relaxed text-slate-600">NARA charges a commission on the converted settlement amount. Provider charges are passed through transparently where applicable. No subscription, no wallet fee, no surprise deduction.</p>
    </div>
</section>

<section class="py-12 sm:py-16">
    <div class="container-nara">
        @if($currencies->isEmpty())
            <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">Pricing is temporarily unavailable because no collection currency is enabled.</div>
        @else
            <div x-data="pricingCalculator(@js(route('pricing.estimate')), @js($currencies->map(fn ($currency) => ['code' => $currency->value, 'label' => $currency->label(), 'symbol' => $currency->symbol(), 'precision' => $currency->precision()])->values()), @js($currencies->first()->value))" class="grid gap-4 lg:grid-cols-[0.9fr_1.1fr]">
                <div class="card p-6">
                    <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Live pricing calculator</p>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">See what you receive</h2>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">Enter an amount and choose the currency your payer will send. Cross-border amounts use a live provider quote, not a hardcoded rate.</p>

                    <div class="mt-5 space-y-4">
                        <div>
                            <label class="field-label" for="calc-currency">Collection currency</label>
                            <select id="calc-currency" class="input" x-model="currency" @change="calculate()">
                                @foreach($currencies as $currency)
                                    <option value="{{ $currency->value }}">{{ $currency->flag() }} {{ $currency->value }} · {{ $currency->country() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="field-label" for="calc-amount">Amount</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-lg font-extrabold text-brand-900" x-text="currencySymbol()"></span>
                                <input id="calc-amount" class="input h-14 pl-10 text-xl font-extrabold" inputmode="decimal" x-model="amount" @input="schedule()" placeholder="0.00">
                            </div>
                            <p class="help">Settlement currency: NGN. Provider charges and commission are deducted from the converted gross.</p>
                        </div>
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <div class="bg-brand-900 p-6 text-white">
                        <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.16em] text-brand-100/70">Estimated settlement</p>
                        <p class="mt-2 text-4xl font-extrabold tracking-tight" x-text="result ? result.net_formatted : '—'">—</p>
                        <p class="mt-1 text-xs text-brand-100/70" x-show="result" x-cloak>
                            <span x-text="result?.collection_currency"></span> → <span x-text="result?.settlement_currency"></span>
                            <span x-show="result?.sandbox" class="ml-2 rounded bg-white/10 px-1.5 py-0.5 text-[0.6rem] font-extrabold uppercase tracking-wide">Sandbox rates</span>
                        </p>
                    </div>
                    <div class="p-6">
                        <div x-show="loading" x-cloak class="text-xs font-bold text-slate-500">Fetching live quote…</div>
                        <div x-show="!loading && error" x-cloak class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs font-semibold text-red-700" x-text="error"></div>

                        <dl x-show="result" x-cloak class="space-y-3 text-xs">
                            <div class="flex justify-between gap-3 border-b border-line pb-2" x-show="result?.rate" x-cloak><dt class="text-slate-500">Provider rate</dt><dd class="font-extrabold text-brand-950" x-text="result?.rate_label"></dd></div>
                            <div class="flex justify-between gap-3 border-b border-line pb-2"><dt class="text-slate-500">Requested</dt><dd class="font-extrabold text-brand-950" x-text="result?.amount_formatted"></dd></div>
                            <div class="flex justify-between gap-3 border-b border-line pb-2" x-show="result?.rate" x-cloak><dt class="text-slate-500">Converted gross</dt><dd class="font-extrabold text-brand-950" x-text="result?.gross_formatted"></dd></div>
                            <div class="flex justify-between gap-3 border-b border-line pb-2"><dt class="text-slate-500">NARA commission</dt><dd class="font-extrabold text-brand-950" x-text="result?.commission_formatted"></dd></div>
                            <div class="flex justify-between gap-3 border-b border-line pb-2"><dt class="text-slate-500">Provider / conversion fee</dt><dd class="font-extrabold text-brand-950" x-text="result?.provider_fee_formatted"></dd></div>
                            <div class="flex justify-between gap-3 pt-1"><dt class="font-extrabold text-brand-950">You receive</dt><dd class="text-lg font-extrabold text-brand-900" x-text="result?.net_formatted"></dd></div>
                        </dl>

                        <p class="mt-4 text-[0.65rem] leading-relaxed text-slate-500">This is an estimate. A fixed-amount order locks its commission snapshot at creation. Cross-border payouts use an executable provider quote at settlement; if the quote expires, a fresh quote is obtained. Sandbox rates are test-only.</p>
                        <p class="mt-2 text-[0.65rem] font-semibold text-slate-500" x-show="result" x-cloak>Quote obtained <span x-text="result?.quoted_at ? new Date(result.quoted_at).toLocaleTimeString() : ''"></span> from <span x-text="result?.provider"></span>.</p>
                    </div>
                </div>
            </div>

            <div class="mt-5">
                <x-notice title="Commission is locked at creation">
                    The calculator gives an estimate. When a payment request is created, NARA stores the commission rate, fees and pricing snapshot on that order. Later administrator changes never alter an existing order.
                </x-notice>
            </div>
        @endif
    </div>
</section>
@endsection
