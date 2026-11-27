@extends('layouts.app')

@section('title', 'Track a payment')
@if($searched)
    @section('robots', 'noindex,follow')
@endif
@section('description', 'Check the status of a NARA payment using the order reference or bank transaction ID.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara max-w-3xl py-12 sm:py-16">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Transaction lookup</p>
        <h1 class="mt-3 text-3xl font-extrabold tracking-[-0.04em] text-brand-950 sm:text-4xl">Track a payment.</h1>
        <p class="mt-3 text-sm leading-relaxed text-slate-600">Enter the NARA reference, provider reference or bank transaction ID. Only the payment status is shown; beneficiary bank details stay private.</p>

        <form method="GET" action="{{ route('track') }}" class="mt-6 flex flex-col gap-2 sm:flex-row">
            <input
                name="reference"
                value="{{ $reference }}"
                class="input h-12 flex-1 font-mono"
                placeholder="NARA reference, bank transaction ID or email"
                required
                autofocus
                maxlength="120"
            >
            <button type="submit" class="btn btn-primary h-12 px-6">Check status</button>
        </form>

        @if($searched && $order === null && (! $isEmail || $emailResults->isEmpty()))
            <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                <p class="font-extrabold">No payment request matched that {{ $isEmail ? 'email address' : 'reference' }}.</p>
                <p class="mt-1 leading-relaxed">{{ $isEmail ? 'Use the exact email entered when the payment request was created. Only transactions linked to that email are shown.' : 'Check that the full reference was copied correctly. Provider transaction IDs can take a moment to appear after the bank sends its notification. If the payment was made after the request expired, contact support with your bank receipt.' }}</p>
            </div>
        @endif
    </div>
</section>

@if($searched && $isEmail && $emailResults->isNotEmpty())
    <section class="py-8 sm:py-10">
        <div class="container-nara max-w-4xl">
            <div class="card overflow-hidden">
                <div class="border-b border-line px-5 py-4">
                    <h2 class="text-sm font-extrabold text-brand-950">Transactions for {{ $reference }}</h2>
                    <p class="mt-1 text-xs text-slate-500">{{ $emailResults->count() }} transaction(s) found. Only safe status information is shown.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="table-nara">
                        <thead><tr><th>Date</th><th>Reference</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @foreach($emailResults as $result)
                                <tr>
                                    <td class="text-xs text-slate-500">{{ $result->created_at->format('j M Y, g:ia') }}</td>
                                    <td class="font-mono text-[0.68rem] font-bold text-brand-950">{{ $result->public_reference }}</td>
                                    <td class="font-bold">{{ $result->isOpenAmount() && ! $result->paid_at ? 'Open amount' : $result->collectionMoney()->format() }}</td>
                                    <td><x-badge :tone="$result->status->badgeTone()" :label="$result->status->label()" /></td>
                                    <td><a href="{{ route('track', ['reference' => $result->public_reference]) }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">View status</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="mt-4 rounded-xl border border-line bg-white p-4 text-xs leading-relaxed text-slate-500">
                <p class="font-extrabold text-slate-700">Privacy</p>
                <p class="mt-1">Email lookup shows only transaction references, amounts and status. Beneficiary bank details, collection account numbers, commission and payout references are never displayed here.</p>
            </div>
        </div>
    </section>
@endif

@if($order)
    <section class="py-8 sm:py-10">
        <div class="container-nara max-w-3xl space-y-4">
            <div class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.14em] text-slate-500">Payment request</p>
                        <p class="mt-1 font-mono text-lg font-extrabold text-brand-950">{{ $order->public_reference }}</p>
                    </div>
                    <x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" />
                </div>
                <dl class="mt-4 grid gap-3 text-xs sm:grid-cols-3">
                    <div>
                        <dt class="text-slate-500">Amount requested</dt>
                        <dd class="mt-1 font-extrabold text-brand-950">{{ $order->isOpenAmount() ? 'Open amount' : $order->collectionMoney()->format() }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Payment received</dt>
                        <dd class="mt-1 font-extrabold text-brand-950">{{ $order->paid_at ? $order->collectionMoney()->format() : 'Not yet' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-500">Expiry</dt>
                        <dd class="mt-1 font-extrabold text-brand-950">{{ $order->payment_expires_at->format('j M Y, g:ia') }}</dd>
                    </div>
                </dl>
            </div>

            <x-order-tracker :tracking="$tracking" />

            <div class="rounded-xl border border-line bg-white p-4 text-xs leading-relaxed text-slate-500">
                <p class="font-extrabold text-slate-700">What this page does not show</p>
                <p class="mt-1">For privacy and security, this lookup never displays the recipient’s bank name, account number, commission, payout details or the temporary collection account. The recipient can use the private management link saved at creation; the payer should use the original payment link.</p>
                <p class="mt-2">Need help? <a href="{{ route('contact') }}" class="font-extrabold text-brand-900 underline">Contact support</a> with this reference and your bank receipt.</p>
            </div>
        </div>
    </section>
@endif
@endsection
