@extends('layouts.admin')

@section('title', 'Currency conversions')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Currency conversions</h1><p class="mt-1 text-xs text-slate-500">Executable quotes and final executed rates.</p></div>
    <div class="flex gap-2">@foreach($volume as $currency => $total)@php $enum = \App\Enums\Currency::tryFrom((string) $currency); @endphp<span class="badge badge-green">{{ $currency }} {{ $enum ? \App\Support\Money::fromMinor((int) $total, $enum)->format(false) : $total }}</span>@endforeach</div>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-4">
        <div class="sm:col-span-2"><label class="field-label" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Order or provider reference"></div>
        <div><label class="field-label" for="status">Status</label><select class="input" id="status" name="status"><option value="">All</option>@foreach(['pending','processing','completed','failed'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.conversions.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Order</th><th>Pair</th><th>Source</th><th>Destination</th><th>Quoted rate</th><th>Executed rate</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($conversions as $conversion)
                    <tr>
                        <td>@if($conversion->order)<a href="{{ route('admin.orders.show', $conversion->order) }}" class="font-mono text-[0.68rem] font-bold text-brand-900 hover:underline">{{ $conversion->order->public_reference }}</a>@endif</td>
                        <td class="text-xs font-bold">{{ $conversion->source_currency->value }} → {{ $conversion->destination_currency->value }}</td>
                        <td>{{ \App\Support\Money::fromMinor($conversion->source_amount_minor, $conversion->source_currency)->format() }}</td>
                        <td class="font-bold">{{ $conversion->destinationMoney()?->format() ?? '—' }}</td>
                        <td class="font-mono text-xs">{{ $conversion->quoted_rate }}</td>
                        <td class="font-mono text-xs font-bold">{{ $conversion->executed_rate ?? '—' }}</td>
                        <td><a href="{{ route('admin.conversions.show', $conversion) }}"><x-badge :tone="in_array($conversion->status, ['completed','successful']) ? 'green' : ($conversion->status === 'failed' ? 'red' : 'amber')" :label="ucfirst($conversion->status)" /></a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No conversions found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $conversions->links() }}</div>
@endsection
