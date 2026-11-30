@extends('layouts.admin')

@section('title', 'Risk alerts')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Risk alerts</h1>
        <p class="mt-1 text-xs text-slate-500">Review, hold, block or clear orders flagged by risk rules.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.risk.alerts') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <select class="input max-w-[10rem]" name="status">
            @foreach(['open' => 'Open', 'resolved' => 'Resolved', '' => 'All'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select class="input max-w-[14rem]" name="type">
            <option value="">All types</option>
            @foreach($types as $option)
                <option value="{{ $option }}" @selected($type === $option)>{{ $option }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="divide-y divide-line">
        @forelse($alerts as $alert)
            <div class="p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge {{ $alert->severity === 'critical' ? 'badge-red' : ($alert->severity === 'high' ? 'badge-amber' : 'badge-slate') }}">{{ $alert->severity }}</span>
                            <span class="badge badge-slate">{{ $alert->type }}</span>
                            <span class="badge {{ $alert->status === 'open' ? 'badge-amber' : 'badge-green' }}">{{ $alert->status }}</span>
                            <span class="text-[0.65rem] text-slate-500">{{ $alert->created_at?->format('j M Y, g:ia') }}</span>
                        </div>
                        <p class="mt-2 text-xs font-bold text-brand-950">{{ $alert->order?->public_reference ?? 'No order' }} @if($alert->order)<span class="font-normal text-slate-500">· {{ $alert->order->creator_name }} · {{ $alert->order->collectionMoney()->format() }}</span>@endif</p>
                        <p class="mt-1 text-xs text-slate-600">{{ implode(' ', (array) $alert->reasons) }}</p>
                    </div>
                    @if($alert->order)
                        <a href="{{ route('admin.orders.show', $alert->order) }}" class="btn btn-secondary btn-sm">Open order</a>
                    @endif
                </div>

                @if($alert->status === 'open')
                    @if(auth('admin')->user()?->canManageMoney())
                        <form method="POST" action="{{ route('admin.risk.alerts.resolve', $alert) }}" class="mt-3 grid gap-2 sm:grid-cols-[10rem_1fr_8rem_auto]">
                            @csrf
                            <select class="input" name="action">
                                <option value="clear">Clear</option>
                                <option value="hold">Hold payout</option>
                                <option value="block">Block</option>
                            </select>
                            <input class="input" name="note" placeholder="Decision note" required maxlength="1000">
                            <input class="input" name="hold_hours" type="number" min="1" max="168" placeholder="Hold hours">
                            <button class="btn btn-primary btn-sm" type="submit">Resolve</button>
                        </form>
                    @else
                        <p class="mt-2 text-[0.65rem] text-slate-500">Compliance can investigate this alert. Finance or a super administrator must resolve financial actions.</p>
                    @endif
                @else
                    <p class="mt-2 text-xs text-slate-500">Resolution: {{ $alert->resolution }}</p>
                @endif
            </div>
        @empty
            <p class="p-8 text-center text-xs text-slate-500">No alerts.</p>
        @endforelse
    </div>
    <div class="border-t border-line p-4">{{ $alerts->links() }}</div>
</div>
@endsection
