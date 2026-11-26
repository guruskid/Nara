@extends('layouts.admin')

@section('title', 'Collection '.$collection->transaction_reference)

@section('content')
<a href="{{ route('admin.collections.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← All collections</a>
<h1 class="mt-1 font-mono text-lg font-extrabold text-brand-950">{{ $collection->transaction_reference }}</h1>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Collection</h2>
        <dl class="mt-3 space-y-3 text-xs">
            <div class="flex justify-between"><dt class="text-slate-500">Amount</dt><dd class="font-extrabold">{{ $collection->money()->format() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Status</dt><dd><x-badge :tone="$collection->status->badgeTone()" :label="$collection->status->label()" /></dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Provider</dt><dd class="font-bold">{{ $collection->provider }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Provider transaction</dt><dd class="font-mono font-bold">{{ $collection->provider_transaction_id }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Paid at</dt><dd class="font-bold">{{ $collection->paid_at?->toDayDateTimeString() ?? '—' }}</dd></div>
        </dl>
    </div>
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Order</h2>
        @if($collection->order)
            <dl class="mt-3 space-y-3 text-xs">
                <div class="flex justify-between"><dt class="text-slate-500">Reference</dt><dd><a href="{{ route('admin.orders.show', $collection->order) }}" class="font-mono font-bold text-brand-900 hover:underline">{{ $collection->order->public_reference }}</a></dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Creator</dt><dd class="font-bold">{{ $collection->order->creator_name }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Beneficiary</dt><dd class="font-bold">{{ $collection->order->beneficiary?->account_name }}</dd></div>
                <div class="flex justify-between"><dt class="text-slate-500">Settlement</dt><dd class="font-bold">{{ $collection->order->settlement?->status->label() ?? '—' }}</dd></div>
            </dl>
        @endif
    </div>
</div>
@endsection
