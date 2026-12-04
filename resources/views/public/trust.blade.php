@extends('layouts.app')

@section('title', 'NARA Trust Center')
@section('description', 'How NARA verifies payments, protects settlement and handles exceptions.')

@section('content')
<section class="overflow-hidden bg-[#102a24] text-white">
    <div class="container-nara relative py-14 sm:py-18">
        <div class="pointer-events-none absolute -right-20 -top-24 h-64 w-64 rounded-full bg-[#b8e66b]/15 blur-3xl"></div>
        <div class="relative max-w-3xl"><p class="text-xs font-extrabold uppercase tracking-[0.16em] text-[#b8e66b]">NARA Trust Center</p><h1 class="mt-3 text-4xl font-extrabold tracking-[-0.05em] sm:text-5xl">Payments you can explain.</h1><p class="mt-5 max-w-2xl text-base leading-relaxed text-white/70">NARA is designed around verified provider events, transparent fees, protected settlement and recoverable payment exceptions.</p></div>
    </div>
</section>

<section class="py-10 sm:py-14"><div class="container-nara grid gap-4 md:grid-cols-2 lg:grid-cols-3">
    @foreach([
        ['Verified payment timeline', 'See when a payment was received, verified, held, refunded or settled. Browser redirects are never treated as proof of payment.'],
        ['Transparent money flow', 'Every payment separates gross collection, provider cost, NARA commission and beneficiary payout.'],
        ['Protected settlement', 'KYC, bank ownership, risk review and payout-destination controls run before beneficiary funds leave the system.'],
        ['Recoverable exceptions', 'Late, duplicate, mismatched and unmatched payments enter a recovery queue instead of being silently settled.'],
        ['Auditable operations', 'Provider events, ledger entries, approvals, holds and administrative actions are recorded for review.'],
        ['Privacy by design', 'Sensitive bank details, private tokens and identity documents are encrypted and role-restricted.'],
    ] as [$title, $copy])
        <div class="card p-5"><div class="flex h-9 w-9 items-center justify-center rounded-xl bg-brand-100 text-brand-800">✓</div><h2 class="mt-4 text-base font-extrabold text-brand-950">{{ $title }}</h2><p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $copy }}</p></div>
    @endforeach
</div></section>

<section class="border-y border-line bg-white py-10"><div class="container-nara grid gap-6 lg:grid-cols-2"><div><p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">When something goes wrong</p><h2 class="mt-2 text-2xl font-extrabold tracking-tight text-brand-950">No silent loss. No blind retry.</h2><p class="mt-3 text-sm leading-relaxed text-slate-600">Provider outages, delayed webhooks, late payments and unknown payout outcomes are held for evidence-based investigation. NARA does not mark money settled without provider confirmation.</p></div><div class="rounded-2xl bg-[#f3f8f0] p-5"><p class="text-sm font-extrabold text-brand-950">Useful links</p><div class="mt-3 grid gap-2 text-sm font-bold text-brand-900"><a href="{{ route('security') }}" class="hover:underline">Security controls →</a><a href="{{ route('status') }}" class="hover:underline">System status →</a><a href="{{ route('pricing') }}" class="hover:underline">Transparent pricing →</a><a href="{{ route('track') }}" class="hover:underline">Track a payment →</a></div></div></div></section>

<section class="py-10"><div class="container-nara"><x-notice title="Important limitation">NARA’s sandbox is test-only. Live provider capability, identity verification, sanctions screening and regulatory readiness depend on approved providers, credentials and external assurance.</x-notice></div></section>
@endsection
