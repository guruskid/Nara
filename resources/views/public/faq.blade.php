@extends('layouts.app')

@section('title', 'Frequently asked questions')
@section('description', 'Answers about NARA payment requests, settlement, fees, security and USD collections.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara py-16 sm:py-20">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">FAQ</p>
        <h1 class="mt-3 text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">Questions, answered.</h1>
        <p class="mt-5 max-w-2xl text-base text-slate-600">If you cannot find what you need, our team is one message away.</p>
    </div>
</section>

@php
$faqs = [
    ['Do I need a NARA account?', 'No. NARA is accountless by design. You create a payment request and receive a private management link. There is no password or wallet to maintain.'],
    ['What happens if the payer sends a different amount?', 'The payment is not automatically settled. NARA records the mismatch, keeps the funds secure and marks the order for review. Our team verifies the provider transaction before taking any action.'],
    ['Can I cancel a request?', 'Yes, while it is still unpaid. Once payment has been received, cancellation is restricted because the settlement process has already begun.'],
    ['What happens if a transfer arrives after expiry?', 'NARA does not discard late payments. If the provider still delivers the transfer, it is recorded as a late collection, the order is placed under review and an administrator reconciles it with the provider before any settlement or refund. No automatic payout is triggered for a late payment.'],
    ['How is my bank account protected?', 'Your account number is encrypted at rest and is never displayed publicly. The payer only sees the temporary collection account, not your personal bank details.'],
    ['How do USD collections work?', 'USD collections require an approved provider arrangement and supported corridor. When enabled, NARA receives USD, obtains an executable USD/NGN quote, converts and settles naira after commission.'],
    ['Are exchange rates fixed?', 'No. Rates come from the provider and can expire. NARA stores both the quoted and executed rate and never uses a hardcoded exchange rate.'],
    ['How long does settlement take?', 'It depends on the provider and banking rails. NARA initiates the payout automatically after verification. The order is marked settled only when the provider confirms success.'],
    ['What if a payout fails?', 'The order is not marked settled. The failure is recorded, the administrator is alerted, and a retry happens only after the provider confirms the previous attempt did not succeed.'],
    ['Is NARA a bank?', 'No. NARA is a payment technology platform. Collections, conversion and payouts are provided through licensed payment partners.'],
];
@endphp

@push('head')
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn (array $faq): array => [
                '@type' => 'Question',
                'name' => $faq[0],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $faq[1],
                ],
            ], $faqs),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
@endpush

<section class="py-14 sm:py-16">
    <div class="container-nara max-w-4xl space-y-3">
        @foreach($faqs as [$question, $answer])
            <details class="group card overflow-hidden p-0">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-4 text-sm font-extrabold text-brand-950">
                    {{ $question }}
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-900 transition group-open:rotate-45">
                        <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                    </span>
                </summary>
                <div class="border-t border-line px-5 py-4 text-sm leading-relaxed text-slate-600">{{ $answer }}</div>
            </details>
        @endforeach
    </div>
</section>

<section class="pb-16">
    <div class="container-nara rounded-2xl border border-line bg-white p-8 text-center">
        <h2 class="text-xl font-extrabold text-brand-950">Still need help?</h2>
        <p class="mt-2 text-sm text-slate-600">Send us a message and we will get back to you.</p>
        <a href="{{ route('contact') }}" class="btn btn-primary mt-5">Contact support</a>
    </div>
</section>
@endsection
