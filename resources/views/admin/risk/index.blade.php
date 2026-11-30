@extends('layouts.admin')

@section('title', 'Risk & compliance')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Risk &amp; compliance</h1>
        <p class="mt-1 text-xs text-slate-500">Fraud alerts, blocklists, sanctions screening, compliance cases and dual approvals.</p>
    </div>
</div>

<div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
    @foreach([
        ['Open alerts', $openAlerts, 'admin.risk.alerts'],
        ['Active holds', $activeHolds, 'admin.risk.alerts'],
        ['Funds held (NGN)', number_format($fundsHeld / 100, 2), 'admin.risk.alerts'],
        ['Verified beneficiaries', $verifiedBeneficiaries, 'admin.beneficiaries.index'],
        ['Pending KYC', $pendingKyc, 'admin.beneficiaries.index'],
        ['Rejected KYC', $rejectedKyc, 'admin.beneficiaries.index'],
        ['High-risk beneficiaries', $highRiskBeneficiaries, 'admin.beneficiaries.index'],
        ['Open cases', $openCases, 'admin.risk.cases'],
        ['Pending approvals', $pendingApprovals, 'admin.risk.approvals'],
        ['Unscreened', $unscreened, 'admin.risk.screenings'],
    ] as [$label, $value, $route])
        <a href="{{ route($route) }}" class="stat-card block hover:border-brand-200">
            <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">{{ $label }}</p>
            <p class="mt-2 text-2xl font-extrabold text-brand-950">{{ is_string($value) ? $value : number_format($value) }}</p>
        </a>
    @endforeach
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Recent alerts</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Order</th><th>Type</th><th>Severity</th><th>Status</th><th>Reasons</th></tr></thead>
            <tbody>
                @forelse($recentAlerts as $alert)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $alert->created_at?->format('j M g:ia') }}</td>
                        <td class="font-mono text-[0.65rem]">{{ $alert->order?->public_reference ?? '—' }}</td>
                        <td><span class="badge badge-slate">{{ $alert->type }}</span></td>
                        <td><span class="badge {{ $alert->severity === 'critical' ? 'badge-red' : ($alert->severity === 'high' ? 'badge-amber' : 'badge-slate') }}">{{ $alert->severity }}</span></td>
                        <td><span class="badge {{ $alert->status === 'open' ? 'badge-amber' : 'badge-green' }}">{{ $alert->status }}</span></td>
                        <td class="max-w-md text-xs text-slate-600">{{ implode(' ', (array) $alert->reasons) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No risk alerts.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
