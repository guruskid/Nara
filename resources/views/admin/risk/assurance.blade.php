@extends('layouts.admin')

@section('title', 'Fraud assurance')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Fraud assurance</h1>
        <p class="mt-1 text-xs text-slate-500">Detection, review, KYC and reporting metrics for the last 30 days.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

<div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @foreach([
        ['Open alerts', $metrics['alerts_open']],
        ['Resolved alerts 30d', $metrics['alerts_resolved_30d']],
        ['Average alert resolution', $metrics['average_alert_hours'].'h'],
        ['Active holds', $metrics['holds_active']],
        ['Holds released 30d', $metrics['holds_released_30d']],
        ['KYC pending', $metrics['kyc_pending']],
        ['KYC verified 30d', $metrics['kyc_verified_30d']],
        ['Open cases', $metrics['cases_open']],
        ['Filed cases', $metrics['cases_filed']],
        ['Draft SAR/STR', $metrics['filings_draft']],
        ['Submitted SAR/STR', $metrics['filings_submitted']],
        ['Screening attention', $metrics['screenings_pending']],
        ['Destination reviews', $metrics['destination_holds']],
    ] as [$label, $value])
        <div class="card p-4">
            <p class="text-[0.65rem] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-950">{{ is_string($value) ? $value : number_format($value) }}</p>
        </div>
    @endforeach
</div>

<div class="card mt-4 p-5">
    <h2 class="text-sm font-extrabold text-brand-950">Audit-chain integrity</h2>
    @if($auditChain['valid'])
        <p class="mt-2 text-xs font-bold text-brand-700">Valid · {{ $auditChain['checked'] }} entries checked.</p>
    @else
        <p class="mt-2 text-xs font-bold text-red-700">Broken at sequence {{ $auditChain['broken_at'] }} · {{ $auditChain['checked'] }} entries checked. Investigate immediately.</p>
    @endif
    <p class="mt-2 text-[0.65rem] text-slate-500">Run <code>php artisan nara:verify-audit-chain</code> for a full verification. Off-server WORM and SIEM shipping require infrastructure approval.</p>
</div>

<div class="card mt-4 p-5">
    <h2 class="text-sm font-extrabold text-brand-950">Assurance checklist</h2>
    <ul class="mt-2 space-y-1.5 text-xs leading-relaxed text-slate-600">
        <li>Independent AML/CFT audit — organisational</li>
        <li>Penetration test and red-team fraud exercise — organisational</li>
        <li>Bug bounty and responsible disclosure — organisational</li>
        <li>Fraud loss, recovery and reserve tracking — finance</li>
        <li>NFIU/FinCEN/OFAC reporting readiness — compliance</li>
        <li>Live sanctions, PEP and identity providers — provider-gated</li>
    </ul>
</div>
@endsection
