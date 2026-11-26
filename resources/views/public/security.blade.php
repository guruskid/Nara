@extends('layouts.app')

@section('title', 'Security at NARA')
@section('description', 'How NARA protects payment requests, bank details, webhooks and payouts.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara py-16 sm:py-20">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Security</p>
        <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">Financial correctness is the feature.</h1>
        <p class="mt-5 max-w-2xl text-base leading-relaxed text-slate-600">NARA is built around verified provider events, decimal-safe money arithmetic, encrypted personal data and idempotent financial operations.</p>
    </div>
</section>

<section class="py-16">
    <div class="container-nara grid gap-4 md:grid-cols-2">
        @foreach([
            ['Signed webhooks only', 'Provider webhook signatures are verified against the raw request body before NARA records anything. Invalid signatures are rejected and logged.'],
            ['No client-trusted payment status', 'The payment page polls the server. Browser-side “success” is never accepted as proof of payment.'],
            ['Idempotent settlement', 'A repeated webhook cannot create a second collection or payout. Unique idempotency keys and row locks protect critical financial paths.'],
            ['Encrypted beneficiary data', 'Account numbers and creator contact details are encrypted at rest using application-level encryption. Public pages never reveal beneficiary account details.'],
            ['Payout verification', 'An order is not marked settled until the provider confirms the payout. Unknown payout states are queried before any retry.'],
            ['Audit trail', 'Administrative actions, order events, provider transactions and every ledger movement are retained for reconciliation and review.'],
            ['Least privilege', 'Administrator roles separate settings management, financial actions and read-only access. MFA is enforced for admin access.'],
            ['Rate limiting', 'Order creation, bank lookups, status polling, webhooks and admin login are rate limited independently.'],
        ] as [$title, $copy])
            <div class="card p-6">
                <h2 class="text-base font-extrabold text-brand-950">{{ $title }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $copy }}</p>
            </div>
        @endforeach
    </div>
</section>

<section class="pb-16">
    <div class="container-nara">
        <x-notice title="Report a security concern">
            If you believe you have found a vulnerability, email <a class="font-bold underline" href="mailto:{{ config('nara.brand.support_email') }}">{{ config('nara.brand.support_email') }}</a> with enough detail to reproduce the issue. Do not test against real customer funds or third-party accounts.
        </x-notice>
    </div>
</section>
@endsection
