@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
@php
    $statCards = [
        ['Total orders', number_format($stats['total_orders']), 'All payment requests', 'M12 4v16m8-8H4', 'text-brand-700', 'bg-brand-100'],
        ['Collections', number_format($stats['paid']), 'Verified payments', 'M5 12h14m-7-7 7 7-7 7', 'text-emerald-700', 'bg-emerald-100'],
        ['Settled', number_format($stats['settled']), 'Payout confirmed', 'M5 12l4 4L19 6', 'text-sky-700', 'bg-sky-100'],
        ['Awaiting action', number_format($stats['review'] + $stats['active_holds'] + $stats['unmatched_recoveries']), 'Review, holds and recovery', 'M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0Z', 'text-amber-700', 'bg-amber-100'],
    ];
@endphp

<div class="space-y-5">
    {{-- Command header --}}
    <section class="relative overflow-hidden rounded-2xl bg-[#102a24] px-5 py-5 text-white shadow-[0_12px_32px_rgba(16,42,36,0.16)] sm:px-6">
        <div class="absolute right-0 top-0 h-full w-1/3 bg-[radial-gradient(circle_at_center,rgba(184,230,107,0.18),transparent_68%)]"></div>
        <div class="relative flex flex-col justify-between gap-5 lg:flex-row lg:items-center">
            <div class="flex items-start gap-3">
                <span class="mt-1 flex h-9 w-1 shrink-0 rounded-full bg-[#b8e66b]"></span>
                <div>
                    <div class="mb-1.5 flex items-center gap-2 text-[0.6rem] font-extrabold uppercase tracking-[0.14em] text-[#b8e66b]">
                        <span class="h-1.5 w-1.5 rounded-full bg-[#b8e66b]"></span>
                        Operations overview
                    </div>
                    <h1 class="text-xl font-extrabold tracking-[-0.035em] text-white sm:text-2xl">Good morning, keep money moving safely.</h1>
                    <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-white/65">A live view of collections, settlements, risk queues and provider health.</p>
                </div>
            </div>
            <div class="relative flex flex-wrap items-center gap-2 lg:justify-end">
                <div class="mr-1 rounded-xl border border-white/15 bg-white/10 px-3 py-2 text-[0.62rem] text-white/60">
                    <span class="font-bold">Status</span>
                    <span class="ml-1.5 font-extrabold text-[#b8e66b]">Operational</span>
                </div>
                <a href="{{ route('admin.reconciliation.index') }}" class="inline-flex items-center gap-2 rounded-xl border border-white/15 bg-white/10 px-3.5 py-2.5 text-xs font-extrabold text-white transition hover:bg-white/20">Reconciliation <span aria-hidden="true">↗</span></a>
                <a href="{{ route('admin.reports.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#b8e66b] px-3.5 py-2.5 text-xs font-extrabold text-[#102a24] transition hover:bg-[#d0f49a]">Financial reports <span aria-hidden="true">↗</span></a>
            </div>
        </div>
        <div class="relative mt-4 flex flex-wrap gap-x-5 gap-y-1 border-t border-white/10 pt-3 text-[0.62rem] text-white/55">
            <span>Currency <strong class="ml-1 text-white">NGN</strong></span>
            <span>Figures <strong class="ml-1 text-white">Updated now</strong></span>
            <span>Provider webhooks <strong class="ml-1 text-[#b8e66b]">Monitored</strong></span>
        </div>
    </section>

    <section class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#e1e9e2] bg-white px-4 py-3 shadow-[0_6px_20px_rgba(16,42,36,0.04)]">
        <div>
            <p class="text-[0.62rem] font-extrabold uppercase tracking-[0.14em] text-brand-700">Reporting period</p>
            <p class="mt-0.5 text-xs text-slate-500">Leave blank for all-time operational totals.</p>
        </div>
        <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-nowrap items-end gap-2 overflow-x-auto pb-1">
            <div><label class="field-label" for="dashboard-from">From</label><input id="dashboard-from" class="input h-9 w-36 text-xs" type="date" name="from" value="{{ $from }}"></div>
            <div><label class="field-label" for="dashboard-to">To</label><input id="dashboard-to" class="input h-9 w-36 text-xs" type="date" name="to" value="{{ $to }}"></div>
            <button class="btn btn-primary btn-sm h-9 shrink-0" type="submit">Apply</button>
            @if($from || $to)<a href="{{ route('admin.dashboard') }}" class="btn btn-secondary btn-sm h-9 shrink-0">Reset</a>@endif
        </form>
    </section>

    @if($emergencyControls->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-900 shadow-sm">
            <div class="flex items-start gap-3"><span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-red-100 text-red-700">!</span><div><p class="font-extrabold">Emergency controls active</p><p class="mt-0.5 text-xs text-red-800/75">{{ $emergencyControls->pluck('label')->implode(', ') }}.</p></div></div>
            @if(auth('admin')->user()?->role === \App\Enums\AdminRole::SuperAdmin)<a href="{{ route('admin.emergency.index') }}" class="rounded-lg bg-red-700 px-3 py-2 text-xs font-extrabold text-white hover:bg-red-800">Review controls</a>@endif
        </div>
    @endif

    @if($stats['review'] > 0 || $unknownPayouts > 0)
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-amber-200 bg-[#fffaf0] px-5 py-4 text-sm text-amber-950">
            <div><p class="font-extrabold">Operations attention required</p><p class="mt-0.5 text-xs text-amber-900/70">{{ $stats['review'] }} order(s) under review{{ $oldestReview ? ', oldest '.$oldestReview->updated_at->diffForHumans() : '' }} · {{ $unknownPayouts }} payout(s) unresolved.</p></div>
            <a href="{{ route('admin.reconciliation.index') }}" class="text-xs font-extrabold text-amber-900 underline underline-offset-4">Open reconciliation →</a>
        </div>
    @endif

    {{-- Primary metrics --}}
    <section class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @foreach($statCards as [$label, $value, $sub, $icon, $color, $iconBg])
            <div class="group relative overflow-hidden rounded-2xl border border-[#e1e9e2] bg-white p-5 shadow-[0_6px_20px_rgba(16,42,36,0.04)] transition hover:-translate-y-0.5 hover:shadow-[0_12px_28px_rgba(16,42,36,0.09)]">
                <div class="flex items-start justify-between"><span class="flex h-10 w-10 items-center justify-center rounded-xl {{ $iconBg }} {{ $color }}"><svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg></span><span class="text-[0.62rem] font-bold uppercase tracking-wider text-slate-400">Live</span></div>
                <p class="mt-5 text-3xl font-extrabold tracking-[-0.05em] text-[#102a24]">{{ $value }}</p><p class="mt-1 text-xs font-bold text-slate-700">{{ $label }}</p><p class="mt-1 text-[0.68rem] text-slate-500">{{ $sub }}</p>
            </div>
        @endforeach
    </section>

    {{-- Financial pulse --}}
    <section class="grid gap-4 lg:grid-cols-[1.45fr_0.9fr]">
        <div class="overflow-hidden rounded-2xl bg-white shadow-[0_6px_20px_rgba(16,42,36,0.04)] ring-1 ring-[#e1e9e2]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#edf1ed] px-5 py-5 sm:px-6"><div><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-brand-700">Financial pulse</p><h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102a24]">Collections by currency</h2><p class="mt-0.5 text-xs text-slate-500">Successful and confirmed collections, all time.</p></div><a href="{{ route('admin.collections.index') }}" class="text-xs font-extrabold text-brand-800 underline-offset-4 hover:underline">View collections →</a></div>
            <div class="grid gap-3 p-5 sm:grid-cols-2 sm:p-6">
                @forelse($collections as $row)
                    @php $currency = \App\Enums\Currency::tryFrom($row->currency); @endphp
                    <div class="rounded-xl bg-[#f5f9f3] p-4"><div class="flex items-center justify-between"><span class="rounded-full bg-white px-2.5 py-1 text-[0.62rem] font-extrabold text-brand-800 ring-1 ring-brand-100">{{ $row->currency }}</span><span class="text-[0.65rem] font-bold text-slate-500">{{ number_format($row->count) }} payments</span></div><p class="mt-5 text-2xl font-extrabold tracking-tight text-[#102a24]">{{ $currency ? \App\Support\Money::fromMinor((int) $row->total, $currency)->format() : number_format($row->total) }}</p></div>
                @empty <div class="rounded-xl border border-dashed border-slate-200 p-6 text-xs text-slate-500 sm:col-span-2">No collections recorded yet.</div>@endforelse
            </div>
            <div class="grid gap-3 border-t border-[#edf1ed] p-5 sm:grid-cols-2 sm:p-6"><div class="rounded-xl bg-[#edf7e8] p-4"><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.14em] text-brand-800/65">Commission earned</p><div class="mt-2 space-y-1 text-base font-extrabold text-[#102a24]">@forelse($commissions as $currencyCode => $total) @php $currency = \App\Enums\Currency::tryFrom((string) $currencyCode); @endphp<p>{{ $currency ? \App\Support\Money::fromMinor((int) $total, $currency)->format() : $total }}</p>@empty<p>—</p>@endforelse</div></div><div class="rounded-xl bg-[#102a24] p-4 text-white"><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.14em] text-white/45">Net settled</p><div class="mt-2 space-y-1 text-base font-extrabold">@forelse($settled as $currencyCode => $total) @php $currency = \App\Enums\Currency::tryFrom((string) $currencyCode); @endphp<p>{{ $currency ? \App\Support\Money::fromMinor((int) $total, $currency)->format() : $total }}</p>@empty<p>—</p>@endforelse</div></div></div>
        </div>

        <div class="rounded-2xl bg-[#f0f6ed] p-5 ring-1 ring-[#dce9d8] sm:p-6"><div class="flex items-start justify-between"><div><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-brand-700">Action queue</p><h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102a24]">Where to look next</h2></div><span class="rounded-full bg-white px-2.5 py-1 text-[0.62rem] font-extrabold text-brand-800">{{ number_format($stats['active_holds'] + $stats['unmatched_recoveries'] + $stats['failed_payouts']) }} total</span></div><div class="mt-6 space-y-2.5"><a href="{{ route('admin.settlements.index') }}" class="flex items-center justify-between rounded-xl bg-white p-3.5 ring-1 ring-[#e1e9e2] transition hover:ring-brand-300"><span><span class="block text-xs font-extrabold text-[#102a24]">Paid, not settled</span><span class="mt-0.5 block text-[0.68rem] text-slate-500">Settlement pipeline needs attention</span></span><strong class="text-lg text-sky-700">{{ number_format($stats['paid_not_settled']) }}</strong></a><a href="{{ route('admin.settlements.index') }}?status=ready" class="flex items-center justify-between rounded-xl bg-white p-3.5 ring-1 ring-[#e1e9e2] transition hover:ring-brand-300"><span><span class="block text-xs font-extrabold text-[#102a24]">Ready for payout</span><span class="mt-0.5 block text-[0.68rem] text-slate-500">Queued or processing</span></span><strong class="text-lg text-blue-700">{{ number_format($stats['ready_settlements']) }}</strong></a><a href="{{ route('admin.reconciliation.index') }}" class="flex items-center justify-between rounded-xl bg-white p-3.5 ring-1 ring-[#e1e9e2] transition hover:ring-brand-300"><span><span class="block text-xs font-extrabold text-[#102a24]">Settlement holds</span><span class="mt-0.5 block text-[0.68rem] text-slate-500">Awaiting release or review</span></span><strong class="text-lg text-red-700">{{ number_format($stats['active_holds']) }}</strong></a><a href="{{ route('admin.recoveries.index') }}" class="flex items-center justify-between rounded-xl bg-white p-3.5 ring-1 ring-[#e1e9e2] transition hover:ring-brand-300"><span><span class="block text-xs font-extrabold text-[#102a24]">Recovery queue</span><span class="mt-0.5 block text-[0.68rem] text-slate-500">Unmatched or investigating</span></span><strong class="text-lg {{ $stats['stale_recoveries'] > 0 ? 'text-red-700' : 'text-amber-700' }}">{{ number_format($stats['unmatched_recoveries']) }}@if($stats['stale_recoveries'] > 0)<span class="ml-1 text-[0.62rem]">({{ number_format($stats['stale_recoveries']) }} overdue)</span>@endif</strong></a><a href="{{ route('admin.payouts.index') }}?status=failed" class="flex items-center justify-between rounded-xl bg-white p-3.5 ring-1 ring-[#e1e9e2] transition hover:ring-brand-300"><span><span class="block text-xs font-extrabold text-[#102a24]">Failed payouts</span><span class="mt-0.5 block text-[0.68rem] text-slate-500">Do not retry blindly</span></span><strong class="text-lg text-red-700">{{ number_format($stats['failed_payouts']) }}</strong></a></div></div>
    </section>

    {{-- Orders and exceptions --}}
    <section class="grid gap-4 xl:grid-cols-[1.4fr_0.8fr]">
        <div class="overflow-hidden rounded-2xl bg-white shadow-[0_6px_20px_rgba(16,42,36,0.04)] ring-1 ring-[#e1e9e2]"><div class="flex items-center justify-between border-b border-[#edf1ed] px-5 py-5 sm:px-6"><div><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-brand-700">Latest activity</p><h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102a24]">Recent payment orders</h2></div><a href="{{ route('admin.orders.index') }}" class="text-xs font-extrabold text-brand-800 hover:underline">View all →</a></div><div class="overflow-x-auto"><table class="table-nara"><thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>Created</th></tr></thead><tbody>@forelse($recentOrders as $order)<tr><td><a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-xs font-bold text-brand-900 hover:underline">{{ $order->public_reference }}</a><p class="mt-0.5 text-[0.65rem] text-slate-500">{{ $order->creator_name }}</p></td><td class="font-bold">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open' : $order->collectionMoney()->format() }}</td><td><x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" /></td><td class="text-xs text-slate-500">{{ $order->created_at->format('j M, g:ia') }}</td></tr>@empty<tr><td colspan="4" class="py-10 text-center text-xs text-slate-500">No orders yet.</td></tr>@endforelse</tbody></table></div></div>
        <div class="rounded-2xl bg-white p-5 shadow-[0_6px_20px_rgba(16,42,36,0.04)] ring-1 ring-[#e1e9e2] sm:p-6"><div class="flex items-center justify-between"><div><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-red-700">Needs attention</p><h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102a24]">Exceptions</h2></div><a href="{{ route('admin.reconciliation.index') }}" class="text-xs font-extrabold text-brand-800 hover:underline">Resolve →</a></div><div class="mt-5 space-y-2.5">@forelse($exceptions as $order)<a href="{{ route('admin.orders.show', $order) }}" class="block rounded-xl border border-red-100 bg-red-50/60 p-3.5 transition hover:border-red-200 hover:bg-red-50"><div class="flex items-center justify-between gap-2"><span class="font-mono text-[0.68rem] font-bold text-[#102a24]">{{ $order->public_reference }}</span><span class="text-[0.65rem] font-bold text-red-700">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</span></div><p class="mt-1.5 line-clamp-2 text-[0.68rem] leading-relaxed text-slate-600">{{ $order->metadata['review_reason'] ?? 'Manual review required.' }}</p></a>@empty<div class="rounded-xl bg-[#f5f9f3] p-5 text-xs text-slate-500">No open exceptions. Nice.</div>@endforelse</div></div>
    </section>

    {{-- Provider health --}}
    <section class="rounded-2xl bg-white p-5 shadow-[0_6px_20px_rgba(16,42,36,0.04)] ring-1 ring-[#e1e9e2] sm:p-6"><div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-brand-700">Infrastructure</p><h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102a24]">Provider health</h2><p class="mt-0.5 text-xs text-slate-500">Outbound calls only. Inbound webhooks continue during a circuit pause.</p></div>@if(auth('admin')->user()?->role === \App\Enums\AdminRole::SuperAdmin)<a href="{{ route('admin.providers.index') }}" class="text-xs font-extrabold text-brand-800 hover:underline">Provider settings →</a>@endif</div><div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">@foreach($providerHealth as $health)<div class="rounded-xl border border-[#e1e9e2] bg-[#fbfdfb] p-4"><div class="flex items-center justify-between gap-2"><span class="font-mono text-xs font-bold text-[#102a24]">{{ $health['slug'] }}</span><span class="rounded-full px-2 py-1 text-[0.6rem] font-extrabold {{ $health['open'] ? 'bg-red-100 text-red-700' : ($health['failed'] ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700') }}">{{ $health['open'] ? 'Paused' : ($health['failed'] ? 'Degraded' : 'Healthy') }}</span></div><p class="mt-3 text-[0.68rem] text-slate-500">{{ $health['failures'] }} recent failure(s){{ $health['open_until'] ? ' · paused until '.$health['open_until'] : '' }}{{ $health['latency_ms'] ? ' · '.$health['latency_ms'].'ms' : '' }}</p>@if($health['last_error'])<p class="mt-1 line-clamp-2 break-all font-mono text-[0.6rem] text-slate-400">{{ $health['last_error'] }}</p>@endif</div>@endforeach</div></section>
</div>
@endsection
