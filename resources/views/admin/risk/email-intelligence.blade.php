@extends('layouts.admin')

@section('title', 'Email and domain intelligence')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Email and domains</h1>
        <p class="mt-1 text-xs text-slate-500">Disposable domains, role accounts, name mismatch, internal domain age and shared-domain clusters.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

<div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @foreach([
        ['Assessments 24h', $stats['assessments_24h']],
        ['High risk 24h', $stats['high_risk_24h']],
        ['Disposable domains', $stats['disposable_domains']],
        ['Shared domains', $stats['shared_domains']],
    ] as [$label, $value])
        <div class="card p-4">
            <p class="text-[0.65rem] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-950">{{ number_format($value) }}</p>
        </div>
    @endforeach
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Domains by beneficiary count</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Domain</th><th>Beneficiaries</th><th>Addresses</th><th>Orders</th><th>Flags</th><th>First seen</th></tr></thead>
            <tbody>
                @forelse($topDomains as $domain)
                    <tr>
                        <td class="font-mono text-xs font-bold">{{ $domain->domain }}</td>
                        <td class="font-bold">{{ $domain->beneficiary_count }}</td>
                        <td class="text-xs">{{ $domain->address_count }}</td>
                        <td class="text-xs text-slate-500">{{ $domain->order_count }}</td>
                        <td class="flex flex-wrap gap-1">
                            @if($domain->is_disposable)<span class="badge badge-red">disposable</span>@endif
                            @if($domain->is_free)<span class="badge badge-slate">free</span>@endif
                        </td>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $domain->first_seen_at?->format('j M Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No domain profiles yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.risk.email-intelligence') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <label class="field-label self-center" for="min_score">Minimum score</label>
        <input class="input max-w-[10rem]" id="min_score" name="min_score" type="number" min="0" max="100" value="{{ $minScore }}">
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Order</th><th>Beneficiary</th><th>Domain</th><th>Score</th><th>Rules</th><th></th></tr></thead>
            <tbody>
                @forelse($assessments as $assessment)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $assessment->assessed_at?->format('j M g:ia') }}</td>
                        <td class="font-mono text-[0.65rem] font-bold">{{ $assessment->order?->public_reference ?? '—' }}</td>
                        <td class="text-xs">{{ $assessment->order?->beneficiary?->full_name ?? $assessment->order?->beneficiary?->account_name ?? '—' }}</td>
                        <td class="font-mono text-[0.65rem]">{{ $assessment->domain ?? '—' }}</td>
                        <td><span class="badge {{ $assessment->risk_score >= 70 ? 'badge-red' : ($assessment->risk_score >= 50 ? 'badge-amber' : 'badge-slate') }}">{{ $assessment->risk_score }} · {{ $assessment->risk_level }}</span></td>
                        <td class="max-w-md text-xs text-slate-600">{{ implode(' ', (array) $assessment->triggered_rules) ?: '—' }}</td>
                        <td>@if($assessment->order)<a href="{{ route('admin.orders.show', $assessment->order) }}" class="btn btn-secondary btn-sm">Order</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No email assessments.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $assessments->links() }}</div>
</div>
@endsection
