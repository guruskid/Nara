@extends('layouts.app')

@section('title', 'How NARA works')
@section('description', 'Create a payment request, share a temporary account and receive automatic settlement. No account required.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara py-16 sm:py-20">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">How it works</p>
        <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-5xl">A payment link. A temporary account. Money in your bank.</h1>
        <p class="mt-5 max-w-2xl text-base leading-relaxed text-slate-600">NARA removes account creation from payment collection. You only need an amount, a verified bank account and the person paying you.</p>
        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
            <a href="{{ route('create.start') }}" class="btn btn-primary h-12 px-6">Create a payment request</a>
            <a href="{{ route('pricing') }}" class="btn btn-secondary h-12 px-6">See pricing</a>
        </div>
    </div>
</section>

<section class="py-16 sm:py-20">
    <div class="container-nara space-y-4">
        @foreach([
            ['1', 'Create the request', 'Choose naira, an African currency or USD. Enter an exact amount or let your payer choose, select your bank, verify the account through our provider, and choose how long the request stays open.'],
            ['2', 'Share the account', 'NARA generates a unique temporary virtual account and a secure payment page. Send the account number or link to your payer on WhatsApp, email or any channel you already use.'],
            ['3', 'We verify the payment', 'When the payer transfers the money, the provider sends a signed event to NARA. We verify the signature, currency, amount and account before recording the payment.'],
            ['4', 'Commission is applied', 'NARA deducts the commission agreed at creation. For cross-border orders, an executable conversion quote is obtained from the provider before the naira payout is calculated.'],
            ['5', 'You get settled', 'NARA initiates an idempotent payout to your verified bank account. The order is marked settled only after the provider confirms that the payout succeeded.'],
        ] as [$number, $title, $copy])
            <div class="grid gap-4 rounded-2xl border border-line bg-white p-6 sm:grid-cols-[4rem_1fr]">
                <div class="flex h-12 w-12 items-center justify-center rounded-xl bg-brand-900 text-sm font-extrabold text-white">{{ $number }}</div>
                <div>
                    <h2 class="text-lg font-extrabold text-brand-950">{{ $title }}</h2>
                    <p class="mt-2 max-w-3xl text-sm leading-relaxed text-slate-600">{{ $copy }}</p>
                </div>
            </div>
        @endforeach
    </div>
</section>

<section class="border-y border-line bg-white py-16">
    <div class="container-nara grid gap-8 lg:grid-cols-2">
        <div>
            <h2 class="text-2xl font-extrabold text-brand-950">What you need</h2>
            <ul class="mt-5 space-y-3 text-sm text-slate-600">
                <li class="flex gap-3"><span class="text-brand-600">✓</span> A Nigerian bank account that can receive naira</li>
                <li class="flex gap-3"><span class="text-brand-600">✓</span> The amount you want to collect</li>
                <li class="flex gap-3"><span class="text-brand-600">✓</span> An email address for your receipt and updates</li>
                <li class="flex gap-3"><span class="text-brand-600">✓</span> A payer who can make a bank transfer</li>
            </ul>
        </div>
        <div>
            <h2 class="text-2xl font-extrabold text-brand-950">What you never need</h2>
            <ul class="mt-5 space-y-3 text-sm text-slate-600">
                <li class="flex gap-3"><span class="text-brand-600">✕</span> A NARA login or password</li>
                <li class="flex gap-3"><span class="text-brand-600">✕</span> A wallet balance</li>
                <li class="flex gap-3"><span class="text-brand-600">✕</span> An app installation</li>
                <li class="flex gap-3"><span class="text-brand-600">✕</span> Sharing your bank password, PIN or OTP with anyone</li>
            </ul>
        </div>
    </div>
</section>

<section class="py-16">
    <div class="container-nara rounded-2xl bg-brand-900 px-6 py-10 text-center text-white sm:px-10">
        <h2 class="text-2xl font-extrabold">Ready to request your first payment?</h2>
        <p class="mx-auto mt-2 max-w-xl text-sm text-brand-100/80">It takes less than a minute. You will see the commission and expected payout before you create the request.</p>
        <a href="{{ route('create.start') }}" class="btn mt-6 bg-white text-brand-900 hover:bg-brand-50">Create payment request</a>
    </div>
</section>
@endsection
