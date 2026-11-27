@extends('layouts.admin')

@section('title', 'Reconciliation')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Reconciliation</h1><p class="mt-1 text-xs text-slate-500">Every exception must be resolved with provider evidence, never by assumption.</p></div>
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Orders requiring review</h2></div>
        <div class="divide-y divide-line">
            @forelse($reviewOrders as $order)
                <a href="{{ route('admin.orders.show', $order) }}" class="block p-4 hover:bg-red-50/40">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-mono text-xs font-bold text-brand-950">{{ $order->public_reference }}</span>
                        <span class="text-xs font-extrabold">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</span>
                    </div>
                    <p class="mt-1 text-[0.68rem] text-slate-600">{{ $order->metadata['review_reason'] ?? 'Manual review required.' }}</p>
                    <p class="mt-1 text-[0.62rem] text-slate-400">{{ $order->updated_at->diffForHumans() }} · {{ $order->payment_provider }}</p>
                </a>
            @empty
                <p class="p-5 text-xs text-slate-500">No orders under review.</p>
            @endforelse
        </div>
        <div class="p-3">{{ $reviewOrders->links() }}</div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Provider attempts &amp; unmatched events</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Status</th><th>Order</th><th>Amount</th><th>Reason</th><th>Time</th></tr></thead>
                <tbody>
                    @forelse($unmatched as $attempt)
                        <tr>
                            <td><span class="badge badge-red">{{ $attempt->status }}</span></td>
                            <td>@if($attempt->order)<a href="{{ route('admin.orders.show', $attempt->order) }}" class="font-mono text-[0.65rem] font-bold text-brand-900 hover:underline">{{ $attempt->order->public_reference }}</a>@else<span class="text-xs text-slate-500">Unmatched</span>@endif</td>
                            <td class="text-xs font-bold">{{ $attempt->amount_minor !== null && $attempt->currency ? \App\Support\Money::fromMinor($attempt->amount_minor, $attempt->currency)->format() : '—' }}</td>
                            <td class="max-w-xs text-[0.65rem] text-slate-600">{{ $attempt->failure_reason }}</td>
                            <td class="text-[0.65rem] text-slate-500">{{ $attempt->created_at?->format('j M g:ia') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-xs text-slate-500">No unmatched attempts.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $unmatched->links() }}</div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Payouts needing attention</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Order</th><th>Client ref</th><th>Amount</th><th>Status</th><th>Last checked</th></tr></thead>
                <tbody>
                    @forelse($problemPayouts as $payout)
                        <tr>
                            <td>@if($payout->settlement?->order)<a href="{{ route('admin.orders.show', $payout->settlement->order) }}" class="font-mono text-[0.65rem] font-bold text-brand-900 hover:underline">{{ $payout->settlement->order->public_reference }}</a>@endif</td>
                            <td class="font-mono text-[0.62rem]">{{ $payout->client_reference }}</td>
                            <td class="font-bold">{{ $payout->amountMoney()->format() }}</td>
                            <td><x-badge :tone="$payout->status->badgeTone()" :label="$payout->status->label()" /></td>
                            <td class="text-[0.65rem] text-slate-500">{{ $payout->last_checked_at?->diffForHumans() ?? 'never' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-xs text-slate-500">No problem payouts.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $problemPayouts->links() }}</div>
    </div>

    <div class="card overflow-hidden lg:col-span-2">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Daily reconciliation reports</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Date</th><th>Status</th><th>Open review</th><th>Unknown/failed payouts</th><th>Failed webhooks</th><th>Generated</th></tr></thead>
                <tbody>
                    @forelse($reports as $report)
                        <tr>
                            <td class="font-bold">{{ $report->report_date->format('j M Y') }}</td>
                            <td><span class="badge {{ $report->status === 'balanced' ? 'badge-green' : 'badge-red' }}">{{ ucfirst($report->status) }}</span></td>
                            <td>{{ $report->metrics['open_review_orders'] ?? 0 }}</td>
                            <td>{{ $report->metrics['unknown_or_failed_payouts'] ?? 0 }}</td>
                            <td>{{ $report->metrics['failed_webhooks'] ?? 0 }}</td>
                            <td class="text-xs text-slate-500">{{ $report->generated_at?->format('j M Y, g:ia') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-xs text-slate-500">No reports generated yet. Run <code>php artisan nara:daily-reconciliation</code>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Recent webhook failures</h2>
        <div class="mt-3 space-y-2">
            @forelse($webhookFailures as $failure)
                <a href="{{ route('admin.webhooks.show', $failure) }}" class="block rounded-lg border border-red-100 p-3 hover:bg-red-50/40">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold">#{{ $failure->id }} · {{ $failure->provider }}</span>
                        <span class="text-[0.62rem] text-slate-500">{{ $failure->created_at->diffForHumans() }}</span>
                    </div>
                    <p class="mt-1 text-[0.65rem] text-slate-600">{{ $failure->failure_reason ?? $failure->status }}</p>
                </a>
            @empty
                <p class="text-xs text-slate-500">No webhook failures.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
