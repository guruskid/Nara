@extends('layouts.app')

@section('title', 'Refund policy')
@section('description', 'How refunds and payment exceptions are handled at NARA.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara max-w-4xl py-14 sm:py-16">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Legal</p>
        <h1 class="mt-3 text-4xl font-extrabold tracking-[-0.04em] text-brand-950">Refund policy</h1>
        <p class="mt-3 text-sm text-slate-500">Version {{ config('nara.compliance.terms_version') }} · Effective {{ date('F Y') }}</p>
    </div>
</section>

<article class="container-nara max-w-4xl space-y-8 py-12 text-sm leading-relaxed text-slate-700">
    <section>
        <h2 class="text-lg font-extrabold text-brand-950">1. General position</h2>
        <p class="mt-2">A payment request is intended to be settled to the verified beneficiary. Refunds are not automatic and depend on the payment provider, the payment method, the transaction state and applicable law. NARA cannot refund money that has already been validly paid out to the beneficiary without the beneficiary’s cooperation.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">2. Before settlement</h2>
        <p class="mt-2">If a payment is under review, NARA may hold settlement while the transaction is investigated. A refund may be possible before payout if the provider supports refunds for that collection rail and the collection has been confirmed. Refund requests must be made through support using the NARA order reference.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">3. After settlement</h2>
        <p class="mt-2">Once funds have been successfully paid to the beneficiary’s verified bank account, the transaction is complete. NARA is not able to reverse a completed bank transfer unilaterally. Any recovery must be arranged with the beneficiary and their bank.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">4. Mismatched or duplicate payments</h2>
        <p class="mt-2">Overpayments, duplicate transfers, underpayments and late payments are recorded as exceptions. NARA will verify the provider data before deciding whether to refund, settle the correct amount, or request additional information. Provider fees and conversion costs already incurred may be deducted from a refund where permitted.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">5. Timeframes</h2>
        <p class="mt-2">Refund processing depends on the provider and the payer’s bank. NARA will communicate the provider reference and status. Refunds to bank transfers can take several business days to appear on the payer’s statement.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">6. How to request a refund</h2>
        <p class="mt-2">Email <a class="font-bold underline" href="mailto:{{ config('nara.brand.support_email') }}">{{ config('nara.brand.support_email') }}</a> with the NARA reference, the amount, the reason and any provider reference. Do not send card PINs, passwords or one-time codes. We may request identity and transaction evidence before acting.</p>
    </section>

    <div class="rounded-xl border border-line bg-white p-4 text-xs text-slate-500">
        This policy is an operational template and must be reviewed against provider rules and applicable Nigerian consumer protection requirements before production launch.
    </div>
</article>
@endsection
