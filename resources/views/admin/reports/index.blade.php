@extends('layouts.admin')

@section('title', 'Financial reports')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Financial reports</h1><p class="mt-1 text-xs text-slate-500">Collections, commission, settlements, payouts, FX and the immutable ledger.</p></div>
    <div class="flex flex-wrap gap-2">
        @foreach(['collections','commissions','settlements','payouts','conversions','ledger'] as $type)
            <a href="{{ route('admin.reports.export', ['type' => $type, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="btn btn-secondary btn-sm">CSV {{ $type }}</a>
        @endforeach
    </div>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="flex flex-wrap items-end gap-3">
        <div><label class="field-label" for="from">From</label><input type="date" class="input" id="from" name="from" value="{{ $from->toDateString() }}"></div>
        <div><label class="field-label" for="to">To</label><input type="date" class="input" id="to" name="to" value="{{ $to->toDateString() }}"></div>
        <button class="btn btn-primary btn-sm" type="submit">Update range</button>
    </div>
</form>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Collections</h2></div>
        <table class="table-nara">
            <thead><tr><th>Currency</th><th>Count</th><th>Total</th></tr></thead>
            <tbody>
                @forelse($collections as $row)
                    @php $currency = \App\Enums\Currency::tryFrom($row->currency); @endphp
                    <tr><td class="font-bold">{{ $row->currency }}</td><td>{{ number_format($row->count) }}</td><td class="font-extrabold">{{ $currency ? \App\Support\Money::fromMinor((int) $row->total, $currency)->format() : $row->total }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-center text-xs text-slate-500">No data in range.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Commission &amp; provider fees</h2></div>
        <table class="table-nara">
            <thead><tr><th>Currency</th><th>Count</th><th>Commission</th><th>Provider fees</th></tr></thead>
            <tbody>
                @forelse($commissions as $row)
                    @php $currency = \App\Enums\Currency::tryFrom($row->currency); @endphp
                    <tr>
                        <td class="font-bold">{{ $row->currency }}</td><td>{{ number_format($row->count) }}</td>
                        <td class="font-extrabold text-brand-900">{{ $currency ? \App\Support\Money::fromMinor((int) $row->total, $currency)->format() : $row->total }}</td>
                        <td>{{ $currency ? \App\Support\Money::fromMinor((int) $row->fees, $currency)->format() : $row->fees }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-xs text-slate-500">No data in range.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Settlements</h2></div>
        <table class="table-nara">
            <thead><tr><th>Currency</th><th>Status</th><th>Count</th><th>Net</th></tr></thead>
            <tbody>
                @forelse($settlements as $row)
                    @php $currency = \App\Enums\Currency::tryFrom($row->settlement_currency); @endphp
                    <tr><td class="font-bold">{{ $row->settlement_currency }}</td><td class="text-xs">{{ $row->status }}</td><td>{{ number_format($row->count) }}</td><td class="font-extrabold">{{ $currency ? \App\Support\Money::fromMinor((int) $row->total, $currency)->format() : $row->total }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-center text-xs text-slate-500">No data in range.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Payouts</h2></div>
        <table class="table-nara">
            <thead><tr><th>Currency</th><th>Status</th><th>Count</th><th>Total</th></tr></thead>
            <tbody>
                @forelse($payouts as $row)
                    @php $currency = \App\Enums\Currency::tryFrom($row->currency); @endphp
                    <tr><td class="font-bold">{{ $row->currency }}</td><td class="text-xs">{{ $row->status }}</td><td>{{ number_format($row->count) }}</td><td class="font-extrabold">{{ $currency ? \App\Support\Money::fromMinor((int) $row->total, $currency)->format() : $row->total }}</td></tr>
                @empty
                    <tr><td colspan="4" class="text-center text-xs text-slate-500">No data in range.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card overflow-hidden lg:col-span-2">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Currency conversions</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Pair</th><th>Status</th><th>Count</th><th>Source total</th><th>Destination total</th></tr></thead>
                <tbody>
                    @forelse($conversions as $row)
                        @php $source = \App\Enums\Currency::tryFrom($row->source_currency); $destination = \App\Enums\Currency::tryFrom($row->destination_currency); @endphp
                        <tr>
                            <td class="font-bold">{{ $row->source_currency }} → {{ $row->destination_currency }}</td>
                            <td class="text-xs">{{ $row->status }}</td>
                            <td>{{ number_format($row->count) }}</td>
                            <td>{{ $source ? \App\Support\Money::fromMinor((int) $row->source_total, $source)->format() : $row->source_total }}</td>
                            <td class="font-extrabold">{{ $destination ? \App\Support\Money::fromMinor((int) $row->destination_total, $destination)->format() : $row->destination_total }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-xs text-slate-500">No data in range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card overflow-hidden lg:col-span-2">
        <div class="flex items-center justify-between border-b border-line px-5 py-4">
            <h2 class="text-sm font-extrabold text-brand-950">Ledger totals</h2>
            <a href="{{ route('admin.ledger.index') }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">Open ledger</a>
        </div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Currency</th><th>Entry type</th><th>Entries</th><th>Debit</th><th>Credit</th></tr></thead>
                <tbody>
                    @forelse($ledger as $row)
                        @php $currency = \App\Enums\Currency::tryFrom($row->currency); @endphp
                        <tr>
                            <td class="font-bold">{{ $row->currency }}</td>
                            <td class="text-xs capitalize">{{ str_replace('_', ' ', $row->entry_type) }}</td>
                            <td>{{ number_format($row->entries) }}</td>
                            <td>{{ $currency ? \App\Support\Money::fromMinor((int) $row->debit, $currency)->format() : $row->debit }}</td>
                            <td>{{ $currency ? \App\Support\Money::fromMinor((int) $row->credit, $currency)->format() : $row->credit }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-xs text-slate-500">No ledger entries in range.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
