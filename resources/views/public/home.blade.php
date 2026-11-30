@extends('layouts.app')

@section('title', 'Accountless payment collection across Africa')
@section('description', 'Create a payment request, share a temporary account and receive automatic settlement in naira. Collect in NGN, African currencies or USD with no account required.')

@section('content')
<div class="container-nara pt-6">
    @include('partials.settlement-country')
</div>

<section class="relative overflow-hidden">
    <div class="pointer-events-none absolute inset-0 -z-10">
        <div class="absolute left-1/2 top-[-18rem] h-[34rem] w-[60rem] -translate-x-1/2 rounded-full bg-brand-100/60 blur-3xl"></div>
        <div class="absolute right-[-8rem] top-40 h-72 w-72 rounded-full bg-white/80 blur-2xl"></div>
    </div>

    <div class="container-nara grid items-center gap-14 py-16 sm:py-20 lg:grid-cols-[1.05fr_0.95fr] lg:py-24">
        <div>
            <div class="inline-flex items-center gap-2 rounded-full border border-brand-100 bg-white px-3 py-1.5 text-[0.7rem] font-extrabold uppercase tracking-[0.12em] text-brand-900 shadow-sm">
                <span class="h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                No account. No wallet. No app.
            </div>

            <h1 class="mt-6 max-w-2xl text-[2.55rem] font-extrabold leading-[1.04] tracking-[-0.04em] text-brand-950 sm:text-6xl">
                Request.<br>Receive.<br><span class="text-brand-600">Done.</span>
            </h1>

            <p class="mt-6 max-w-xl text-base leading-relaxed text-slate-600 sm:text-lg">
                Create a payment request, share a temporary account, and get paid automatically.
                Collect in naira or African currencies, with one clear commission and automatic settlement to your Nigerian bank.
            </p>

            <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('create.start') }}" class="btn btn-primary h-12 px-6 text-base">
                    Create a payment request
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-5-5 5 5-5 5"/></svg>
                </a>
                <a href="{{ route('how-it-works') }}" class="btn btn-secondary h-12 px-6 text-base">See how it works</a>
            </div>

            <form method="GET" action="{{ route('track') }}" class="mt-7 flex max-w-xl flex-col gap-2 sm:flex-row">
                <label class="sr-only" for="home-reference">Transaction ID or NARA reference</label>
                <input id="home-reference" name="reference" class="input h-11 flex-1 font-mono text-xs" placeholder="Already paid? Track by transaction ID" maxlength="120">
                <button type="submit" class="btn btn-secondary h-11 px-4 text-xs">Track</button>
            </form>

            <div class="mt-9 grid max-w-xl grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach([
                    ['No sign-up', 'Create in under a minute'],
                    ['Automatic', 'Commission & payout handled'],
                    ['Protected', 'Encrypted bank details'],
                ] as [$title, $sub])
                    <div class="flex items-start gap-2.5">
                        <span class="mt-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-brand-100 text-brand-900">
                            <svg viewBox="0 0 20 20" class="h-3 w-3" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        </span>
                        <div>
                            <p class="text-[0.78rem] font-extrabold text-brand-950">{{ $title }}</p>
                            <p class="text-[0.72rem] text-slate-500">{{ $sub }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="relative mx-auto w-full max-w-md">
            <div class="absolute -inset-4 -z-10 rotate-2 rounded-[2rem] border border-brand-100 bg-white/50"></div>
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-line bg-white px-5 py-4">
                    <x-logo class="scale-90 origin-left" />
                    <span class="badge badge-green">Awaiting payment</span>
                </div>

                <div class="bg-brand-900 px-5 py-6 text-white">
                    <p class="text-[0.65rem] font-bold uppercase tracking-[0.16em] text-brand-100/80">Payment request</p>
                    <p class="mt-2 text-4xl font-extrabold tracking-tight">₦100,000<span class="text-2xl text-brand-100/70">.00</span></p>
                    <p class="mt-1 text-xs text-brand-100/70">NARA-8K2M4Q1XZ · Expires in 58:12</p>
                </div>

                <div class="space-y-4 px-5 py-5">
                    <div class="rounded-xl border border-line bg-canvas p-4">
                        <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Transfer to</p>
                        <div class="mt-2 flex items-center justify-between gap-3">
                            <div>
                                <p class="text-sm font-extrabold text-brand-950">NARA partner bank</p>
                                <p class="mt-0.5 font-mono text-lg font-bold tracking-wider text-slate-800">•••• •••• 4821</p>
                            </div>
                            <span class="rounded-lg bg-brand-50 px-2.5 py-2 text-[0.65rem] font-extrabold text-brand-900">Copy</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="rounded-xl border border-line p-3">
                            <p class="font-bold text-slate-500">You receive</p>
                            <p class="mt-1 text-sm font-extrabold text-brand-950">₦99,000.00</p>
                        </div>
                        <div class="rounded-xl border border-line p-3">
                            <p class="font-bold text-slate-500">NARA fee</p>
                            <p class="mt-1 text-sm font-extrabold text-brand-950">₦1,000.00</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 rounded-xl bg-brand-50 px-3 py-2.5 text-[0.7rem] font-semibold text-brand-900">
                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.2c0 4.6 3.1 8.4 7.5 9.8 4.4-1.4 7.5-5.2 7.5-9.8V6L12 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/></svg>
                        Settlement is automatic after verification
                    </div>
                </div>
            </div>

            <div class="absolute -bottom-5 -left-4 hidden rounded-xl border border-line bg-white px-4 py-3 shadow-lg sm:block">
                <p class="text-[0.6rem] font-extrabold uppercase tracking-wider text-slate-500">Settlement</p>
                <p class="mt-1 flex items-center gap-1.5 text-xs font-extrabold text-brand-900">
                    <span class="h-1.5 w-1.5 rounded-full bg-brand-500"></span>
                    Sent to beneficiary
                </p>
            </div>
        </div>
    </div>
</section>

<section class="border-y border-line bg-white">
    <div class="container-nara grid gap-6 py-7 sm:grid-cols-3">
        @foreach([
            ['Works in your browser', 'No app install, no wallet and no customer account.'],
            ['One clear fee', 'Commission is shown before you create the request.'],
            ['Built for mobile', 'Fast, responsive and designed for Nigerian networks.'],
        ] as [$title, $copy])
            <div class="flex items-start gap-3">
                <span class="mt-0.5 h-2 w-2 shrink-0 rounded-full bg-brand-500"></span>
                <div>
                    <p class="text-sm font-extrabold text-brand-950">{{ $title }}</p>
                    <p class="mt-0.5 text-xs leading-relaxed text-slate-500">{{ $copy }}</p>
                </div>
            </div>
        @endforeach
    </div>
</section>

<section class="py-20 sm:py-24">
    <div class="container-nara">
        <div class="max-w-2xl">
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">How it works</p>
            <h2 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-brand-950 sm:text-4xl">Money in, without the friction.</h2>
            <p class="mt-4 text-base leading-relaxed text-slate-600">From request to settlement in three simple steps. NARA handles the account, the reconciliation and the transfer.</p>
        </div>

        <div class="mt-10 grid gap-4 md:grid-cols-3">
            @foreach([
                ['01', 'Create your request', 'Choose a currency, enter an amount or let your payer choose, verify your bank account and set an expiry.'],
                ['02', 'Share the account', 'NARA generates a temporary receiving account and a secure payment page. Send it to your payer.'],
                ['03', 'Receive automatically', 'When the payment is verified, NARA deducts commission and settles the balance to your bank.'],
            ] as [$number, $title, $copy])
                <div class="card p-6">
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-brand-50 text-xs font-extrabold text-brand-900">{{ $number }}</span>
                    <h3 class="mt-5 text-lg font-extrabold text-brand-950">{{ $title }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $copy }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="bg-brand-950 py-20 text-white sm:py-24">
    <div class="container-nara grid gap-12 lg:grid-cols-[1fr_1fr] lg:items-center">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-100/70">Built for real life</p>
            <h2 class="mt-3 max-w-lg text-3xl font-extrabold tracking-[-0.03em] sm:text-4xl">For the people who move money every day.</h2>
            <p class="mt-4 max-w-lg text-sm leading-relaxed text-brand-100/80">Freelancers, small businesses, creators, landlords, event vendors and anyone who needs to collect a specific amount without opening a merchant account.</p>

            <div class="mt-8 grid gap-3 sm:grid-cols-2">
                @foreach([
                    'Freelance and international clients',
                    'Invoices and one-off projects',
                    'Rent, deposits and school fees',
                    'Communities, events and group payments',
                ] as $item)
                    <div class="flex items-center gap-2.5 text-sm font-semibold text-brand-100">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-white/10">
                            <svg viewBox="0 0 20 20" class="h-3 w-3" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        </span>
                        {{ $item }}
                    </div>
                @endforeach
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-white/10 bg-white/[0.06] p-5">
                <div class="flex items-center gap-2 text-sm font-extrabold">
                    <span class="text-lg">🇳🇬</span> NGN collections
                </div>
                <p class="mt-3 text-2xl font-extrabold tracking-tight">₦ Naira</p>
                <p class="mt-2 text-xs leading-relaxed text-brand-100/70">Temporary Nigerian accounts, fixed or open amounts, verified beneficiary details and automatic naira settlement.</p>
                <a href="{{ route('ngn') }}" class="mt-4 inline-flex text-xs font-extrabold text-brand-100 underline-offset-4 hover:underline">Explore NGN →</a>
            </div>
            <div class="rounded-2xl border border-white/10 bg-white/[0.06] p-5">
                <div class="flex items-center gap-2 text-sm font-extrabold">
                    <span class="text-lg">🌍</span> African collections
                </div>
                <p class="mt-3 text-2xl font-extrabold tracking-tight">GHS · KES · ZAR · CFA</p>
                <p class="mt-2 text-xs leading-relaxed text-brand-100/70">Collect across supported African currencies and settle in naira at an executable provider rate.</p>
                <a href="{{ route('create.start') }}" class="mt-4 inline-flex text-xs font-extrabold text-brand-100 underline-offset-4 hover:underline">Choose a currency →</a>
            </div>
            <div class="sm:col-span-2 rounded-2xl border border-white/10 bg-white/[0.06] p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-extrabold">Transparent pricing</p>
                        <p class="mt-1 text-xs text-brand-100/70">Commission is agreed before the order is created. No hidden deductions.</p>
                    </div>
                    <a href="{{ route('pricing') }}" class="btn btn-soft btn-sm">View pricing</a>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="py-20 sm:py-24">
    <div class="container-nara">
        <div class="grid gap-10 lg:grid-cols-[0.9fr_1.1fr] lg:items-center">
            <div>
                <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Security first</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-brand-950 sm:text-4xl">Your money moves on verified rails.</h2>
                <p class="mt-4 text-sm leading-relaxed text-slate-600">NARA does not trust browser signals, screenshots or “I have sent it” messages. Every status change comes from a signed provider event and server-side verification.</p>
                <a href="{{ route('security') }}" class="mt-6 inline-flex text-sm font-extrabold text-brand-900 underline-offset-4 hover:underline">Read our security approach →</a>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                @foreach([
                    ['Verified webhooks', 'Signatures checked before any payment is recorded.'],
                    ['Encrypted details', 'Bank account numbers are encrypted at rest.'],
                    ['Idempotent payouts', 'A repeated event can never trigger a second payout.'],
                    ['Human review', 'Mismatches and late payments are escalated, not guessed.'],
                ] as [$title, $copy])
                    <div class="rounded-xl border border-line bg-white p-4">
                        <p class="text-sm font-extrabold text-brand-950">{{ $title }}</p>
                        <p class="mt-1.5 text-xs leading-relaxed text-slate-500">{{ $copy }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>

<section class="pb-20 sm:pb-24">
    <div class="container-nara">
        <div class="relative overflow-hidden rounded-[1.75rem] bg-brand-900 px-6 py-12 text-center text-white sm:px-12 sm:py-14">
            <div class="pointer-events-none absolute -right-20 -top-24 h-72 w-72 rounded-full bg-emerald-400/10 blur-2xl"></div>
            <div class="pointer-events-none absolute -bottom-28 -left-16 h-72 w-72 rounded-full bg-emerald-300/10 blur-2xl"></div>
            <p class="text-xs font-extrabold uppercase tracking-[0.18em] text-brand-100/70">Ready when you are</p>
            <h2 class="mx-auto mt-3 max-w-2xl text-3xl font-extrabold tracking-[-0.03em] sm:text-4xl">Create your first request in under a minute.</h2>
            <p class="mx-auto mt-4 max-w-xl text-sm leading-relaxed text-brand-100/80">No sign-up, no wallet, no app. Just an amount, a verified bank account and a payer.</p>
            <a href="{{ route('create.start') }}" class="btn mt-7 h-12 bg-white px-6 text-base text-brand-900 hover:bg-brand-50">Create payment request</a>
        </div>
    </div>
</section>
@endsection
