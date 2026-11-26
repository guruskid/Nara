@extends('layouts.admin')

@section('title', 'Financial ledger')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Financial ledger</h1><p class="mt-1 text-xs text-slate-500">Append-only double-entry records. Updates and deletes are blocked at the model layer.</p></div>
    <a href="{{ route('admin.reports.export', ['type' => 'ledger', 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="btn btn-secondary btn-sm">Export CSV</a>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-5">
        <div><label class="field-label" for="from">From</label><input type="date" class="input" id="from" name="from" value="{{ $from->toDateString() }}"></div>
        <div><label class="field-label" for="to">To</label><input type="date" class="input" id="to" name="to" value="{{ $to->toDateString() }}"></div>
        <div><label class="field-label" for="type">Entry type</label><select class="input" id="type" name="type"><option value="">All</option>@foreach($types as $type)<option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>@endforeach</select></div>
        <div><label class="field-label" for="currency">Currency</label><select class="input" id="currency" name="currency"><option value="">All</option>@foreach(['NGN','USD'] as $c)<option value="{{ $c }}" @selected(request('currency') === $c)>{{ $c }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.ledger.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Date</th><th>Reference</th><th>Order</th><th>Type</th><th>Debit</th><th>Credit</th><th>Accounts</th></tr></thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td class="text-[0.65rem] text-slate-500">{{ $entry->created_at?->format('j M Y g:ia') }}</td>
                        <td class="font-mono text-[0.62rem] font-bold text-brand-950">{{ $entry->transaction_reference }}</td>
                        <td>@if($entry->order)<a href="{{ route('admin.orders.show', $entry->order) }}" class="font-mono text-[0.62rem] font-bold text-brand-900 hover:underline">{{ $entry->order->public_reference }}</a>@endif</td>
                        <td class="text-xs capitalize">{{ str_replace('_', ' ', $entry->entry_type->value) }}</td>
                        <td class="font-bold">{{ \App\Support\Money::fromMinor($entry->debit_minor, $entry->currency)->format() }}</td>
                        <td class="font-bold">{{ \App\Support\Money::fromMinor($entry->credit_minor, $entry->currency)->format() }}</td>
                        <td class="text-[0.62rem] text-slate-500">{{ $entry->debit_account }}<br>{{ $entry->credit_account }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No ledger entries.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $entries->links() }}</div>
@endsection
