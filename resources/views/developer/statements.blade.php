@extends('layouts.app')

@section('title', 'Settlement statements')
@section('description', 'Download monthly NARA settlement statements.')

@section('content')
<div class="container-nara py-8 sm:py-12">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer portal</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Settlement statements</h1>
            <p class="mt-1 text-sm text-slate-600">Provider-confirmed settled orders for the selected month.</p>
        </div>
        <a href="{{ route('developer.dashboard') }}" class="btn btn-secondary btn-sm">Back to dashboard</a>
    </div>

    @include('partials.flashes')

    <form method="GET" action="{{ route('developer.statements.index') }}" class="card mt-6 flex flex-wrap items-end gap-3 p-5">
        <div>
            <label class="field-label" for="month">Month</label>
            <input class="input" id="month" name="month" type="month" value="{{ $month }}" required>
        </div>
        <button class="btn btn-primary btn-sm" type="submit">View statement</button>
        <a href="{{ route('developer.statements.export', ['month' => $month]) }}" class="btn btn-secondary btn-sm">Download CSV</a>
    </form>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach([
            ['Settled orders', number_format($summary['count'])],
            ['Gross collected', \App\Support\Money::fromMinor($summary['gross_minor'], \App\Enums\Currency::from($summary['currency']))->format()],
            ['Commission', \App\Support\Money::fromMinor($summary['commission_minor'], \App\Enums\Currency::from($summary['currency']))->format()],
            ['Net payout', \App\Support\Money::fromMinor($summary['net_minor'], \App\Enums\Currency::from($summary['currency']))->format()],
        ] as [$label, $value])
            <div class="stat-card">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-xl font-extrabold text-brand-950">{{ $value }}</p>
            </div>
        @endforeach
    </div>

    <div class="card mt-5 overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Statement lines</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Reference</th><th>Collected</th><th>Commission</th><th>Provider fee</th><th>Net payout</th><th>Settled</th><th>Payout reference</th><th></th></tr></thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td class="font-mono text-[0.65rem] font-bold">{{ $order->public_reference }}</td>
                            <td class="text-xs">{{ $order->collectionMoney()->format() }}</td>
                            <td class="text-xs">{{ $order->commissionMoney()->format() }}</td>
                            <td class="text-xs">{{ $order->providerFeeMoney()->format() }}</td>
                            <td class="text-xs font-bold">{{ $order->netSettlementMoney()?->format() ?? '—' }}</td>
                            <td class="text-xs text-slate-500">{{ $order->settled_at?->format('j M Y') ?? '—' }}</td>
                            <td class="max-w-[12rem] break-all font-mono text-[0.65rem] text-slate-500">{{ $order->settlement?->payout_reference ?? '—' }}</td>
                            <td><a href="{{ route('developer.dashboard') }}" class="btn btn-secondary btn-sm">Dashboard</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-8 text-center text-xs text-slate-500">No settled orders for {{ $month }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
