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

<section class="py-16">
    <div class="container-nara grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
        <div class="card overflow-hidden">
            <div class="border-b border-line px-6 py-5">
                <h2 class="text-lg font-extrabold text-brand-950">Current commission rules</h2>
                <p class="mt-1 text-xs text-slate-500">Rules are configured by NARA administrators and locked into each order at creation.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="table-nara">
                    <thead>
                        <tr><th>Collection</th><th>Settlement</th><th>Type</th><th>Rate</th><th>Fixed</th><th>Min / max</th></tr>
                    </thead>
                    <tbody>
                        @forelse($rules as $rule)
                            <tr>
                                <td class="font-extrabold text-brand-950">{{ $rule->collection_currency?->value ?? 'Any' }}</td>
                                <td>{{ $rule->settlement_currency->value }}</td>
                                <td class="capitalize">{{ str_replace('_', ' ', $rule->type->value) }}</td>
                                <td class="font-extrabold">{{ rtrim(rtrim(number_format($rule->percentage_basis_points / 100, 2, '.', ''), '0'), '.') }}%</td>
                                <td>{{ \App\Support\Money::fromMinor($rule->fixed_amount_minor, $rule->settlement_currency)->format() }}</td>
                                <td class="text-xs text-slate-500">
                                    {{ \App\Support\Money::fromMinor($rule->min_commission_minor, $rule->settlement_currency)->format() }}
                                    @if($rule->max_commission_minor !== null)
                                        / {{ \App\Support\Money::fromMinor($rule->max_commission_minor, $rule->settlement_currency)->format() }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-slate-500">Commission rules are being configured.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-4">
            <div class="rounded-2xl bg-brand-900 p-6 text-white">
                <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-100/70">Example</p>
                <p class="mt-3 text-sm text-brand-100/80">₦100,000 NGN collection at 1%</p>
                <dl class="mt-4 space-y-2 text-sm">
                    <div class="flex justify-between border-b border-white/10 pb-2"><dt class="text-brand-100/70">Requested</dt><dd class="font-bold">₦100,000.00</dd></div>
                    <div class="flex justify-between border-b border-white/10 pb-2"><dt class="text-brand-100/70">NARA commission</dt><dd class="font-bold">₦1,000.00</dd></div>
                    <div class="flex justify-between"><dt class="text-brand-100/70">You receive</dt><dd class="font-extrabold">₦99,000.00</dd></div>
                </dl>
                <p class="mt-4 text-[0.65rem] leading-relaxed text-brand-100/60">Actual values are calculated from the active rule and any provider charges. Cross-border payouts depend on an executable provider quote.</p>
            </div>
            <x-notice title="Commission is locked at creation">
                If an administrator changes a commission rule later, existing orders keep the pricing snapshot they were created with.
            </x-notice>
        </div>
    </div>
</section>
@endsection
