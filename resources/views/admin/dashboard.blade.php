@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Operational overview</h1>
        <p class="mt-1 text-xs text-slate-500">Live server-side figures. No client-supplied payment status is used.</p>
    </div>
    <div class="flex gap-2">
        <a href="{{ route('admin.reconciliation.index') }}" class="btn btn-secondary btn-sm">Reconciliation</a>
        <a href="{{ route('admin.reports.index') }}" class="btn btn-primary btn-sm">Financial reports</a>
    </div>
</div>

@if($stats['review'] > 0 || $unknownPayouts > 0)
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900">
            <p><strong>Operations attention:</strong> {{ $stats['review'] }} order(s) under review{{ $oldestReview ? ', oldest '.$oldestReview->updated_at->diffForHumans() : '' }}. {{ $unknownPayouts }} payout(s) unresolved.</p>
            <a href="{{ route('admin.reconciliation.index') }}" class="btn btn-secondary btn-sm">Open reconciliation</a>
        </div>
    @endif

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @php
        $statCards = [
            ['Total orders', number_format($stats['total_orders']), 'All payment requests', 'brand'],
            ['Awaiting payment', number_format($stats['awaiting']), 'Open requests', 'amber'],
            ['Successful collections', number_format($stats['paid']), 'Verified payments', 'green'],
            ['Settled', number_format($stats['settled']), 'Payout confirmed', 'green'],
            ['Expired', number_format($stats['expired']), 'Closed unpaid', 'slate'],
            ['Needs review', number_format($stats['review']), 'Exceptions requiring action', 'red'],
            ['Pending payouts', number_format($stats['pending_payouts']), 'Queued / processing / unknown', 'blue'],
            ['Failed payouts', number_format($stats['failed_payouts']), 'Do not retry blindly', 'red'],
        ];
    @endphp
    @foreach($statCards as [$label, $value, $sub, $tone])
        <div class="stat-card">
            <div class="flex items-start justify-between gap-3">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">{{ $label }}</p>
                <span class="h-2 w-2 rounded-full {{ $tone === 'red' ? 'bg-red-500' : ($tone === 'amber' ? 'bg-amber-500' : ($tone === 'blue' ? 'bg-blue-500' : 'bg-brand-500')) }}"></span>
            </div>
            <p class="mt-2 text-2xl font-extrabold tracking-tight text-brand-950">{{ $value }}</p>
            <p class="mt-1 text-[0.68rem] text-slate-500">{{ $sub }}</p>
        </div>
    @endforeach
</div>

