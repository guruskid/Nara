@extends('layouts.app')

@section('title', 'Terms & conditions')
@section('description', 'The terms governing use of NARA payment collection services.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara max-w-4xl py-14 sm:py-16">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Legal</p>
        <h1 class="mt-3 text-4xl font-extrabold tracking-[-0.04em] text-brand-950">Terms &amp; conditions</h1>
        <p class="mt-3 text-sm text-slate-500">Version {{ config('nara.compliance.terms_version') }} · Effective {{ date('F Y') }}</p>
    </div>
</section>

<article class="container-nara max-w-4xl space-y-8 py-12 text-sm leading-relaxed text-slate-700">
    <section>
        <h2 class="text-lg font-extrabold text-brand-950">1. About these terms</h2>
        <p class="mt-2">These terms govern your use of NARA, a payment collection and settlement interface operated under the NARA brand. By creating a payment request, you agree to these terms, our Privacy Policy and our Refund Policy.</p>
        <p class="mt-2">NARA is a technology platform, not a bank, deposit-taking institution or licensed payment institution. Payment collection, currency conversion and payouts are performed by licensed third-party payment providers. NARA does not hold customer funds as a deposit and does not provide banking services.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">2. Eligibility</h2>
        <p class="mt-2">You must be at least 18 years old and legally able to enter into a contract. You must use a bank account that you are authorised to receive funds into. You may not create a payment request on behalf of another person without their authority.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">3. Payment requests</h2>
        <p class="mt-2">A payment request records the amount, collection currency, settlement currency, beneficiary details, commission and expiry. The temporary collection account and payment link are issued for that request only. You are responsible for sharing them accurately with your payer.</p>
        <p class="mt-2">You must not modify, obscure or misrepresent the amount, payment reference or status displayed by NARA. The request expires at the displayed time. A transfer that arrives after expiry is not discarded; it is recorded as an exception for review.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">4. Commission and charges</h2>
        <p class="mt-2">NARA commission is calculated from the active commission rule at the time the request is created and stored as a snapshot. Provider charges may also apply. The estimated payout is shown before creation. For cross-currency requests, the final naira amount depends on an executable provider quote; the final quoted and executed rates are recorded.</p>
        <p class="mt-2">NARA may update commission rules for future requests. Changes do not alter the pricing snapshot of an existing accepted request.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">5. Verification and settlement</h2>
        <p class="mt-2">Beneficiary bank details must be verified before a collection account is issued. NARA may delay, hold or review a payment where the amount, currency, reference or account does not match, where a late payment is received, where a provider reports an inconsistent status, or where compliance review is required.</p>
        <p class="mt-2">An order is marked settled only after the payout provider confirms success. If a payout fails or its status is unknown, NARA will investigate before retrying. NARA will never intentionally initiate a duplicate payout.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">6. USD collections and currency conversion</h2>
        <p class="mt-2">USD collections are available only where NARA’s payment provider has approved the corridor, account type and settlement arrangement. NARA does not create simulated USD accounts and does not guarantee USD availability. Exchange rates are not fixed by NARA and may expire. A quoted rate is not a promise of payout until the provider confirms execution.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">7. Prohibited use</h2>
        <p class="mt-2">You may not use NARA for fraud, money laundering, terrorist financing, sanctions evasion, unlawful gambling, unlicensed financial services, the sale of illegal goods or services, or any transaction that violates applicable law or a payment provider’s rules. NARA may suspend a request, request information, report suspicious activity or cooperate with authorities.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">8. Refunds and disputes</h2>
        <p class="mt-2">Refunds are subject to the provider’s capabilities and the state of the transaction. Refunds are not automatically available for every payment method. See our Refund Policy for the process.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">9. Availability and liability</h2>
        <p class="mt-2">The service is provided on an “as available” basis. NARA is not responsible for delays or failures caused by banks, payment providers, networks, incorrect details supplied by you or your payer, or events outside our reasonable control. To the maximum extent permitted by law, NARA’s liability is limited to the commission attributable to the affected request.</p>
    </section>

    <section>
        <h2 class="text-lg font-extrabold text-brand-950">10. Governing law</h2>
        <p class="mt-2">These terms are governed by the laws of the Federal Republic of Nigeria. Disputes are subject to the jurisdiction of the courts of Lagos State, unless applicable law requires otherwise.</p>
    </section>

    <div class="rounded-xl border border-line bg-white p-4 text-xs text-slate-500">
        This document is an operational template and must be reviewed by qualified Nigerian counsel before production launch. It does not constitute legal advice.
    </div>
</article>
@endsection
