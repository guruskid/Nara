@extends('layouts.app')

@section('title', 'USD collections')
@section('description', 'Receive USD from international clients and settle in naira through approved payment corridors.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara grid gap-10 py-16 sm:py-20 lg:grid-cols-[1.1fr_0.9fr] lg:items-center">
        <div>
            <span class="badge {{ $usdEnabled ? 'badge-green' : 'badge-amber' }}">{{ $usdEnabled ? 'Enabled' : 'Approval required' }}</span>
            <h1 class="mt-5 text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">Get paid in dollars. Settle in naira.</h1>
            <p class="mt-5 max-w-2xl text-base leading-relaxed text-slate-600">For freelancers, exporters and remote teams, NARA is designed to collect USD through an approved provider account, obtain an executable FX quote, convert to naira and settle to your Nigerian bank.</p>

            @unless($usdEnabled)
                <div class="mt-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    <p class="font-extrabold">USD collections are not enabled on this deployment.</p>
                    <p class="mt-1 leading-relaxed">USD collecting requires a payment provider that explicitly supports NARA’s collection and settlement arrangement, including merchant approval and supported corridors. NARA does not create simulated dollar accounts. Contact us to discuss onboarding.</p>
                </div>
            @endunless

            <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                @if($usdEnabled)
                    <a href="{{ route('create.start') }}" class="btn btn-primary h-12 px-6">Create USD request</a>
                @else
                    <a href="{{ route('contact') }}" class="btn btn-primary h-12 px-6">Talk to us about USD</a>
                @endif
                <a href="{{ route('pricing') }}" class="btn btn-secondary h-12 px-6">View fees</a>
            </div>
        </div>

        <div class="card p-6">
            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">USD → NGN example</p>
            <div class="mt-4 space-y-3 text-sm">
                <div class="flex justify-between border-b border-line pb-3"><span class="text-slate-500">USD received</span><span class="font-extrabold">$200.00</span></div>
                <div class="flex justify-between border-b border-line pb-3"><span class="text-slate-500">Provider rate</span><span class="font-extrabold">Confirmed at execution</span></div>
                <div class="flex justify-between border-b border-line pb-3"><span class="text-slate-500">Conversion fee</span><span class="font-extrabold">From quote</span></div>
                <div class="flex justify-between border-b border-line pb-3"><span class="text-slate-500">NARA commission</span><span class="font-extrabold">1.5%</span></div>
                <div class="flex justify-between"><span class="text-slate-500">Payout</span><span class="font-extrabold text-brand-900">Provider-confirmed</span></div>
            </div>
            <p class="mt-5 text-[0.7rem] leading-relaxed text-slate-500">Illustrative only. NARA never hardcodes exchange rates. A payout is calculated only from a provider quote and recorded with the final executed rate.</p>
        </div>
    </div>
</section>

<section class="py-16">
    <div class="container-nara grid gap-4 md:grid-cols-3">
        @foreach([
            ['Approved corridors only', 'Collections are enabled only after the provider approves the corridor, account type and settlement arrangement. Unsupported operations return an explicit error.'],
            ['Executable quotes', 'Indicative market rates are not used. NARA requests an executable conversion quote and stores the quote reference, expiry, fees and final rate.'],
            ['Full audit trail', 'Every USD collection, quote, conversion and naira payout is recorded in separate ledgers for reconciliation.'],
        ] as [$title, $copy])
            <div class="card p-6">
                <h2 class="text-base font-extrabold text-brand-950">{{ $title }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $copy }}</p>
            </div>
        @endforeach
    </div>
</section>
@endsection
