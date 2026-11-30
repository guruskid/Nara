@extends('layouts.admin')

@section('title', 'Identity links')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Identity links</h1>
        <p class="mt-1 text-xs text-slate-500">Link devices, IPs, emails, phones, bank accounts and similar names across beneficiary profiles.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

<form method="GET" action="{{ route('admin.risk.identity-graph') }}" class="card mt-4 flex flex-wrap gap-2 p-4">
    <input class="input max-w-md flex-1" name="q" value="{{ $search }}" placeholder="Email, phone, device hash, IP, bank account or name">
    <button class="btn btn-primary btn-sm" type="submit">Search graph</button>
</form>

@if($results !== null)
    <div class="card mt-4 overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Search results</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Beneficiary</th><th>KYC</th><th>Status</th><th>Risk</th><th>Links</th></tr></thead>
                <tbody>
                    @forelse($results['beneficiaries'] as $beneficiary)
                        <tr>
                            <td class="font-bold">{{ $beneficiary->full_name ?: $beneficiary->account_name }}<p class="text-[0.62rem] font-normal text-slate-500">{{ $beneficiary->email() }}</p></td>
                            <td><span class="badge {{ $beneficiary->kyc_status === 'verified' ? 'badge-green' : 'badge-amber' }}">{{ $beneficiary->kyc_status }}</span></td>
                            <td><span class="badge {{ $beneficiary->status === 'active' ? 'badge-green' : 'badge-red' }}">{{ $beneficiary->status }}</span></td>
                            <td class="text-xs">{{ ucfirst($beneficiary->risk_level) }} ({{ $beneficiary->risk_score }})</td>
                            <td><a href="{{ route('admin.beneficiaries.show', $beneficiary) }}" class="btn btn-secondary btn-sm">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-xs text-slate-500">No linked beneficiaries found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    @foreach([
        ['Shared devices', $clusters['devices'], 'Device hash'],
        ['Shared IPs', $clusters['ips'], 'IP hash'],
        ['Shared bank accounts', $clusters['bank_accounts'], 'Bank hash'],
        ['Shared emails', $clusters['emails'], 'Email hash'],
        ['Shared phones', $clusters['phones'], 'Phone hash'],
        ['Similar names', $clusters['names'], 'Name hash'],
    ] as [$title, $rows, $label])
        <div class="card overflow-hidden">
            <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">{{ $title }}</h2></div>
            <div class="overflow-x-auto">
                <table class="table-nara">
                    <thead><tr><th>{{ $label }}</th><th>Accounts</th></tr></thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                <td class="max-w-[16rem] break-all font-mono text-[0.62rem]">{{ $row->link_hash }}</td>
                                <td class="font-bold">{{ $row->accounts }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="2" class="py-6 text-center text-xs text-slate-500">No shared links.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>
@endsection
