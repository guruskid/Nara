@extends('layouts.admin')

@section('title', 'Emergency controls')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Emergency controls</h1>
        <p class="mt-1 text-xs text-slate-500">Immediate operational kill switches. Every change is audited.</p>
    </div>
    <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary btn-sm">Dashboard</a>
</div>

@include('partials.flashes')

<div class="mt-4 space-y-4">
    @foreach($controls as $control)
        <div class="card p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-brand-950">{{ $control['label'] }}</h2>
                    <p class="mt-0.5 font-mono text-[0.62rem] text-slate-500">{{ $control['key'] }}</p>
                    @if($control['record'])
                        <p class="mt-2 text-xs text-slate-600">Reason: {{ $control['record']->reason }}</p>
                        <p class="mt-0.5 text-[0.62rem] text-slate-500">Updated {{ $control['record']->updated_at?->format('j M Y, g:ia') }} by {{ $control['record']->updatedBy?->email ?? 'system' }}</p>
                    @endif
                </div>
                <span class="badge {{ $control['record']?->enabled ? 'badge-red' : 'badge-slate' }}">{{ $control['record']?->enabled ? 'ACTIVE' : 'Inactive' }}</span>
            </div>

            <form method="POST" action="{{ route('admin.emergency.update') }}" class="mt-3 grid gap-2 sm:grid-cols-[10rem_1fr_auto]" onsubmit="return confirm('Change this emergency control?');">
                @csrf
                <input type="hidden" name="key" value="{{ $control['key'] }}">
                <select class="input" name="enabled">
                    <option value="0" @selected(! $control['record']?->enabled)>Disable</option>
                    <option value="1" @selected($control['record']?->enabled)>Enable</option>
                </select>
                <input class="input" name="reason" placeholder="Reason for change" required maxlength="1000">
                <button class="btn btn-primary btn-sm" type="submit">Apply</button>
            </form>
        </div>
    @endforeach
</div>

<div class="card mt-4 p-5">
    <h2 class="text-sm font-extrabold text-brand-950">Scope</h2>
    <ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-slate-600">
        <li><strong>Pause new payment requests</strong> blocks order creation. Existing paid orders continue through review.</li>
        <li><strong>Pause automatic settlements</strong> stops new settlement preparation. Existing payouts are not reversed.</li>
        <li><strong>Pause provider payouts</strong> holds payout initiation. Settlement records remain intact.</li>
        <li>Use these controls for incidents, provider outages, suspected fraud waves or regulatory instructions.</li>
    </ul>
</div>
@endsection
