@extends('layouts.app')

@section('title', 'Privacy policy')
@section('description', 'How NARA collects, uses, stores and protects personal information.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara max-w-4xl py-14 sm:py-16">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Legal</p>
        <h1 class="mt-3 text-4xl font-extrabold tracking-[-0.04em] text-brand-950">Privacy policy</h1>
        <p class="mt-3 text-sm text-slate-500">Version {{ config('nara.compliance.terms_version') }} · Effective {{ date('F Y') }}</p>
    </div>
</section>

<article class="container-nara max-w-4xl space-y-8 py-12 text-sm leading-relaxed text-slate-700">
    <section>
        <h2 class="text-lg font-extrabold text-brand-950">1. Who we are</h2>
        <p class="mt-2">NARA operates the payment collection interface at {{ config('nara.brand.domain') }}. We process personal data as a controller for account and payment-request information, and together with licensed payment providers for transaction processing. Contact: <a class="font-bold underline" href="mailto:{{ config('nara.brand.support_email') }}">{{ config('nara.brand.support_email') }}</a>.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">2. Information we collect</h2>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            <li><strong>Order information:</strong> amount, currencies, reference, expiry, commission and status.</li>
            <li><strong>Beneficiary details:</strong> bank name, bank code, account number and verified account name.</li>
            <li><strong>Contact details:</strong> your name, email address, optional phone number and message.</li>
            <li><strong>Technical data:</strong> IP address, user agent, timestamps and security logs.</li>
            <li><strong>Provider data:</strong> transaction references, payout statuses, conversion quotes and webhook payloads.</li>
        </ul>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">3. Why we use it</h2>
        <p class="mt-2">We use personal data to create and operate payment requests, verify bank accounts, collect and reconcile payments, apply commission, convert currency, pay beneficiaries, prevent fraud and money laundering, meet legal and provider obligations, provide support and maintain audit records.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">4. Sharing</h2>
        <p class="mt-2">We share only what is necessary with payment providers, banks, identity and sanctions screening providers where required, infrastructure providers, professional advisers, regulators and law enforcement where legally required. We do not sell personal data. Provider processing is governed by their own terms and privacy policies.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">5. Security and retention</h2>
        <p class="mt-2">Bank account numbers and creator contact details are encrypted at rest. Access is role-restricted and audited. We retain transaction, ledger and audit records for the period required by applicable financial, tax, anti-money-laundering and provider rules, and to resolve disputes. Data that is no longer required is deleted or anonymised.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">6. Your rights</h2>
        <p class="mt-2">Subject to applicable law, you may request access, correction, deletion, restriction or portability of your personal data, or object to certain processing. Because NARA is accountless, we may need enough information to locate your records, such as the order reference or the email used at creation. We may retain records where the law requires it.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">7. Cookies and sessions</h2>
        <p class="mt-2">NARA uses a server-side session cookie to protect forms, prevent cross-site request forgery and remember your in-progress payment request. We do not use advertising cookies. You can clear cookies in your browser, but the in-progress request will be lost.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">8. International transfers</h2>
        <p class="mt-2">Some providers or infrastructure suppliers may process data outside Nigeria. Where required, we rely on appropriate safeguards and contractual protections. USD collection is only enabled for approved corridors and providers.</p>
    </section>

    <div class="rounded-xl border border-line bg-white p-4 text-xs text-slate-500">
        This document is an operational template and must be reviewed against the Nigeria Data Protection Act and provider requirements before production launch. It does not constitute legal advice.
    </div>
</article>
@endsection
