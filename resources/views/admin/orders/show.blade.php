@extends('layouts.admin')

@section('title', 'Order '.$order->public_reference)

@section('content')
@php
    $user = auth('admin')->user();
    $tracking = \App\Support\OrderTracker::for($order);
    $payout = $order->settlement?->payouts->sortByDesc('id')->first();
    $lookup = session('provider_lookup');
    $latestKyc = $order->beneficiary?->kycRecords->sortByDesc('id')->first();
    $canViewSensitive = (bool) $user?->canViewSensitiveData();
    $canReviewKyc = (bool) $user?->canReviewKyc();
    $activeHold = $order->activeSettlementHold();
    $hasCompletedRefund = $order->refunds->contains(fn ($refund): bool => in_array($refund->status, ['completed', 'successful'], true));
@endphp

<div class="flex flex-wrap items-start justify-between gap-3">
    <div>
        <a href="{{ route('admin.orders.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← All orders</a>
        <h1 class="mt-1 font-mono text-lg font-extrabold tracking-wide text-brand-950">{{ $order->public_reference }}</h1>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" />
            @if($order->settlement)
                <x-badge :tone="$order->settlement->status->badgeTone()" :label="'Settlement: '.$order->settlement->status->label()" />
            @endif
            @if($order->requires_review)
                <x-badge tone="red" label="Manual review" />
            @endif
            @if($order->payment_provider === 'sandbox')
                <x-badge tone="amber" label="Sandbox" />
            @endif
            @if($order->isArchived())
                <x-badge tone="slate" label="Archived" />
            @endif
            @if((int) $order->extension_count > 0)
                <x-badge tone="blue" :label="'Extended '.$order->extension_count.'x'" />
            @endif
        </div>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('pay.receipt', ['token' => $order->publicToken()]) }}" target="_blank" class="btn btn-secondary btn-sm">Payer receipt</a>
        <a href="{{ route('pay.show', ['token' => $order->publicToken()]) }}" target="_blank" class="btn btn-secondary btn-sm">Open payer page</a>
        @if(($order->requires_review || $order->paid_at === null) && ! $hasCompletedRefund)
            <a href="#reconciliation-decision" class="btn btn-primary btn-sm">Review payment ↓</a>
        @endif
    </div>
</div>

<div class="mt-4">
    <x-order-tracker :tracking="$tracking" />
</div>

@if($lookup)
    <div class="mt-4 rounded-2xl border {{ ($lookup['status'] ?? null) === 'successful' ? 'border-emerald-200 bg-emerald-50 text-emerald-950' : 'border-amber-200 bg-amber-50 text-amber-950' }} p-4 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full {{ ($lookup['status'] ?? null) === 'successful' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ ($lookup['status'] ?? null) === 'successful' ? '✓' : '!' }}</span>
                <div>
                    <p class="text-sm font-extrabold">{{ ($lookup['status'] ?? null) === 'successful' ? 'Provider payment verified' : 'Provider payment not yet verified' }}</p>
                    <p class="mt-0.5 text-xs opacity-75">{{ $lookup['message'] ?? 'Provider status returned.' }}</p>
                </div>
            </div>
            @if(($lookup['status'] ?? null) === 'successful' && ($order->requires_review || $order->paid_at === null) && ! $hasCompletedRefund)
                <a href="#reconciliation-decision" class="rounded-lg bg-emerald-700 px-3 py-2 text-xs font-extrabold text-white hover:bg-emerald-800">Continue to approval ↓</a>
            @endif
        </div>
        <div class="mt-3 flex flex-wrap gap-x-6 gap-y-1 border-t border-current/10 pt-3 text-xs">
            <span>Amount: <strong>{{ \App\Support\Money::fromMinor((int) ($lookup['amount_minor'] ?? 0), \App\Enums\Currency::tryFrom((string) ($lookup['currency'] ?? 'NGN')) ?? \App\Enums\Currency::NGN)->format() }}</strong></span>
            <span>Transaction: <strong class="font-mono">{{ $lookup['transaction_id'] ?? '—' }}</strong></span>
        </div>
    </div>
@endif

