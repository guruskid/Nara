@extends('layouts.admin')

@section('title', 'Beneficiaries')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div><h1 class="text-xl font-extrabold tracking-tight text-brand-950">Beneficiaries</h1><p class="mt-1 text-xs text-slate-500">Bank account numbers are encrypted; reveal is audited.</p></div>
</div>

<form method="GET" class="card mt-4 p-4">
    <div class="grid gap-3 sm:grid-cols-4">
        <div class="sm:col-span-2"><label class="field-label" for="q">Search</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="Account name, bank or last 4 digits"></div>
        <div><label class="field-label" for="status">Verification</label><select class="input" id="status" name="status"><option value="">All</option>@foreach(\App\Enums\VerificationStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="btn btn-primary btn-sm">Apply</button><a href="{{ route('admin.beneficiaries.index') }}" class="btn btn-secondary btn-sm">Reset</a></div>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Account name</th><th>Bank</th><th>Account</th><th>Status</th><th>Orders</th><th>Verified</th></tr></thead>
            <tbody>
                @forelse($beneficiaries as $beneficiary)
                    <tr x-data="revealAccount(@js(route('admin.beneficiaries.reveal', $beneficiary)))">
                        <td class="font-bold text-brand-950">{{ $beneficiary->account_name }}</td>
                        <td class="text-xs">{{ $beneficiary->bank_name }} <span class="text-slate-400">({{ $beneficiary->bank_code }})</span></td>
                        <td class="font-mono text-xs">
                            <span x-show="!revealed">{{ $beneficiary->maskedAccountNumber() }}</span>
                            <span x-show="revealed" x-cloak x-text="account?.account_number"></span>
                            @if(auth('admin')->user()?->canViewSensitiveData())
                                <button type="button" class="ml-2 text-[0.65rem] font-extrabold text-brand-900 underline" @click="load()" x-show="!revealed" x-text="loading ? '…' : 'Reveal'"></button>
                            @endif
                        </td>
                        <td><x-badge :tone="$beneficiary->isVerified() ? 'green' : 'red'" :label="$beneficiary->verification_status->label()" /></td>
                        <td class="font-bold">{{ $beneficiary->orders_count }}</td>
                        <td class="text-xs text-slate-500">{{ $beneficiary->verified_at?->format('j M Y') ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No beneficiaries found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $beneficiaries->links() }}</div>
@endsection
