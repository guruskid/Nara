@extends('layouts.admin')

@section('title', 'Device and behavioural intelligence')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Device and behaviour</h1>
        <p class="mt-1 text-xs text-slate-500">New-device, velocity, shared-IP and API-key signals recorded before a payment request is issued.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

<div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @foreach([
        ['Known devices', $stats['devices']],
        ['New devices 24h', $stats['new_devices_24h']],
        ['Assessments 24h', $stats['assessments_24h']],
        ['High risk 24h', $stats['high_risk_24h']],
    ] as [$label, $value])
        <div class="card p-4">
            <p class="text-[0.65rem] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-950">{{ number_format($value) }}</p>
        </div>
    @endforeach
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Devices creating orders for multiple beneficiaries</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Device hash</th><th>Accounts</th><th>Orders</th></tr></thead>
                <tbody>
                    @forelse($topDevices as $device)
                        <tr>
                            <td class="max-w-[18rem] break-all font-mono text-[0.62rem]">{{ $device->device_hash }}</td>
                            <td class="font-bold">{{ $device->accounts }}</td>
                            <td class="text-xs text-slate-500">{{ $device->orders }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-6 text-center text-xs text-slate-500">No shared devices in the last 24 hours.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">IP addresses shared by multiple devices</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>IP hash</th><th>Devices</th><th>Orders</th></tr></thead>
                <tbody>
                    @forelse($topIps as $ip)
                        <tr>
                            <td class="max-w-[18rem] break-all font-mono text-[0.62rem]">{{ $ip->ip_hash }}</td>
                            <td class="font-bold">{{ $ip->devices }}</td>
                            <td class="text-xs text-slate-500">{{ $ip->orders }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-6 text-center text-xs text-slate-500">No shared IP addresses detected.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.risk.device-intelligence') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <label class="field-label self-center" for="min_score">Minimum score</label>
        <input class="input max-w-[10rem]" id="min_score" name="min_score" type="number" min="0" max="100" value="{{ $minScore }}">
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Order</th><th>Beneficiary</th><th>Device</th><th>Score</th><th>Rules</th><th></th></tr></thead>
            <tbody>
                @forelse($assessments as $assessment)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $assessment->assessed_at?->format('j M g:ia') }}</td>
                        <td class="font-mono text-[0.65rem] font-bold">{{ $assessment->order?->public_reference ?? '—' }}</td>
                        <td class="text-xs">{{ $assessment->order?->beneficiary?->full_name ?? $assessment->order?->beneficiary?->account_name ?? '—' }}</td>
                        <td class="max-w-[12rem] break-all font-mono text-[0.58rem] text-slate-500">{{ $assessment->device_hash ?? '—' }}</td>
                        <td><span class="badge {{ $assessment->risk_score >= 70 ? 'badge-red' : ($assessment->risk_score >= 50 ? 'badge-amber' : 'badge-slate') }}">{{ $assessment->risk_score }} · {{ $assessment->risk_level }}</span></td>
                        <td class="max-w-md text-xs text-slate-600">{{ implode(' ', (array) $assessment->triggered_rules) ?: '—' }}</td>
                        <td>@if($assessment->order)<a href="{{ route('admin.orders.show', $assessment->order) }}" class="btn btn-secondary btn-sm">Order</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No behavioural assessments.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $assessments->links() }}</div>
</div>
@endsection
