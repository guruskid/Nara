@extends('layouts.app')

@section('title', 'NGN collections')
@section('description', 'Create temporary Nigerian virtual accounts and receive automatic naira settlement without a merchant account.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara grid gap-10 py-16 sm:py-20 lg:grid-cols-[1.1fr_0.9fr] lg:items-center">
        <div>
            <span class="badge badge-green">Live rail</span>
            <h1 class="mt-5 text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">Naira collections, without a merchant account.</h1>
            <p class="mt-5 max-w-2xl text-base leading-relaxed text-slate-600">Generate a temporary Nigerian account for a specific amount, or let your payer choose, share it, and receive the net settlement in your verified bank account.</p>
            <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('create.start') }}" class="btn btn-primary h-12 px-6">Collect in NGN</a>
                <a href="{{ route('pricing') }}" class="btn btn-secondary h-12 px-6">View fees</a>
            </div>
        </div>
        <div class="card p-6">
            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">NGN collection limits</p>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex items-center justify-between gap-4 border-b border-line pb-3">
                    <dt class="text-slate-500">Minimum</dt>
                    <dd class="font-extrabold text-brand-950">{{ \App\Support\Money::fromMinor($limits['min_minor'], \App\Enums\Currency::NGN)->format() }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 border-b border-line pb-3">
                    <dt class="text-slate-500">Maximum</dt>
                    <dd class="font-extrabold text-brand-950">{{ \App\Support\Money::fromMinor($limits['max_minor'], \App\Enums\Currency::NGN)->format() }}</dd>
                </div>
                <div class="flex items-center justify-between gap-4 border-b border-line pb-3">
                    <dt class="text-slate-500">Account expiry</dt>
                    <dd class="font-extrabold text-brand-950">From 15 minutes</dd>
                </div>
                <div class="flex items-center justify-between gap-4">
                    <dt class="text-slate-500">Settlement</dt>
                    <dd class="font-extrabold text-brand-950">Automatic NGN</dd>
                </div>
            </dl>
        </div>
    </div>
</section>

<section class="py-16 sm:py-20">
    <div class="container-nara grid gap-4 md:grid-cols-3">
        @foreach([
            ['Fixed or open amounts', 'Set an exact amount or let your payer choose. Fixed requests reconcile the exact amount; open requests record whatever was received and calculate commission from it.'],
            ['Verified beneficiaries', 'Your bank account must resolve through our provider before a collection account is issued. This prevents payouts to mistyped accounts.'],
            ['Provider-aware expiry', 'Where a provider cannot expire an account automatically, NARA closes the order at the displayed time and flags any late transfer for review.'],
        ] as [$title, $copy])
            <div class="card p-6">
                <h2 class="text-base font-extrabold text-brand-950">{{ $title }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $copy }}</p>
            </div>
        @endforeach
    </div>
</section>

<section class="border-y border-line bg-white py-16">
    <div class="container-nara">
        <h2 class="text-2xl font-extrabold text-brand-950">How the naira flow works</h2>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach([
                ['Create', 'Enter the amount and verified bank details.'],
                ['Share', 'Send the temporary account to your payer.'],
                ['Verify', 'NARA checks the signed provider event and exact amount.'],
                ['Settle', 'Commission is deducted and the balance is paid out.'],
            ] as [$title, $copy])
                <div class="rounded-xl border border-line p-4">
                    <p class="text-xs font-extrabold uppercase tracking-wider text-brand-600">{{ $title }}</p>
                    <p class="mt-2 text-sm text-slate-600">{{ $copy }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="py-16">
    <div class="container-nara rounded-2xl bg-brand-900 px-6 py-10 text-center text-white sm:px-10">
        <h2 class="text-2xl font-extrabold">Collect naira the simple way.</h2>
        <p class="mx-auto mt-2 max-w-xl text-sm text-brand-100/80">Create a temporary account and share it in under a minute.</p>
        <a href="{{ route('create.start') }}" class="btn mt-6 bg-white text-brand-900 hover:bg-brand-50">Create NGN request</a>
    </div>
</section>
@endsection
