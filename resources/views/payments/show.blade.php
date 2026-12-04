@extends('layouts.app')

@section('title', ($order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format()).' to '.$order->creator_name)
@section('description', 'Secure NARA payment page.')

@section('content')
@php $tracking = \App\Support\OrderTracker::for($order); $brand = $order->apiClient?->organisation; @endphp
<div class="min-h-[calc(100vh-4rem)] bg-canvas py-8 sm:py-12" x-data="paymentStatus(@js(route('api.payments.status', ['token' => $publicToken])), @js($order->status->value))">
    <div class="mx-auto w-full max-w-lg px-4">
        <div class="mb-5 flex items-center justify-between">
            <x-logo />
            <span class="inline-flex items-center gap-1.5 rounded-full border border-line bg-white px-3 py-1.5 text-[0.65rem] font-extrabold uppercase tracking-wide text-slate-600">
                <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 text-brand-700" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3 4.5 6v5.2c0 4.6 3.1 8.4 7.5 9.8 4.4-1.4 7.5-5.2 7.5-9.8V6L12 3Z"/><path stroke-linecap="round" stroke-linejoin="round" d="m9 12 2 2 4-4"/></svg>
                Secure payment
            </span>
        </div>

        @include('partials.flashes')

        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-[0.7rem] leading-relaxed text-amber-900">
            <p class="font-extrabold">Stop and verify before you pay</p>
            <p class="mt-1">Scammers create fake payment pages. Confirm this request with the recipient through a channel you already trust. NARA will never ask for your banking password, card PIN or OTP.</p>
        </div>

        <div class="card overflow-hidden">
            <div class="h-1.5 w-full" style="background-color: {{ $brand?->brand_color ?: '#064E3B' }}"></div>
            <div class="border-b border-line bg-white px-5 py-5 text-center">
                <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-500">Payment request from</p>
                <p class="mt-1 text-sm font-extrabold text-brand-950">{{ $order->creator_name }}</p>
                @if($brand?->brand_name)
                    <p class="mt-0.5 text-[0.65rem] font-extrabold uppercase tracking-wider" style="color: {{ $brand->brand_color ?: '#064E3B' }}">{{ $brand->brand_name }}</p>
                @endif
                @if($order->customer_note)
                    <p class="mt-1 text-xs text-slate-500">{{ $order->customer_note }}</p>
                @endif
                <p class="mt-4 text-4xl font-extrabold tracking-tight text-brand-950">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</p>
                @if($order->isOpenAmount() && ! $order->paid_at)<p class="mt-1 text-xs text-slate-500">The recipient has not fixed an amount. Send the amount you agreed with them.</p>@endif
                <p class="mt-1 font-mono text-xs font-bold text-slate-500">{{ $order->public_reference }}</p>
            </div>

            @if($order->status === \App\Enums\OrderStatus::Settled || $order->paid_at)
                <div class="px-5 py-8 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-100 text-brand-900">
                        <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                    </span>
                    <h1 class="mt-4 text-xl font-extrabold text-brand-950">Payment confirmed</h1>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">NARA has verified this payment with the provider. The recipient's settlement is being processed automatically.</p>
                    @if($order->paid_at)
                        <p class="mt-2 text-xs text-slate-500">{{ $order->paid_at->toDayDateTimeString() }}</p>
                    @endif
                    <a href="{{ route('pay.receipt', ['token' => $publicToken]) }}" class="btn btn-secondary mt-5">View receipt</a>
                </div>
            @elseif($order->status === \App\Enums\OrderStatus::Expired)
                <div class="px-5 py-8 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                        <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                    </span>
                    <h1 class="mt-4 text-xl font-extrabold text-brand-950">This request has expired</h1>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">Do not send a transfer unless the recipient has confirmed a new payment request with you. If you already transferred after expiry, contact support with your bank reference.</p>
                    <a href="{{ route('contact') }}" class="btn btn-secondary mt-5">Contact support</a>
                </div>
            @elseif($order->status === \App\Enums\OrderStatus::Cancelled)
                <div class="px-5 py-8 text-center">
                    <h1 class="text-xl font-extrabold text-brand-950">This request was cancelled</h1>
                    <p class="mt-2 text-sm text-slate-600">No payment should be made to the previous account. Ask the recipient to create a new request.</p>
                </div>
            @elseif($order->refunds->contains(fn ($refund): bool => in_array($refund->status, ['completed', 'successful'], true)))
                <div class="px-5 py-8 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">✓</span>
                    <h1 class="mt-4 text-xl font-extrabold text-brand-950">Payment refunded</h1>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">This payment was refunded after review. No settlement was made to the beneficiary.</p>
                </div>
            @elseif($order->requires_review && $order->hasReceivedPayment())
                <div class="px-5 py-8 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-amber-100 text-amber-700">
                        <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                    </span>
                    <h1 class="mt-4 text-xl font-extrabold text-brand-950">Payment is under review</h1>
                    @if(! empty($order->metadata['review_reason']))
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">We received a payment event for this request, but it needs verification. Do not send another transfer. Contact support if you need an update.</p>
                    @else
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">Your payment was received. NARA is completing a review before settlement. Do not send another transfer. Contact support if you need an update.</p>
                    @endif
                </div>
            @else
                <div class="p-5">
                    @if($account = $order->virtualAccount)
                        @if($paymentDetailsAvailable)
                        <div class="rounded-xl border border-brand-100 bg-brand-50/70 p-4">
                            <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.14em] text-brand-900/70">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Transfer to' : 'Transfer exactly '.$order->collectionMoney()->format().' to' }}</p>
                            <p class="mt-2 text-xs font-bold text-brand-900">{{ $account->bank_name }}</p>
                            <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
                                <p class="font-mono text-2xl font-extrabold tracking-[0.1em] text-brand-950">{{ $account->accountNumber() }}</p>
                                <button type="button" class="rounded-lg bg-brand-900 px-3 py-2 text-xs font-extrabold text-white hover:bg-brand-800" x-data="copyButton(@js($account->accountNumber()))" @click="copy()" x-text="copied ? 'Copied' : 'Copy'"></button>
                            </div>
                            <p class="mt-1 text-xs text-brand-900/70">{{ $account->account_name }}</p>
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-3 text-xs">
                            <div class="rounded-xl border border-line p-3">
                                <p class="text-[0.65rem] font-bold uppercase tracking-wider text-slate-500">Expires in</p>
                                <p class="mt-1 font-extrabold text-brand-950" x-data="countdown(@js($order->payment_expires_at->toIso8601String()))"><span x-text="remaining">—</span></p>
                            </div>
                            <div class="rounded-xl border border-line p-3">
                                <p class="text-[0.65rem] font-bold uppercase tracking-wider text-slate-500">Status</p>
                                <p class="mt-1 font-extrabold text-brand-950" x-text="label || @js($order->status->label())">{{ $order->status->label() }}</p>
                            </div>
                        </div>

                        <div class="mt-4 rounded-xl border border-line p-4">
                            <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Payment instructions</p>
                            <ol class="mt-2 space-y-2 text-xs leading-relaxed text-slate-600">
                                <li><span class="font-extrabold text-brand-950">1.</span> Open your bank app and choose transfer.</li>
                                <li><span class="font-extrabold text-brand-950">2.</span> Enter the account number and bank shown above.</li>
                                <li><span class="font-extrabold text-brand-950">3.</span> {{ $order->isOpenAmount() && ! $order->paid_at ? 'Send the agreed amount.' : 'Send exactly '.$order->collectionMoney()->format().'.' }} Do not deduct fees.</li>
                                @if($account->payment_instructions)
                                    @foreach($account->payment_instructions as $instruction)
                                        <li><span class="font-extrabold text-brand-950">{{ $loop->index + 4 }}.</span> {{ $instruction }}</li>
                                    @endforeach
                                @endif
                            </ol>
                        </div>

                        @if($order->collection_currency === \App\Enums\Currency::USD)
                            <div class="mt-4 rounded-xl border border-line bg-white p-4">
                                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">International payment</p>
                                <p class="mt-2 text-xs leading-relaxed text-slate-600">Use the payment rail shown above. Your bank may apply its own international transfer charges. NARA sends the receiving details provided by the approved provider; NARA does not create USD account numbers.</p>
                            </div>
                        @endif

                        <div class="mt-4 rounded-xl bg-slate-50 p-4 text-[0.7rem] leading-relaxed text-slate-600">
                            <p class="font-extrabold text-slate-800">Security notice</p>
                            <p class="mt-1">This is a one-time NARA collection account. Never send money to an account shared outside this page. NARA will never ask you for your banking password, card PIN or OTP.</p>
                        </div>
                    @else
                        <div class="p-5 text-center">
                            <p class="text-sm font-extrabold text-brand-950">Extra protection for this payment</p>
                            <p class="mt-2 text-xs leading-relaxed text-slate-600">This is a higher-value request. Confirm the recipient independently before sending money.</p>
                            @if(! $payerProtectionAcknowledged)
                                <form method="POST" action="{{ route('pay.acknowledge', ['token' => $publicToken]) }}" class="mt-4 space-y-3 text-left">
                                    @csrf
                                    <label class="flex items-start gap-2 text-xs leading-relaxed text-slate-600">
                                        <input type="checkbox" name="acknowledged" value="1" class="mt-0.5 h-4 w-4 rounded border-line" required>
                                        I have verified the recipient independently and understand this is a one-time NARA collection account.
                                    </label>
                                    @error('acknowledged')<p class="error">{{ $message }}</p>@enderror
                                    <button class="btn btn-primary w-full" type="submit">Show payment details</button>
                                </form>
                            @else
                                <p class="mt-4 rounded-xl border border-line bg-canvas p-3 text-xs text-slate-600">For your safety, payment details unlock after {{ $paymentDetailsAvailableAt?->format('j M Y, g:ia') ?? 'a short cooling-off period' }}. Refresh this page after that time.</p>
                            @endif
                        </div>
                    @endif
                @else
                    <div class="py-8 text-center text-sm text-slate-600">Payment details are being generated. Refresh this page in a moment.</div>
                @endif
            </div>
            @endif
        </div>

        @if(! in_array($order->status, [\App\Enums\OrderStatus::Cancelled], true))
            <form method="POST" action="{{ route('pay.receipt.email', ['token' => $publicToken]) }}" class="mt-4 rounded-xl border border-line bg-white p-4">
                @csrf
                <p class="text-xs font-extrabold text-brand-950">{{ $order->paid_at ? 'Email this receipt' : 'Get a receipt by email' }}</p>
                <p class="mt-0.5 text-[0.65rem] leading-relaxed text-slate-500">{{ $order->paid_at ? 'We will email the confirmed receipt to you.' : 'We will email you as soon as payment is confirmed.' }}</p>
                <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                    <input name="email" type="email" class="input flex-1" placeholder="you@example.com" value="{{ old('email', $order->payerEmail()) }}" required>
                    <button class="btn btn-secondary btn-sm" type="submit">Email receipt</button>
                </div>
                @error('email')<p class="error">{{ $message }}</p>@enderror
                <div class="mt-2"><x-turnstile /></div>
            </form>
        @endif

        @if(session('payer_report'))
            <x-alert :message="session('payer_report')" class="mt-4" />
        @endif

        <details class="mt-4 rounded-xl border border-line bg-white p-4">
            <summary class="cursor-pointer text-xs font-extrabold text-brand-950">Report a problem with this payment</summary>
            <p class="mt-1 text-[0.65rem] leading-relaxed text-slate-500">Tell NARA what went wrong. Do not send money again until support confirms the status of this payment.</p>
            <form method="POST" action="{{ route('pay.report', ['token' => $publicToken]) }}" class="mt-3 space-y-3">
                @csrf
                <div>
                    <label class="field-label" for="reason">What happened?</label>
                    <select class="input" id="reason" name="reason" required>
                        <option value="">Select a reason</option>
                        @foreach(\App\Models\PaymentReport::REASONS as $value => $label)
                            <option value="{{ $value }}" @selected(old('reason') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('reason')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="message">Details</label>
                    <textarea class="input min-h-24" id="message" name="message" maxlength="1500" required placeholder="Include the amount, time and anything your bank has told you.">{{ old('message') }}</textarea>
                    @error('message')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="field-label" for="reporter_email">Your email <span class="font-normal text-slate-400">(optional)</span></label>
                    <input class="input" id="reporter_email" name="reporter_email" type="email" value="{{ old('reporter_email', $order->payerEmail()) }}" placeholder="you@example.com">
                    @error('reporter_email')<p class="error">{{ $message }}</p>@enderror
                </div>
                <button class="btn btn-secondary btn-sm" type="submit">Send report</button>
            </form>
        </details>

        <div class="mt-4">
            <x-order-tracker :tracking="$tracking" />
        </div>

        <div class="mt-5 flex items-center justify-center gap-2 text-[0.65rem] font-semibold text-slate-500">
            <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
            Verified by NARA · Never share your banking credentials
        </div>
    </div>
</div>
@endsection