<div class="mt-5 grid gap-4 xl:grid-cols-3">
    <div class="card p-5 xl:col-span-2">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-extrabold text-brand-950">Collections by currency</h2>
                <p class="mt-0.5 text-[0.68rem] text-slate-500">Successful and confirmed collections, all time.</p>
            </div>
            <a href="{{ route('admin.collections.index') }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">View all</a>
        </div>
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            @forelse($collections as $row)
                @php $currency = \App\Enums\Currency::tryFrom($row->currency); @endphp
                <div class="rounded-xl border border-line p-4">
                    <div class="flex items-center justify-between">
                        <span class="badge badge-slate">{{ $row->currency }}</span>
                        <span class="text-[0.65rem] font-bold text-slate-500">{{ number_format($row->count) }} payments</span>
                    </div>
                    <p class="mt-3 text-xl font-extrabold text-brand-950">{{ $currency ? \App\Support\Money::fromMinor((int) $row->total, $currency)->format() : number_format($row->total) }}</p>
                </div>
            @empty
                <p class="text-xs text-slate-500">No collections recorded yet.</p>
            @endforelse
        </div>

        <div class="mt-6 grid gap-3 sm:grid-cols-2">
            <div class="rounded-xl bg-brand-50 p-4">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-brand-900/60">Commission earned</p>
                <div class="mt-2 space-y-1 text-sm font-extrabold text-brand-950">
                    @forelse($commissions as $currencyCode => $total)
                        @php $currency = \App\Enums\Currency::tryFrom((string) $currencyCode); @endphp
                        <p>{{ $currency ? \App\Support\Money::fromMinor((int) $total, $currency)->format() : $total }}</p>
                    @empty
                        <p>—</p>
                    @endforelse
                </div>
            </div>
            <div class="rounded-xl bg-[#17211d] p-4 text-white">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-white/50">Net settled</p>
                <div class="mt-2 space-y-1 text-sm font-extrabold">
                    @forelse($settled as $currencyCode => $total)
                        @php $currency = \App\Enums\Currency::tryFrom((string) $currencyCode); @endphp
                        <p>{{ $currency ? \App\Support\Money::fromMinor((int) $total, $currency)->format() : $total }}</p>
                    @empty
                        <p>—</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">FX conversion volume</h2>
        <p class="mt-0.5 text-[0.68rem] text-slate-500">Completed conversions only.</p>
        <div class="mt-4 space-y-3">
            @forelse($conversions as $conversion)
                <div class="rounded-xl border border-line p-3">
                    <div class="flex items-center justify-between text-[0.68rem] font-bold text-slate-500">
                        <span>{{ $conversion->source_currency }} → {{ $conversion->destination_currency }}</span>
                        <span>{{ number_format($conversion->count) }} quote(s)</span>
                    </div>
                    <p class="mt-1.5 text-sm font-extrabold text-brand-950">
                        @php
                            $source = \App\Enums\Currency::tryFrom($conversion->source_currency);
                            $destination = \App\Enums\Currency::tryFrom($conversion->destination_currency);
                        @endphp
                        {{ $source ? \App\Support\Money::fromMinor((int) $conversion->source_total, $source)->format() : $conversion->source_total }}
                        <span class="text-slate-400">→</span>
                        {{ $destination ? \App\Support\Money::fromMinor((int) $conversion->destination_total, $destination)->format() : $conversion->destination_total }}
                    </p>
                </div>
            @empty
                <p class="text-xs text-slate-500">No completed conversions.</p>
            @endforelse
        </div>

        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-3">
            <p class="text-[0.68rem] font-extrabold text-amber-900">Webhook failures: {{ number_format($stats['webhook_failures']) }}</p>
            <a href="{{ route('admin.webhooks.index', ['status' => 'failed']) }}" class="mt-1 inline-flex text-[0.65rem] font-extrabold text-amber-900 underline">Review webhook logs →</a>
        </div>
    </div>
</div>

<div class="mt-5 grid gap-4 xl:grid-cols-[1.4fr_1fr]">
    <div class="card overflow-hidden">
        <div class="flex items-center justify-between border-b border-line px-5 py-4">
            <h2 class="text-sm font-extrabold text-brand-950">Recent payment orders</h2>
            <a href="{{ route('admin.orders.index') }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">View all</a>
        </div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>Created</th></tr></thead>
                <tbody>
                    @forelse($recentOrders as $order)
                        <tr>
                            <td><a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-xs font-bold text-brand-900 hover:underline">{{ $order->public_reference }}</a><p class="mt-0.5 text-[0.65rem] text-slate-500">{{ $order->creator_name }}</p></td>
                            <td class="font-bold">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open' : $order->collectionMoney()->format() }}</td>
                            <td><x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" /></td>
                            <td class="text-xs text-slate-500">{{ $order->created_at->format('j M, g:ia') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-xs text-slate-500">No orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card p-5">
        <div class="flex items-center justify-between">
            <h2 class="text-sm font-extrabold text-brand-950">Exceptions</h2>
            <a href="{{ route('admin.reconciliation.index') }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">Resolve</a>
        </div>
        <div class="mt-4 space-y-2.5">
            @forelse($exceptions as $order)
                <a href="{{ route('admin.orders.show', $order) }}" class="block rounded-xl border border-red-100 bg-red-50/50 p-3 hover:bg-red-50">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono text-[0.68rem] font-bold text-brand-950">{{ $order->public_reference }}</span>
                        <span class="text-[0.65rem] font-bold text-red-700">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</span>
                    </div>
                    <p class="mt-1 line-clamp-2 text-[0.68rem] text-slate-600">{{ $order->metadata['review_reason'] ?? 'Manual review required.' }}</p>
                </a>
            @empty
                <p class="text-xs text-slate-500">No open exceptions. Nice.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
