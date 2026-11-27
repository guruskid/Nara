@extends('layouts.coming-soon')

@section('title', 'Coming soon · NARA')
@section('description', 'NARA is preparing accountless payment collection and automatic settlement.')

@section('content')
<div class="grid items-center gap-10 lg:grid-cols-[1.05fr_0.95fr] lg:gap-16">
    <div>
        <div class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.06] px-3 py-1.5 text-[0.65rem] font-extrabold uppercase tracking-[0.14em] text-brand-100">
            <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span>
            Opening soon
        </div>
        <h1 class="mt-5 max-w-xl text-4xl font-extrabold tracking-[-0.04em] sm:text-6xl">Money in.<br><span class="text-brand-200">Without the friction.</span></h1>
        <p class="mt-5 max-w-xl text-base leading-relaxed text-brand-100/75">NARA lets anyone create a payment request, share a temporary account and receive automatic settlement. No registration, no wallet, no app.</p>
        <p class="mt-3 max-w-xl text-sm leading-relaxed text-brand-100/55">We are preparing a limited launch for businesses that need simpler payment collection.</p>

        <div class="mt-8 grid max-w-lg grid-cols-1 gap-3 text-xs sm:grid-cols-3">
            @foreach([['No account', 'Recipients never register'], ['Automatic', 'Commission & payout handled'], ['Africa-first', 'NGN settlement today']] as [$title, $copy])
                <div class="rounded-xl border border-white/10 bg-white/[0.05] p-3">
                    <p class="font-extrabold text-white">{{ $title }}</p>
                    <p class="mt-1 text-[0.65rem] leading-relaxed text-brand-100/60">{{ $copy }}</p>
                </div>
            @endforeach
        </div>
    </div>

    <div class="rounded-2xl border border-white/15 bg-white p-6 text-ink shadow-2xl sm:p-8">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Launch update</p>
        <h2 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">NARA is almost ready</h2>
        <p class="mt-2 text-xs leading-relaxed text-slate-500">Accountless collection, verified bank settlement, multi-currency conversion and an API for developers are being prepared for launch.</p>

        <div class="mt-5 space-y-2.5">
            @foreach([
                'Temporary receiving accounts',
                'Automatic commission and payout',
                'NGN settlement today; more currencies later',
                'Developer API and sandbox',
            ] as $item)
                <div class="flex items-center gap-2.5 rounded-lg border border-line px-3 py-2.5 text-xs font-semibold text-slate-700">
                    <span class="flex h-4 w-4 items-center justify-center rounded-full bg-brand-100 text-brand-900">
                        <svg viewBox="0 0 20 20" class="h-2.5 w-2.5" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                    </span>
                    {{ $item }}
                </div>
            @endforeach
        </div>

        <div class="mt-5 rounded-xl bg-canvas p-4">
            <p class="text-xs font-extrabold text-brand-950">More details soon</p>
            <p class="mt-1 text-[0.68rem] leading-relaxed text-slate-500">Product updates, supported corridors and launch availability will be shared here.</p>
        </div>
    </div>
</div>
@endsection
