@extends('layouts.app')

@section('title', 'Payment request '.$order->public_reference)
@section('description', 'Private management page for your NARA payment request.')

@section('content')
@php
    $tracking = \App\Support\OrderTracker::for($order);
    $hasCompletedRefund = ($order->relationLoaded('refunds') ? $order->refunds : $order->refunds()->get())
        ->contains(fn ($refund): bool => in_array($refund->status, ['completed', 'successful'], true));
@endphp
<div class="container-nara py-8 sm:py-12">
    @include('partials.flashes')

    @if($isNew)
        <div class="mb-5 rounded-2xl border border-brand-100 bg-brand-50 p-5">
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-900 text-white">
                    <svg viewBox="0 0 20 20" class="h-4 w-4" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-sm font-extrabold text-brand-950">Your payment request is ready.</p>
                    <p class="mt-1 text-xs leading-relaxed text-brand-900/70">Save this private link. It is the only way to manage this request — NARA has no account to recover it from. Do not share this page with your payer; share the payment link or account number instead.</p>
                </div>
            </div>
        </div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" />
                @if($order->payment_provider === 'sandbox')
                    <x-badge tone="amber" label="Sandbox" />
                @endif
                @if($order->requires_review && $order->hasReceivedPayment())
                    <x-badge tone="red" label="Needs review" />
                @endif
                @if($hasCompletedRefund)
                    <x-badge tone="green" label="Refunded" />
                @endif
            </div>
            <h1 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Payment request</h1>
            <p class="mt-1 font-mono text-sm font-bold tracking-wide text-slate-500">{{ $order->public_reference }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($order->paid_at)
                <a href="{{ route('orders.receipt', ['token' => $managementToken]) }}" class="btn btn-secondary btn-sm">Receipt</a>
            @endif
            <button type="button" class="btn btn-secondary btn-sm" x-data="copyButton(@js(route('orders.show', ['token' => $managementToken])))" @click="copy()">
                <span x-text="copied ? 'Copied' : 'Copy private link'"></span>
            </button>
            <form method="POST" action="{{ route('orders.duplicate', ['token' => $managementToken]) }}" onsubmit="return confirm('Create a new payment request with the same details?');">
                @csrf
                <button class="btn btn-secondary btn-sm" type="submit">Request again</button>
            </form>
        </div>
    </div>

    @if($order->requires_review && $order->hasReceivedPayment() && ! $hasCompletedRefund)
        <div class="mt-5 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
            <p class="font-extrabold">This payment needs review.</p>
            <p class="mt-1 leading-relaxed">{{ $order->metadata['review_reason'] ?? $order->risk_reason ?? 'A provider event did not match this request. Our team has been alerted and will verify the transaction before settling.' }}</p>
        </div>
    @endif

    @if($order->status === \App\Enums\OrderStatus::Expired)
        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-extrabold">{{ $order->isArchived() ? 'This request has been archived.' : 'This request has expired.' }}</p>
            <p class="mt-1 leading-relaxed">
                @if($order->isArchived())
                    No payment was received before the grace period ended, so the request is now archived. Its financial history is kept for audit. You can create a fresh request at any time.
                @else
                    The request has expired, so its account number is paused and hidden. Keep it alive below to reactivate the same account number. If a payer already sent money, NARA records it for review.
                @endif
            </p>
        </div>
    @endif

    @if($order->canBeKeptAlive())
        @php
            $extensionsLeft = max(0, $maxExtensions - (int) $order->extension_count);
            $durationLabel = function (int $hours): string {
                return match (true) {
                    $hours % 24 === 0 && $hours >= 24 => ($hours / 24).' day'.($hours === 24 ? '' : 's'),
                    default => $hours.' hour'.($hours === 1 ? '' : 's'),
                };
            };
        @endphp
        <div id="keep-alive" class="mt-5 rounded-2xl border border-brand-100 bg-white p-5 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-brand-950">Keep this request alive</h2>
                    <p class="mt-1 max-w-2xl text-xs leading-relaxed text-slate-600">
                        Choose how long you still need. The same account number stays valid for the extension; no new account is issued.
                        @if($extensionsLeft > 0)
                            You can extend this request {{ $extensionsLeft }} more {{ $extensionsLeft === 1 ? 'time' : 'times' }}, up to {{ $maxExtensionDays }} days from today.
                        @endif
                    </p>
                </div>
                <x-badge tone="amber" :label="'Extensions used: '.(int) $order->extension_count.'/'.$maxExtensions" />
            </div>

            @if($extensionsLeft > 0)
                <form method="POST" action="{{ route('orders.keep-alive', ['token' => $managementToken]) }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    <div class="sm:max-w-xs sm:flex-1">
                        <label for="keep-alive-hours" class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Keep alive for</label>
                        <select id="keep-alive-hours" name="hours" class="input mt-1" required>
                            @foreach($keepAliveOptions as $hours)
                                <option value="{{ $hours }}" @selected($loop->first)>{{ $durationLabel($hours) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Approve and keep alive</button>
                </form>
                <p class="mt-2 text-[0.68rem] leading-relaxed text-slate-500">The same account number becomes active immediately. Keep sharing it with your payer — no new account is issued.</p>
            @else
                <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-900">
                    This request has reached its extension limit. Create a new payment request to collect again.
                </p>
            @endif
        </div>
    @endif

    @if($order->status === \App\Enums\OrderStatus::Settled)
        <div class="mt-5 rounded-xl border border-brand-100 bg-brand-50 p-4 text-sm text-brand-900">
            <p class="font-extrabold">Settlement complete.</p>
            <p class="mt-1 leading-relaxed">{{ $order->netSettlementMoney()?->format() }} was confirmed as paid to {{ $order->beneficiary->maskedAccountNumber() }}.</p>
        </div>
    @endif

    @if($hasCompletedRefund)
        <div class="mt-5 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
            <p class="font-extrabold">Payment refunded.</p>
            <p class="mt-1 leading-relaxed">The payment was refunded after review. No settlement was made to the beneficiary.</p>
        </div>
    @endif

    <div class="mt-5">
        <x-order-tracker :tracking="$tracking" />
    </div>

    <div class="mt-5 grid gap-5 lg:grid-cols-[1.15fr_0.85fr]">
        <div class="space-y-5">
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-line px-5 py-4">
                    <h2 class="text-sm font-extrabold text-brand-950">Collection account</h2>
                    <span class="text-xs font-bold text-slate-500">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount · payer chooses' : 'Expected '.$order->collectionMoney()->format() }}</span>
                </div>

                @if($account = $order->virtualAccount)
                    @if($account->isRetired())
                        <div class="p-5">
                            <div class="rounded-xl border border-line bg-canvas p-5">
                                <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.16em] text-slate-500">Temporary receiving account closed</p>
                                <p class="mt-2 text-sm font-extrabold text-brand-950">{{ $account->bank_name }} · •••• {{ $account->account_number_last4 }}</p>
                                <p class="mt-1 text-xs leading-relaxed text-slate-600">This account number is permanently retired and can never be reused. Do not send money to it. If a transfer arrives after closure, NARA records it for review instead of crediting the wrong request.</p>
                            </div>
                        </div>
                    @elseif($order->status === \App\Enums\OrderStatus::Expired)
                        <div class="p-5">
                            <div class="rounded-xl border border-amber-200 bg-amber-50 p-5">
                                <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.16em] text-amber-700">Temporary receiving account paused</p>
                                <p class="mt-2 text-sm font-extrabold text-brand-950">Hidden until this request is kept alive</p>
                                <p class="mt-1 text-xs leading-relaxed text-slate-600">This request expired. Approve a keep-alive above and the same account number becomes active again — no new account is issued. Any transfer already sent to the old number is still recorded for review.</p>
                            </div>
                        </div>
                    @else
                    <div class="p-5">
                        <div class="rounded-xl bg-brand-900 p-5 text-white">
                            <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.16em] text-brand-100/70">Temporary receiving account</p>
                            <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                                <div>
                                    <p class="text-xs font-semibold text-brand-100/70">{{ $account->bank_name }}</p>
                                    <p class="mt-1 font-mono text-3xl font-extrabold tracking-[0.12em]">{{ $account->accountNumber() }}</p>
                                    <p class="mt-1 text-xs text-brand-100/70">{{ $account->account_name }}</p>
                                </div>
                                <button type="button" class="rounded-lg bg-white/10 px-3 py-2 text-xs font-extrabold text-white hover:bg-white/20" x-data="copyButton(@js($account->accountNumber()))" @click="copy()" x-text="copied ? 'Copied' : 'Copy number'"></button>
                            </div>
                        </div>

                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <div class="rounded-xl border border-line p-3">
                                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Expires</p>
                                <p class="mt-1 text-sm font-extrabold text-brand-950">{{ $order->payment_expires_at->toDayDateTimeString() }}</p>
                                @if($order->status === \App\Enums\OrderStatus::AwaitingPayment)
                                    <p class="mt-0.5 text-xs text-slate-500" x-data="countdown(@js($order->payment_expires_at->toIso8601String()))">
                                        <span x-text="remaining">—</span> remaining
                                    </p>
                                @endif
                            </div>
                            <div class="rounded-xl border border-line p-3">
                                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Provider</p>
                                <p class="mt-1 text-sm font-extrabold capitalize text-brand-950">{{ $order->payment_provider }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $order->payment_provider === 'sandbox' ? 'Test transaction only' : 'Live collection rail' }}</p>
                            </div>
                        </div>

                        @if($order->virtualAccount?->payment_instructions)
                            <div class="mt-4 rounded-xl border border-line bg-canvas p-4">
                                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Payment instructions</p>
                                <ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-slate-600">
                                    @foreach($order->virtualAccount->payment_instructions as $instruction)
                                        <li class="flex gap-2"><span class="text-brand-600">•</span>{{ $instruction }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                    @endif
                @else
                    <div class="p-5 text-sm text-slate-600">The collection account could not be generated. Our team has been notified. Do not send money to any account shared outside this page.</div>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Share with your payer</h2>
                <p class="mt-1 text-xs text-slate-500">Send this link or the account number. The payer will see the amount, account and live status.</p>

                <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                    <input class="input flex-1 font-mono text-xs" readonly value="{{ $order->shortPayUrl() }}" aria-label="Payment link">
                    <button type="button" class="btn btn-primary btn-sm" x-data="copyButton(@js($order->shortPayUrl()))" @click="copy()" x-text="copied ? 'Copied' : 'Copy link'"></button>
                </div>

                @php
                    $shareText = 'Pay '.$order->collectionMoney()->format().' to '.$order->creator_name.' via NARA: '.$order->shortPayUrl();
                @endphp
                <div class="mt-3 flex flex-wrap gap-2">
                    <a href="https://wa.me/?text={{ urlencode($shareText) }}" target="_blank" rel="noopener" class="btn btn-soft btn-sm">Share on WhatsApp</a>
                    <button type="button" class="btn btn-secondary btn-sm" x-data @click="if (navigator.share) { navigator.share({ title: 'NARA payment request', text: @js($shareText), url: @js($order->shortPayUrl()) }).catch(() => {}); } else { navigator.clipboard.writeText(@js($order->shortPayUrl())); }">Share</button>
                </div>

                <div class="mt-4 flex items-center gap-4 rounded-xl border border-line p-4">
                    <img src="{{ route('pay.short.qr', ['code' => $order->shareCode()]) }}" alt="QR code for payment link" class="h-24 w-24 rounded-lg border border-line" loading="lazy">
                    <div>
                        <p class="text-xs font-extrabold text-brand-950">Scan to pay</p>
                        <p class="mt-1 text-xs leading-relaxed text-slate-500">The QR code opens the same secure payment page. The beneficiary account details are never included.</p>
                    </div>
                </div>
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Order timeline</h2>
                <ol class="mt-4 space-y-3">
                    @forelse($order->events as $event)
                        <li class="flex gap-3">
                            <span class="mt-1 h-2 w-2 shrink-0 rounded-full {{ $loop->first ? 'bg-brand-600' : 'bg-brand-100' }}"></span>
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold text-brand-950">{{ $event->description }}</p>
                                <p class="mt-0.5 text-[0.68rem] text-slate-500">{{ $event->occurred_at->format('j M Y, g:ia') }} · {{ str_replace('_', ' ', $event->event_type) }}</p>
                            </div>
                        </li>
                    @empty
                        <li class="text-xs text-slate-500">No events recorded yet.</li>
                    @endforelse
                </ol>
            </div>
        </div>

        <div class="space-y-5">
            <div class="card p-5" x-data="paymentStatus(@js(route('api.payments.status', ['token' => $order->publicToken()])), @js($order->status->value))">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-sm font-extrabold text-brand-950">Status</h2>
                    <span class="inline-flex items-center gap-1.5 text-[0.65rem] font-bold text-slate-500"><span class="h-1.5 w-1.5 animate-pulse rounded-full bg-brand-500"></span> Live</span>
                </div>
                <p class="mt-3 text-lg font-extrabold text-brand-900" x-text="label || @js($order->status->label())">{{ $order->status->label() }}</p>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">This page refreshes automatically. Only verified provider events change the status.</p>

                @if($order->paid_at)
                    <div class="mt-4 rounded-xl bg-brand-50 p-3 text-xs text-brand-900">
                        <p class="font-extrabold">Payment confirmed</p>
                        <p class="mt-0.5">{{ $order->paid_at->toDayDateTimeString() }}</p>
                    </div>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Settlement summary</h2>
                <dl class="mt-4 space-y-3 text-xs">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ $order->isOpenAmount() ? 'Received' : 'Requested' }}</dt><dd class="font-extrabold text-brand-950">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</dd></div>
                    @if($order->exchange_rate)
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Exchange rate</dt><dd class="font-extrabold text-brand-950">₦{{ number_format((float) $order->exchange_rate, 2) }} / {{ $order->collection_currency->value }} 1</dd></div>
                    @endif
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">NARA commission</dt><dd class="font-extrabold text-brand-950">{{ $order->isOpenAmount() && ! $order->settlement ? 'Calculated after payment' : $order->commissionMoney()->format() }}</dd></div>
                    @if($order->providerFeeMoney()->isPositive())
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">Provider fees</dt><dd class="font-extrabold text-brand-950">{{ $order->providerFeeMoney()->format() }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-line pt-3"><dt class="font-extrabold text-brand-950">{{ $order->paid_at ? 'Settlement' : 'Estimated payout' }}</dt><dd class="text-base font-extrabold text-brand-900">{{ $order->netSettlementMoney()?->format() ?? '—' }}</dd></div>
                </dl>
                @if($order->exchange_rate)
                    <p class="mt-3 text-[0.65rem] leading-relaxed text-slate-500">The final rate and fees are recorded from the provider quote. Values may update after settlement.</p>
                @endif
            </div>

            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Beneficiary</h2>
                <div class="mt-3 rounded-xl border border-line p-3">
                    <p class="text-sm font-extrabold text-brand-950">{{ $order->beneficiary->account_name }}</p>
                    <p class="mt-0.5 text-xs text-slate-500">{{ $order->beneficiary->bank_name }} · {{ $order->beneficiary->maskedAccountNumber() }}</p>
                    <span class="mt-2 inline-flex items-center gap-1 text-[0.65rem] font-extrabold uppercase tracking-wide text-brand-700">
                        <svg viewBox="0 0 20 20" class="h-3 w-3" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        Verified
                    </span>
                </div>
                <p class="mt-3 text-[0.68rem] leading-relaxed text-slate-500">Settlement details cannot be changed after a payment has been received.</p>

                @if($order->canBeCancelled())
                    <form method="POST" action="{{ route('orders.cancel', ['token' => $managementToken]) }}" class="mt-4" onsubmit="return confirm('Cancel this payment request? The temporary account will stop accepting payments.');">
                        @csrf
                        <button type="submit" class="text-xs font-extrabold text-red-700 underline-offset-4 hover:underline">Cancel this request</button>
                    </form>
                @endif
            </div>

            @if($order->payment_provider === 'sandbox' && ! app()->environment('production'))
                <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
                    <p class="font-extrabold">Sandbox mode</p>
                    <p class="mt-1 leading-relaxed">This request uses NARA’s test provider. No real money can be collected or paid out.</p>
                    <a href="{{ route('sandbox.show', ['token' => $order->publicToken()]) }}" class="mt-2 inline-flex font-extrabold underline">Open sandbox simulator →</a>
                </div>
            @endif

            <x-notice title="Never share your bank credentials">
                NARA will never ask for your banking password, card PIN or OTP. Your personal bank details are not displayed on the payer's page.
            </x-notice>
        </div>
    </div>
</div>
@endsection
