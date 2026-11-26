@extends('layouts.admin')

@section('title', 'Payment orders')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Payment orders</h1>
        <p class="mt-1 text-xs text-slate-500">Search by public reference, provider reference, creator or exact email.</p>
    </div>
    <a href="{{ route('admin.reconciliation.index') }}" class="btn btn-secondary btn-sm">Exception queue</a>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 md:grid-cols-6">
        <div class="md:col-span-2">
            <label class="field-label" for="q">Search</label>
            <input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="NARA ref / bank txn / name / email">
        </div>
        <div>
            <label class="field-label" for="currency">Currency</label>
            <select class="input" id="currency" name="currency">
                <option value="">All</option>
                @foreach(['NGN', 'USD'] as $currency)
                    <option value="{{ $currency }}" @selected(request('currency') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="status">Order status</label>
            <select class="input" id="status" name="status">
                <option value="">All</option>
                @foreach($statuses as $status)
                    <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="field-label" for="settlement_status">Settlement</label>
            <select class="input" id="settlement_status" name="settlement_status">
                <option value="">All</option>
                @foreach(\App\Enums\SettlementStatus::cases() as $status)
                    <option value="{{ $status->value }}" @selected(request('settlement_status') === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2">
            <label class="flex items-center gap-2 pb-2 text-xs font-bold text-slate-600">
                <input type="checkbox" name="review" value="1" class="rounded border-line text-brand-900" @checked(request()->boolean('review'))>
                Review only
            </label>
        </div>
        <div>
            <label class="field-label" for="from">From</label>
            <input type="date" class="input" id="from" name="from" value="{{ request('from') }}">
        </div>
        <div>
            <label class="field-label" for="to">To</label>
            <input type="date" class="input" id="to" name="to" value="{{ request('to') }}">
        </div>
        <div class="flex items-end gap-2 md:col-span-2">
            <button class="btn btn-primary btn-sm" type="submit">Apply filters</button>
            <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary btn-sm">Reset</a>
        </div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead>
                <tr><th>Reference</th><th>Creator</th><th>Requested</th><th>Payout</th><th>Status</th><th>Settlement</th><th>Created</th></tr>
            </thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td>
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-xs font-bold text-brand-900 hover:underline">{{ $order->public_reference }}</a>
                            <p class="mt-0.5 text-[0.65rem] text-slate-500">{{ $order->payment_provider }}</p>
                        </td>
                        <td>
                            <p class="font-bold text-brand-950">{{ $order->creator_name }}</p>
                            <p class="text-[0.65rem] text-slate-500">{{ $order->beneficiary?->bank_name }}</p>
                        </td>
                        <td class="font-bold">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open' : $order->collectionMoney()->format() }}</td>
                        <td class="text-xs font-bold text-slate-600">{{ $order->netSettlementMoney()?->format() ?? '—' }}</td>
                        <td><x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" /></td>
                        <td>
                            @if($order->settlement)
                                <x-badge :tone="$order->settlement->status->badgeTone()" :label="$order->settlement->status->label()" />
                            @else
                                <span class="text-xs text-slate-400">—</span>
                            @endif
                            @if($order->requires_review)
                                <span class="badge badge-red mt-1">Review</span>
                            @endif
                        </td>
                        <td class="text-xs text-slate-500">{{ $order->created_at->format('j M Y') }}<br>{{ $order->created_at->format('g:ia') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No orders matched these filters.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-4">{{ $orders->links() }}</div>
@endsection
