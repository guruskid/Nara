@extends('layouts.admin')

@section('title', 'Conversion #'.$conversion->id)

@section('content')
<a href="{{ route('admin.conversions.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← All conversions</a>
<h1 class="mt-1 font-mono text-lg font-extrabold text-brand-950">{{ $conversion->provider_reference ?? 'Conversion '.$conversion->id }}</h1>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Conversion</h2>
        <dl class="mt-3 space-y-3 text-xs">
            <div class="flex justify-between"><dt class="text-slate-500">Provider</dt><dd class="font-bold">{{ $conversion->provider }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd><x-badge :tone="in_array($conversion->status, ['completed','successful']) ? 'green' : ($conversion->status === 'failed' ? 'red' : 'amber')" :label="ucfirst($conversion->status)" /></dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Source</dt><dd class="font-bold">{{ \App\Support\Money::fromMinor($conversion->source_amount_minor, $conversion->source_currency)->format() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Destination</dt><dd class="font-bold">{{ $conversion->destinationMoney()?->format() ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Quoted rate</dt><dd class="font-mono">{{ $conversion->quoted_rate ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Executed rate</dt><dd class="font-mono font-bold">{{ $conversion->executed_rate ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Fees</dt><dd class="font-bold">{{ \App\Support\Money::fromMinor($conversion->fees_minor, $conversion->destination_currency)->format() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Executed</dt><dd class="font-bold">{{ $conversion->executed_at?->toDayDateTimeString() ?? '—' }}</dd></div>
        </dl>
    </div>
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Quote</h2>
        @if($conversion->quote)
            <dl class="mt-3 space-y-3 text-xs">
                <div class="flex justify-between"><dt class="text-slate-500">Provider reference</dt><dd class="font-mono font-bold">{{ $conversion->quote->provider_reference }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Rate</dt><dd class="font-mono">{{ $conversion->quote->rate }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Provider fee</dt><dd class="font-bold">{{ \App\Support\Money::fromMinor($conversion->quote->provider_fee_minor, $conversion->quote->destination_currency)->format() }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Expires</dt><dd class="font-bold">{{ $conversion->quote->expires_at?->toDayDateTimeString() ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd class="font-bold">{{ $conversion->quote->status }}</dd></div>
            </dl>
        @else
            <p class="mt-3 text-xs text-slate-500">No quote linked.</p>
        @endif
        @if($conversion->order)
            <a href="{{ route('admin.orders.show', $conversion->order) }}" class="btn btn-secondary btn-sm mt-4">Open order</a>
        @endif
    </div>
</div>
@endsection