<div class="mt-4 grid gap-4 xl:grid-cols-[1.3fr_0.7fr]">
    <div class="space-y-4">
        <div class="grid gap-3 sm:grid-cols-3">
            <div class="stat-card">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Requested</p>
                <p class="mt-1 text-xl font-extrabold text-brand-950">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</p>
                <p class="mt-1 text-[0.65rem] text-slate-500">{{ $order->collection_currency->value }} · {{ $order->payment_expires_at->format('j M Y g:ia') }}</p>
            </div>
            <div class="stat-card">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Commission</p>
                <p class="mt-1 text-xl font-extrabold text-brand-950">{{ $order->isOpenAmount() && ! $order->settlement ? 'Calculated later' : $order->commissionMoney()->format() }}</p>
                <p class="mt-1 text-[0.65rem] text-slate-500">{{ $order->commission_snapshot['percentage_basis_points'] ?? 0 }} bps + fixed</p>
            </div>
            <div class="stat-card">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Net payout</p>
                <p class="mt-1 text-xl font-extrabold text-brand-900">{{ $order->netSettlementMoney()?->format() ?? '—' }}</p>
                <p class="mt-1 text-[0.65rem] text-slate-500">{{ $order->settlement_currency->value }}</p>
            </div>
        </div>

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Order details</h2>
            <dl class="mt-3 grid gap-x-6 gap-y-3 text-xs sm:grid-cols-2">
                <div><dt class="text-slate-500">Provider</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->payment_provider }} · {{ $order->provider_reference ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Payment expiry</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->payment_expires_at->toDayDateTimeString() }}</dd></div>
                <div><dt class="text-slate-500">Paid at</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->paid_at?->toDayDateTimeString() ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Settled at</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->settled_at?->toDayDateTimeString() ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Exchange rate</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->exchange_rate ? '₦'.number_format((float) $order->exchange_rate, 4).' / '.$order->collection_currency->value.' 1' : '—' }}</dd></div>
                <div><dt class="text-slate-500">Creator email</dt><dd class="mt-0.5 break-all font-bold text-brand-950">{{ $order->creatorEmail() ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Creator phone</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->creatorPhone() ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Terms accepted</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->metadata['terms_version'] ?? '—' }}</dd></div>
            </dl>
        </div>

        <div class="card p-5" x-data="revealAccount(@js(route('admin.beneficiaries.reveal', $order->beneficiary)))">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-sm font-extrabold text-brand-950">Beneficiary</h2>
                @if($user?->canViewSensitiveData())
                    <button type="button" class="btn btn-secondary btn-sm" @click="load()" x-show="!revealed" :disabled="loading" x-text="loading ? 'Loading…' : 'Reveal account'"></button>
                @endif
            </div>
            <div class="mt-3 grid gap-3 text-xs sm:grid-cols-2">
                <div><p class="text-slate-500">Account name</p><p class="mt-0.5 font-bold text-brand-950">{{ $order->beneficiary->account_name }}</p></div>
                <div><p class="text-slate-500">Bank</p><p class="mt-0.5 font-bold text-brand-950">{{ $order->beneficiary->bank_name }} ({{ $order->beneficiary->bank_code }})</p></div>
                <div><p class="text-slate-500">Account number</p><p class="mt-0.5 font-mono font-bold text-brand-950"><span x-show="!revealed">{{ $order->beneficiary->maskedAccountNumber() }}</span><span x-show="revealed" x-cloak x-text="account?.account_number"></span></p></div>
                <div><p class="text-slate-500">Verification</p><p class="mt-0.5"><x-badge :tone="$order->beneficiary->isVerified() ? 'green' : 'red'" :label="$order->beneficiary->verification_status->label()" /></p></div>
            </div>
            <p class="mt-3 text-[0.65rem] text-slate-500">Revealing full bank details is audited against your administrator account.</p>
        </div>

        @if($order->virtualAccount)
            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Collection account</h2>
                <dl class="mt-3 grid gap-3 text-xs sm:grid-cols-2">
                    <div><dt class="text-slate-500">Bank</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->virtualAccount->bank_name }}</dd></div>
                    <div><dt class="text-slate-500">Account number</dt><dd class="mt-0.5 font-mono font-bold text-brand-950">{{ $order->virtualAccount->accountNumber() }}</dd></div>
                    <div><dt class="text-slate-500">Account name</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->virtualAccount->account_name }}</dd></div>
                    <div><dt class="text-slate-500">Provider reference</dt><dd class="mt-0.5 font-mono font-bold text-brand-950">{{ $order->virtualAccount->provider_reference }}</dd></div>
                </dl>
            </div>
        @endif

        <div class="card overflow-hidden">
            <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Collections &amp; attempts</h2></div>
            <div class="overflow-x-auto">
                <table class="table-nara">
                    <thead><tr><th>Type</th><th>Provider txn</th><th>Amount</th><th>Status</th><th>Time</th></tr></thead>
                    <tbody>
                        @foreach($order->collections as $collection)
                            <tr>
                                <td class="font-bold">Collection</td>
                                <td class="font-mono text-[0.68rem]">{{ $collection->provider_transaction_id }}</td>
                                <td class="font-bold">{{ $collection->money()->format() }}</td>
                                <td><x-badge :tone="$collection->status->badgeTone()" :label="$collection->status->label()" /></td>
                                <td class="text-xs text-slate-500">{{ $collection->created_at->format('j M g:ia') }}</td>
                            </tr>
                        @endforeach
                        @foreach($order->attempts as $attempt)
                            <tr>
                                <td class="text-slate-500">Attempt</td>
                                <td class="font-mono text-[0.68rem]">{{ $attempt->provider_reference }}</td>
                                <td>{{ $attempt->amount_minor !== null ? \App\Support\Money::fromMinor($attempt->amount_minor, \App\Enums\Currency::from($attempt->currency->value))->format() : '—' }}</td>
                                <td><span class="badge badge-slate">{{ $attempt->status }}</span><p class="mt-1 text-[0.65rem] text-slate-500">{{ $attempt->failure_reason }}</p></td>
                                <td class="text-xs text-slate-500">{{ $attempt->created_at?->format('j M g:ia') }}</td>
                            </tr>
                        @endforeach
                        @if($order->collections->isEmpty() && $order->attempts->isEmpty())
                            <tr><td colspan="5" class="text-center text-xs text-slate-500">No collections or attempts recorded.</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

        @if($order->settlement)
            <div class="card p-5">
                <div class="flex items-center justify-between">
                    <h2 class="text-sm font-extrabold text-brand-950">Settlement</h2>
                    <a href="{{ route('admin.settlements.show', $order->settlement) }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">Open settlement</a>
                </div>
                <dl class="mt-3 grid gap-3 text-xs sm:grid-cols-3">
                    <div><dt class="text-slate-500">Gross</dt><dd class="mt-0.5 font-bold">{{ $order->settlement->grossMoney()->format() }}</dd></div>
                    <div><dt class="text-slate-500">Commission</dt><dd class="mt-0.5 font-bold">{{ \App\Support\Money::fromMinor($order->settlement->commission_minor, $order->settlement->settlement_currency)->format() }}</dd></div>
                    <div><dt class="text-slate-500">Provider fee</dt><dd class="mt-0.5 font-bold">{{ \App\Support\Money::fromMinor($order->settlement->provider_fee_minor, $order->settlement->settlement_currency)->format() }}</dd></div>
                    <div><dt class="text-slate-500">Net</dt><dd class="mt-0.5 font-extrabold text-brand-900">{{ $order->settlement->netMoney()->format() }}</dd></div>
                    <div><dt class="text-slate-500">Attempts</dt><dd class="mt-0.5 font-bold">{{ $order->settlement->attempts }}</dd></div>
                    <div><dt class="text-slate-500">Failure</dt><dd class="mt-0.5 text-red-700">{{ $order->settlement->failure_reason ?? '—' }}</dd></div>
                </dl>

                @if($payout)
                    <div class="mt-4 rounded-xl border border-line p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-[0.65rem] font-bold uppercase tracking-wider text-slate-500">Latest payout</p>
                                <p class="mt-1 font-mono text-xs font-bold text-brand-950">{{ $payout->provider_reference }}</p>
                            </div>
                            <x-badge :tone="$payout->status->badgeTone()" :label="$payout->status->label()" />
                        </div>
                        <p class="mt-2 text-[0.65rem] text-slate-500">Client ref {{ $payout->client_reference }} · Attempts {{ $payout->attempts }} · {{ $payout->failure_reason }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a href="{{ route('admin.payouts.index', ['q' => $payout->client_reference]) }}" class="btn btn-secondary btn-sm">View payout</a>
                            @if(in_array($payout->status, [\App\Enums\PayoutStatus::Failed, \App\Enums\PayoutStatus::Reversed], true) && $user?->canManageMoney())
                                <form method="POST" action="{{ route('admin.orders.retry-payout', $order) }}" onsubmit="return confirm('This will query the provider and only create a retry if the previous payout is confirmed failed. Continue?');">
                                    @csrf
                                    <button class="btn btn-danger btn-sm" type="submit">Verify &amp; retry payout</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        @endif

        @if($order->quotes->isNotEmpty() || $order->conversions->isNotEmpty())
            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">FX records</h2>
                <div class="mt-3 space-y-2 text-xs">
                    @foreach($order->quotes as $quote)
                        <div class="rounded-lg border border-line p-3">
                            <p class="font-bold text-brand-950">Quote {{ $quote->provider_reference }} · {{ $quote->source_currency->value }} → {{ $quote->destination_currency->value }}</p>
                            <p class="mt-0.5 text-slate-500">Rate {{ $quote->rate }} · Fee {{ \App\Support\Money::fromMinor($quote->provider_fee_minor, $quote->destination_currency)->format() }} · Expires {{ $quote->expires_at?->format('j M g:ia') ?? '—' }} · {{ $quote->status }}</p>
                        </div>
                    @endforeach
                    @foreach($order->conversions as $conversion)
                        <div class="rounded-lg border border-brand-100 bg-brand-50 p-3">
                            <p class="font-bold text-brand-950">Conversion {{ $conversion->provider_reference }} · {{ $conversion->status }}</p>
                            <p class="mt-0.5 text-brand-900/70">Quoted {{ $conversion->quoted_rate }} · Executed {{ $conversion->executed_rate }} · Output {{ $conversion->destinationMoney()?->format() ?? '—' }}</p>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <div class="space-y-4">
        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Provider verification</h2>
            <p class="mt-1 text-[0.68rem] leading-relaxed text-slate-500">Query the provider that issued this order. NARA never accepts a manual “mark as paid” action without provider evidence.</p>

            @if($order->payment_provider === 'sandbox')
                <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                    <p class="font-extrabold">Sandbox order</p>
                    <p class="mt-1 leading-relaxed">Provider lookup will remain pending until a signed sandbox payment event is posted. Do not use a real bank transfer for this test order.</p>
                    <a href="{{ route('sandbox.show', ['token' => $order->publicToken()]) }}" target="_blank" rel="noopener" class="mt-2 inline-flex font-extrabold underline underline-offset-2">Open sandbox simulator →</a>
                </div>
            @endif

            @if($lookup)
                <div class="mt-3 rounded-xl border border-line bg-canvas p-3 text-xs">
                    <p class="font-bold text-brand-950">Provider: {{ $lookup['provider'] }}</p>
                    <p class="mt-1">Status: <strong>{{ $lookup['status'] }}</strong></p>
                    <p>Amount: <strong>{{ \App\Support\Money::fromMinor((int) ($lookup['amount_minor'] ?? 0), \App\Enums\Currency::tryFrom((string) ($lookup['currency'] ?? 'NGN')) ?? \App\Enums\Currency::NGN)->format() }}</strong></p>
                    <p>Transaction: <span class="font-mono">{{ $lookup['transaction_id'] ?? '—' }}</span></p>
                    <p class="mt-1 text-slate-500">{{ $lookup['message'] }}</p>
                </div>
            @endif

            @if(in_array($user?->role->value, ['super_admin', 'finance', 'compliance', 'support'], true))
                <form method="POST" action="{{ route('admin.orders.verify', $order) }}" class="mt-3">
                    @csrf
                    <button class="btn btn-secondary w-full" type="submit">Query provider status</button>
                </form>
            @endif
        </div>

        <div class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-brand-950">Beneficiary KYC</h2>
                    <p class="mt-1 text-[0.68rem] text-slate-500">Identity review status for the account that will receive settlement.</p>
                </div>
                <span class="badge {{ $order->beneficiary?->kyc_status === 'verified' ? 'badge-green' : ($order->beneficiary?->kyc_status === 'rejected' ? 'badge-red' : 'badge-amber') }}">KYC: {{ ucfirst((string) ($order->beneficiary?->kyc_status ?? 'unknown')) }}</span>
            </div>

            <dl class="mt-3 grid gap-2 text-xs sm:grid-cols-2">
                <div><dt class="text-slate-500">Beneficiary</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $order->beneficiary?->full_name ?: $order->beneficiary?->account_name }}</dd></div>
                <div><dt class="text-slate-500">Risk</dt><dd class="mt-0.5 font-bold text-brand-950">{{ ucfirst((string) ($order->beneficiary?->risk_level ?? 'unknown')) }} ({{ $order->beneficiary?->risk_score ?? 0 }})</dd></div>
                @if($latestKyc && $canReviewKyc)
                    <div><dt class="text-slate-500">KYC submitted</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $latestKyc->submitted_at?->format('j M Y, g:ia') ?? '—' }}</dd></div>
                    <div><dt class="text-slate-500">Review status</dt><dd class="mt-0.5 font-bold text-brand-950">{{ ucfirst((string) $latestKyc->verification_status) }}</dd></div>
                    <div><dt class="text-slate-500">Date of birth</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $latestKyc->dateOfBirth() ?? '—' }}</dd></div>
                    <div><dt class="text-slate-500">Phone</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $latestKyc->phone() ?? '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-slate-500">Address</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $latestKyc->address() ?? '—' }}</dd></div>
                    <div><dt class="text-slate-500">ID type</dt><dd class="mt-0.5 font-bold text-brand-950">{{ strtoupper((string) $latestKyc->id_type) ?: '—' }}</dd></div>
                    <div><dt class="text-slate-500">ID number</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $canViewSensitive ? ($latestKyc->idNumber() ?? '—') : ($latestKyc->idNumber() ? '••••'.substr((string) $latestKyc->idNumber(), -4) : '—') }}</dd></div>
                @elseif($latestKyc)
                    <div class="sm:col-span-2"><dt class="text-slate-500">Submission</dt><dd class="mt-0.5 font-bold text-slate-600">Status: {{ ucfirst((string) $latestKyc->verification_status) }}. Detailed KYC review is restricted to compliance and finance.</dd></div>
                @else
                    <div class="sm:col-span-2"><dt class="text-slate-500">Submission</dt><dd class="mt-0.5 font-bold text-amber-800">No KYC submission yet.</dd></div>
                @endif
            </dl>

            <div class="mt-3 flex flex-wrap gap-2">
                <a href="{{ route('admin.beneficiaries.show', $order->beneficiary) }}" class="btn btn-secondary btn-sm">Open KYC review</a>
                @if($latestKyc?->document_path && $canViewSensitive)
                    <a href="{{ route('admin.beneficiaries.kyc-document', [$order->beneficiary, $latestKyc]) }}" class="btn btn-secondary btn-sm">View ID document</a>
                @endif
                @if(! $latestKyc && in_array($user?->role->value, ['super_admin', 'finance', 'compliance', 'support'], true))
                    <form method="POST" action="{{ route('admin.beneficiaries.request-verification', $order->beneficiary) }}">
                        @csrf
                        <button class="btn btn-secondary btn-sm" type="submit">Send verification link</button>
                    </form>
                @endif
            </div>
        </div>

        @if($activeHold && ! $hasCompletedRefund)
            @php $isDestinationHold = str_starts_with((string) $activeHold->hold_reason, 'Payout destination review'); @endphp
            <div class="card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-sm font-extrabold text-brand-950">Settlement hold</h2>
                        <p class="mt-1 text-[0.68rem] text-slate-500">This payment will not settle until the hold is released.</p>
                    </div>
                    <span class="badge badge-amber">{{ $activeHold->hold_status }}</span>
                </div>
                <dl class="mt-3 grid gap-2 text-xs sm:grid-cols-2">
                    <div class="sm:col-span-2"><dt class="text-slate-500">Reason</dt><dd class="mt-0.5 font-bold text-amber-800">{{ $activeHold->hold_reason }}</dd></div>
                    <div><dt class="text-slate-500">Amount held</dt><dd class="mt-0.5 font-bold text-brand-950">{{ \App\Support\Money::fromMinor($activeHold->amount_minor, $activeHold->currency)->format() }}</dd></div>
                    <div><dt class="text-slate-500">Created</dt><dd class="mt-0.5 font-bold text-brand-950">{{ $activeHold->created_at?->format('j M Y, g:ia') ?? '—' }}</dd></div>
                </dl>

                @if($isDestinationHold)
                    <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                        <p class="font-extrabold">Destination approval required</p>
                        <p class="mt-1 leading-relaxed">Do not release this hold directly. Approve the payout destination assessment so the system can release the correct hold and re-queue settlement without recreating the risk alert.</p>
                        @if($user?->canManageMoney())
                            <a href="{{ route('admin.risk.payout-destinations', ['order_id' => $order->id]) }}" class="mt-2 inline-flex font-extrabold underline underline-offset-2">Review payout destination →</a>
                        @endif
                    </div>
                @elseif($user?->canManageMoney())
                    <form method="POST" action="{{ route('admin.settlement-holds.release', $activeHold) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <input class="input h-9 flex-1 text-xs" name="reason" placeholder="Release reason (reviewed, verified, evidence checked)" required maxlength="1000">
                        <button class="btn btn-primary btn-sm" type="submit">Release hold and settle</button>
                    </form>
                @elseif(! $isDestinationHold)
                    <p class="mt-3 text-[0.68rem] text-red-700">Your role cannot release settlement holds.</p>
                @endif
            </div>
        @endif

        @if(($order->requires_review || $order->paid_at === null) && ! $hasCompletedRefund)
            <div id="reconciliation-decision" class="scroll-mt-24 rounded-xl border-2 border-brand-200 bg-brand-50/40 p-5 shadow-sm">
                <h2 class="text-sm font-extrabold text-brand-950">Reconciliation decision</h2>
                <p class="mt-1 text-[0.68rem] leading-relaxed text-slate-600">This is the approval area for a late or exceptional payment. Accepting performs a fresh provider lookup; NARA will reject the action if the provider does not confirm the amount and currency.</p>

                @if($user?->canManageMoney())
                    <form method="POST" action="{{ route('admin.orders.resolve', $order) }}" class="mt-3 space-y-3">
                        @csrf
                        <div>
                            <label class="field-label" for="decision">Decision</label>
                            <select class="input" id="decision" name="decision" required>
                                <option value="accept">Accept verified payment</option>
                                <option value="refund">Request refund</option>
                                <option value="hold">Keep on hold</option>
                            </select>
                        </div>
                        <div>
                            <label class="field-label" for="refund_amount">Refund amount (only for refunds)</label>
                            <input class="input" id="refund_amount" name="refund_amount" value="{{ $order->refundableMoney()->toDecimal() }}" inputmode="decimal">
                            <p class="help">Maximum refundable amount after NARA commission: {{ $order->refundableMoney()->format() }}.</p>
                        </div>
                        <label class="flex items-start gap-2 text-[0.68rem] text-slate-600">
                            <input type="checkbox" name="allow_partial" value="1" class="mt-0.5 rounded border-line">
                            Allow partial settlement if the provider confirms less than the requested amount.
                        </label>
                        <div>
                            <label class="field-label" for="note">Reconciliation note (required)</label>
                            <textarea class="input min-h-24" id="note" name="note" required minlength="10" maxlength="1000" placeholder="Explain the provider evidence and decision."></textarea>
                        </div>
                        <button class="btn btn-primary w-full" type="submit">Accept verified payment / run decision</button>
                    </form>
                @else
                    <p class="mt-3 text-xs text-red-700">Your role cannot make financial decisions.</p>
                @endif
            </div>
        @endif

        <div class="card p-5">
            <h2 class="text-sm font-extrabold text-brand-950">Event trail</h2>
            <ol class="mt-3 space-y-2.5">
                @foreach($order->events as $event)
                    <li class="rounded-lg border border-line p-2.5">
                        <p class="text-[0.68rem] font-extrabold text-brand-950">{{ $event->description }}</p>
                        <p class="mt-0.5 text-[0.62rem] text-slate-500">{{ $event->occurred_at->format('j M Y g:ia') }} · {{ $event->event_type }} · {{ $event->actor_type }}</p>
                    </li>
                @endforeach
            </ol>
        </div>

        @if($order->refunds->isNotEmpty())
            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Refunds</h2>
                @foreach($order->refunds as $refund)
                    <div class="mt-2 rounded-lg border border-line p-2.5 text-[0.68rem]">
                        <p class="font-bold">{{ \App\Support\Money::fromMinor($refund->amount_minor, $refund->currency)->format() }} · {{ $refund->status }}</p>
                        <p class="mt-0.5 font-mono text-slate-500">{{ $refund->provider_reference }}</p>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
