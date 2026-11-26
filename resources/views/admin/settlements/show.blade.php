@extends('layouts.admin')

@section('title', 'Settlement #'.$settlement->id)

@section('content')
<a href="{{ route('admin.settlements.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← All settlements</a>
<div class="mt-1 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-lg font-extrabold text-brand-950">Settlement for {{ $settlement->order->public_reference }}</h1>
    <x-badge :tone="$settlement->status->badgeTone()" :label="$settlement->status->label()" />
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Amounts</h2>
        <dl class="mt-3 space-y-3 text-xs">
            <div class="flex justify-between"><dt class="text-slate-500">Gross</dt><dd class="font-bold">{{ $settlement->grossMoney()->format() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Commission</dt><dd class="font-bold">{{ \App\Support\Money::fromMinor($settlement->commission_minor, $settlement->settlement_currency)->format() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Provider fee</dt><dd class="font-bold">{{ \App\Support\Money::fromMinor($settlement->provider_fee_minor, $settlement->settlement_currency)->format() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Net</dt><dd class="font-extrabold text-brand-900">{{ $settlement->netMoney()->format() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Exchange rate</dt><dd class="font-bold">{{ $settlement->exchange_rate ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Attempts</dt><dd class="font-bold">{{ $settlement->attempts }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Failure</dt><dd class="text-red-700">{{ $settlement->failure_reason ?? '—' }}</dd></div>
        </dl>
    </div>
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Beneficiary</h2>
        <dl class="mt-3 space-y-3 text-xs">
            <div class="flex justify-between"><dt class="text-slate-500">Name</dt><dd class="font-bold">{{ $settlement->beneficiary->account_name }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Bank</dt><dd class="font-bold">{{ $settlement->beneficiary->bank_name }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Account</dt><dd class="font-mono font-bold">{{ $settlement->beneficiary->maskedAccountNumber() }}</dd></div>
            <div class="flex justify-between"><dt class="text-slate-500">Order</dt><dd><a href="{{ route('admin.orders.show', $settlement->order) }}" class="font-mono font-bold text-brand-900 hover:underline">{{ $settlement->order->public_reference }}</a></dd></div>
        </dl>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Payouts</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Client ref</th><th>Provider ref</th><th>Amount</th><th>Status</th><th>Attempts</th><th>Last checked</th></tr></thead>
            <tbody>
                @forelse($settlement->payouts as $payout)
                    <tr>
                        <td class="font-mono text-[0.68rem]">{{ $payout->client_reference }}</td>
                        <td class="font-mono text-[0.68rem]">{{ $payout->provider_reference }}</td>
                        <td class="font-bold">{{ $payout->amountMoney()->format() }}</td>
                        <td><x-badge :tone="$payout->status->badgeTone()" :label="$payout->status->label()" /></td>
                        <td>{{ $payout->attempts }}</td>
                        <td class="text-xs text-slate-500">{{ $payout->last_checked_at?->format('j M g:ia') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-xs text-slate-500">No payout yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
