@extends('layouts.admin')

@section('title', 'Beneficiaries')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Beneficiaries</h1><p class="mt-1 text-xs text-slate-500">Bank account numbers are encrypted; reveal is audited.</p></div>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-4">
        <div class="sm:col-span-2"><label class="field-label" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Account name, bank or last 4 digits"></div>
        <div><label class="field-label" for="status">Bank verification</label><select class="input" id="status" name="status"><option value="">All</option>@foreach(\App\Enums\VerificationStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
        <div><label class="field-label" for="kyc">KYC status</label><select class="input" id="kyc" name="kyc"><option value="">All</option>@foreach(['unverified','pending','verified','rejected','suspended'] as $option)<option value="{{ $option }}" @selected(request('kyc') === $option)>{{ ucfirst($option) }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.beneficiaries.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Beneficiary</th><th>Bank</th><th>Account</th><th>KYC</th><th>Risk</th><th>Status</th><th>Orders</th><th></th></tr></thead>
            <tbody>
                @forelse($beneficiaries as $beneficiary)
                    <tr x-data="revealAccount(@js(route('admin.beneficiaries.reveal', $beneficiary)))">
                        <td><p class="font-bold text-brand-950">{{ $beneficiary->full_name ?: $beneficiary->account_name }}</p><p class="text-[0.62rem] text-slate-500">{{ $beneficiary->email() ?? 'No email' }}</p></td>
                        <td class="text-xs">{{ $beneficiary->bank_name }} <span class="text-slate-400">({{ $beneficiary->bank_code }})</span></td>
                        <td class="font-mono text-xs">
                            <span x-show="!revealed">{{ $beneficiary->maskedAccountNumber() }}</span>
                            <span x-show="revealed" x-cloak x-text="account?.account_number"></span>
                            @if(auth('admin')->user()?->canViewSensitiveData())
                                <button type="button" class="ml-2 text-[0.65rem] font-extrabold text-brand-900 underline" @click="load()" x-show="!revealed" x-text="loading ? '…' : 'Reveal'"></button>
                            @endif
                        </td>
                        <td><span class="badge {{ $beneficiary->kyc_status === 'verified' ? 'badge-green' : ($beneficiary->kyc_status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($beneficiary->kyc_status) }}</span></td>
                        <td><span class="badge {{ in_array($beneficiary->risk_level, ['high','critical'], true) ? 'badge-red' : 'badge-slate' }}">{{ ucfirst($beneficiary->risk_level) }} · {{ $beneficiary->risk_score }}</span></td>
                        <td><span class="badge {{ $beneficiary->status === 'active' ? 'badge-green' : 'badge-red' }}">{{ ucfirst($beneficiary->status) }}</span></td>
                        <td class="font-bold">{{ $beneficiary->orders_count }}</td>
                        <td><a href="{{ route('admin.beneficiaries.show', $beneficiary) }}" class="btn btn-secondary btn-sm">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-xs text-slate-500">No beneficiaries found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $beneficiaries->links() }}</div>
@endsection
