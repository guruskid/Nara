@extends('layouts.admin')

@section('title', 'Payouts')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Payouts</h1><p class="mt-1 text-xs text-slate-500">Provider payouts. Unknown statuses must be queried before retrying.</p></div>
    <a href="{{ route('admin.reconciliation.index') }}" class="btn btn-secondary btn-sm">Problem queue</a>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-5">
        <div class="sm:col-span-2"><label class="field-label" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Client ref / provider ref / order"></div>
        <div><label class="field-label" for="status">Status</label><select class="input" id="status" name="status"><option value="">All</option>@foreach($statuses as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
        <div><label class="field-label" for="provider">Provider</label><input class="input" id="provider" name="provider" value="{{ request('provider') }}"></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.payouts.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Order</th><th>Client ref</th><th>Provider</th><th>Amount</th><th>Status</th><th>Attempts</th><th></th></tr></thead>
            <tbody>
                @forelse($payouts as $payout)
                    <tr>
                        <td>@if($payout->settlement?->order)<a href="{{ route('admin.orders.show', $payout->settlement->order) }}" class="font-mono text-[0.68rem] font-bold text-brand-900 hover:underline">{{ $payout->settlement->order->public_reference }}</a>@endif</td>
                        <td class="font-mono text-[0.65rem]">{{ $payout->client_reference }}</td>
                        <td class="text-xs font-bold capitalize">{{ $payout->provider }}</td>
                        <td class="font-bold">{{ $payout->amountMoney()->format() }}</td>
                        <td><x-badge :tone="$payout->status->badgeTone()" :label="$payout->status->label()" />@if($payout->failure_reason)<p class="mt-1 max-w-xs text-[0.62rem] text-red-700">{{ $payout->failure_reason }}</p>@endif</td>
                        <td>{{ $payout->attempts }}</td>
                        <td>
                            <div class="flex gap-1.5">
                                @if(auth('admin')->user()?->canManageMoney())
                                    <form method="POST" action="{{ route('admin.payouts.check', $payout) }}">@csrf<button class="btn btn-secondary btn-sm" type="submit">Query</button></form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No payouts found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $payouts->links() }}</div>
@endsection
