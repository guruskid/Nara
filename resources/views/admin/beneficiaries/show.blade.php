@extends('layouts.admin')

@section('title', 'Beneficiary · '.($beneficiary->full_name ?: $beneficiary->account_name))

@section('content')
@php
    $latestKyc = $beneficiary->kycRecords->first();
    $canViewSensitive = (bool) auth('admin')->user()?->canViewSensitiveData();
    $canReviewKyc = (bool) auth('admin')->user()?->canReviewKyc();
@endphp
<a href="{{ route('admin.beneficiaries.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Beneficiaries</a>
<div class="mt-1 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">{{ $beneficiary->full_name ?: $beneficiary->account_name }}</h1>
        <p class="mt-1 text-xs text-slate-500">{{ $beneficiary->email() ?? 'No email' }} · {{ $beneficiary->beneficiary_uuid }}</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <span class="badge {{ $beneficiary->kyc_status === 'verified' ? 'badge-green' : ($beneficiary->kyc_status === 'rejected' ? 'badge-red' : 'badge-amber') }}">KYC: {{ ucfirst($beneficiary->kyc_status) }}</span>
        <span class="badge {{ $beneficiary->status === 'active' ? 'badge-green' : 'badge-red' }}">{{ ucfirst($beneficiary->status) }}</span>
        <span class="badge badge-slate">Risk: {{ ucfirst($beneficiary->risk_level) }} ({{ $beneficiary->risk_score }})</span>
    </div>
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <div class="card p-5 lg:col-span-2">
        <h2 class="text-sm font-extrabold text-brand-950">Profile and controls</h2>
        <dl class="mt-3 grid gap-2 text-xs sm:grid-cols-2">
            <div><dt class="text-slate-500">Full name</dt><dd class="font-bold">{{ $beneficiary->full_name ?: $beneficiary->account_name }}</dd></div>
            <div><dt class="text-slate-500">Phone</dt><dd class="font-bold">{{ $beneficiary->phone() ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Sanctions screening</dt><dd class="font-bold">{{ ucfirst($beneficiary->sanctions_status) }}</dd></div>
            <div><dt class="text-slate-500">Last screened</dt><dd class="font-bold">{{ $beneficiary->last_screened_at?->format('j M Y') ?? 'Never' }}</dd></div>
            <div><dt class="text-slate-500">Verified</dt><dd class="font-bold">{{ $beneficiary->verified_at?->format('j M Y, g:ia') ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Last reviewed</dt><dd class="font-bold">{{ $beneficiary->last_reviewed_at?->format('j M Y') ?? '—' }}</dd></div>
        </dl>

        <div class="mt-5 flex flex-wrap gap-2">
            @if(in_array(auth('admin')->user()?->role->value, ['super_admin', 'finance', 'compliance', 'support'], true))
                <form method="POST" action="{{ route('admin.beneficiaries.request-verification', $beneficiary) }}">
                    @csrf
                    <button class="btn btn-secondary btn-sm" type="submit">Send verification link</button>
                </form>
            @endif
            @if(auth('admin')->user()?->role->value === 'super_admin')
                @if($beneficiary->status === 'active')
                    <form method="POST" action="{{ route('admin.beneficiaries.suspend', $beneficiary) }}" class="flex gap-1.5">
                        @csrf
                        <input class="input h-8 w-48 text-xs" name="reason" placeholder="Suspension reason" required>
                        <button class="btn btn-secondary btn-sm text-red-700" type="submit">Suspend</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.beneficiaries.reactivate', $beneficiary) }}" class="flex gap-1.5">
                        @csrf
                        <input class="input h-8 w-48 text-xs" name="reason" placeholder="Reactivation reason" required>
                        <button class="btn btn-secondary btn-sm" type="submit">Reactivate</button>
                    </form>
                @endif
            @endif
        </div>

        @if($canReviewKyc)
            <div class="mt-5 rounded-xl border border-red-200 bg-red-50/60 p-4">
                <p class="text-xs font-extrabold text-red-800">Confirmed-fraud watchlist</p>
                @if($watchlistEntry)
                    <p class="mt-1 text-[0.68rem] text-red-700">Active since {{ $watchlistEntry->confirmed_at?->format('j M Y, g:ia') }}. Linked identities are blocked and outstanding settlements are held.</p>
                    <a href="{{ route('admin.risk.watchlist') }}" class="mt-2 inline-block text-[0.68rem] font-bold text-red-800 underline">Manage watchlist</a>
                @else
                    <form method="POST" action="{{ route('admin.risk.watchlist.store') }}" class="mt-2 flex flex-wrap gap-1.5" onsubmit="return confirm('Confirm fraud, suspend this beneficiary and block all linked identities?');">
                        @csrf
                        <input type="hidden" name="beneficiary_id" value="{{ $beneficiary->id }}">
                        <input class="input h-8 flex-1 text-xs" name="reason" placeholder="Reason for confirmed fraud" required maxlength="1000">
                        <button class="btn btn-secondary btn-sm text-red-700" type="submit">Confirm fraud</button>
                    </form>
                @endif
            </div>
        @endif

        @if($canReviewKyc)
            <div class="mt-5 border-t border-line pt-4">
                <p class="text-xs font-extrabold text-brand-950">Identity checks</p>
            <form method="POST" action="{{ route('admin.beneficiaries.identity-checks', $beneficiary) }}" class="mt-2 flex flex-wrap gap-2">
                @csrf
                @foreach(['nin' => 'NIN', 'bvn' => 'BVN', 'liveness' => 'Liveness', 'document' => 'Document', 'business' => 'Business'] as $value => $label)
                    <label class="flex items-center gap-1.5 rounded-lg border border-line bg-canvas px-2.5 py-1.5 text-[0.65rem] font-bold text-slate-700">
                        <input type="checkbox" name="types[]" value="{{ $value }}" class="h-3.5 w-3.5 rounded border-line">
                        {{ $label }}
                    </label>
                @endforeach
                <button class="btn btn-secondary btn-sm" type="submit">Run checks</button>
            </form>
            <div class="mt-3 space-y-1">
                @forelse($beneficiary->identityVerifications as $check)
                    <p class="text-[0.65rem] text-slate-500">{{ $check->verification_type }} · {{ $check->provider }} · <span class="font-bold">{{ $check->status }}</span></p>
                @empty
                    <p class="text-[0.65rem] text-slate-500">No identity checks recorded.</p>
                @endforelse
            </div>
        </div>
        @endif
    </div>

    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Bank accounts</h2>
        <div class="mt-3 space-y-3">
            @foreach($beneficiary->allBankAccounts() as $account)
                <div class="rounded-lg border border-line p-3 text-xs">
                    <p class="font-bold text-brand-950">{{ $account->bank_name }}</p>
                    <p class="mt-0.5 font-mono text-slate-600">{{ $account->maskedAccountNumber() }} · {{ $account->account_name }}</p>
                    <div class="mt-1 flex flex-wrap gap-1">
                        <span class="badge {{ $account->verification_status === 'verified' ? 'badge-green' : 'badge-amber' }}">{{ $account->verification_status }}</span>
                        @if($account->is_primary)<span class="badge badge-slate">Primary</span>@endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>

@if($latestKyc)
    <div class="card mt-4 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <div>
                <h2 class="text-sm font-extrabold text-brand-950">Latest KYC submission</h2>
                <p class="mt-0.5 text-[0.68rem] text-slate-500">Submitted {{ $latestKyc->submitted_at?->format('j M Y, g:ia') ?? '—' }} · {{ $latestKyc->provider }}</p>
            </div>
            <span class="badge {{ $latestKyc->verification_status === 'verified' ? 'badge-green' : ($latestKyc->verification_status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ $latestKyc->verification_status }}</span>
        </div>

        @if(! $canReviewKyc)
            <p class="p-5 text-xs leading-relaxed text-slate-500">Detailed KYC review is restricted to compliance and finance. Contact them to review this submission.</p>
        @else
            <dl class="grid gap-3 p-5 text-xs sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-slate-500">Full legal name</dt><dd class="font-bold">{{ $latestKyc->full_name ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Date of birth</dt><dd class="font-bold">{{ $latestKyc->dateOfBirth() ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Phone</dt><dd class="font-bold">{{ $latestKyc->phone() ?? '—' }}</dd></div>
            <div class="sm:col-span-2"><dt class="text-slate-500">Address</dt><dd class="font-bold">{{ $latestKyc->address() ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">ID type</dt><dd class="font-bold">{{ strtoupper((string) $latestKyc->id_type) ?: '—' }}</dd></div>
            <div><dt class="text-slate-500">ID number</dt><dd class="font-bold">{{ $canViewSensitive ? ($latestKyc->idNumber() ?? '—') : ($latestKyc->idNumber() ? '••••'.substr($latestKyc->idNumber(), -4) : '—') }}</dd></div>
            <div><dt class="text-slate-500">Provider reference</dt><dd class="font-mono text-[0.65rem] font-bold">{{ $latestKyc->provider_reference ?? '—' }}</dd></div>
        </dl>

        <div class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4">
            @if($latestKyc->document_path && $canViewSensitive)
                <a href="{{ route('admin.beneficiaries.kyc-document', [$beneficiary, $latestKyc]) }}" class="btn btn-secondary btn-sm">View ID document</a>
            @elseif($latestKyc->document_path)
                <span class="text-[0.65rem] text-slate-500">ID document requires sensitive-data permission.</span>
            @endif
            @if($latestKyc->metadata['message'] ?? null)
                <span class="text-[0.65rem] text-slate-500">Provider: {{ $latestKyc->metadata['message'] }}</span>
            @endif
        </div>

        @if($latestKyc->verification_status === 'pending')
            <div class="grid gap-4 border-t border-line bg-canvas/60 p-5 lg:grid-cols-3">
                <form method="POST" action="{{ route('admin.beneficiaries.approve', $beneficiary) }}" class="rounded-xl border border-brand-200 bg-white p-4">
                    @csrf
                    <p class="text-xs font-extrabold text-brand-950">Approve KYC</p>
                    <p class="mt-0.5 text-[0.65rem] text-slate-500">Confirm the details match the document and the bank account owner.</p>
                    <textarea class="input mt-2 min-h-20 text-xs" name="note" placeholder="Review note" required maxlength="1000"></textarea>
                    <button class="btn btn-primary btn-sm mt-2 w-full" type="submit">Approve and release settlement</button>
                </form>

                <form method="POST" action="{{ route('admin.beneficiaries.reject', $beneficiary) }}" class="rounded-xl border border-red-200 bg-white p-4">
                    @csrf
                    <p class="text-xs font-extrabold text-red-800">Reject KYC</p>
                    <p class="mt-0.5 text-[0.65rem] text-slate-500">Reject the identity. The beneficiary can be asked to resubmit separately.</p>
                    <textarea class="input mt-2 min-h-20 text-xs" name="reason" placeholder="Rejection reason" required maxlength="1000"></textarea>
                    <button class="btn btn-secondary btn-sm mt-2 w-full text-red-700" type="submit">Reject KYC</button>
                </form>

                <form method="POST" action="{{ route('admin.beneficiaries.request-resubmission', $beneficiary) }}" class="rounded-xl border border-amber-200 bg-white p-4">
                    @csrf
                    <p class="text-xs font-extrabold text-amber-800">Request resubmission</p>
                    <p class="mt-0.5 text-[0.65rem] text-slate-500">Reject this submission and send a new KYC link with your note.</p>
                    <textarea class="input mt-2 min-h-20 text-xs" name="reason" placeholder="What should they correct or resubmit?" required maxlength="1000"></textarea>
                    <button class="btn btn-secondary btn-sm mt-2 w-full text-amber-800" type="submit">Request resubmission</button>
                </form>
            </div>
        @elseif($latestKyc->verification_status === 'rejected')
            <form method="POST" action="{{ route('admin.beneficiaries.request-resubmission', $beneficiary) }}" class="border-t border-line p-5">
                @csrf
                <p class="text-xs font-extrabold text-brand-950">Request a new submission</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <input class="input h-9 flex-1 text-xs" name="reason" placeholder="What should they correct or resubmit?" required maxlength="1000">
                    <button class="btn btn-secondary btn-sm" type="submit">Send new KYC link</button>
                </div>
            </form>
        @endif
        @endif
    </div>
@endif

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">KYC records</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Submitted</th><th>Provider</th><th>Status</th><th>Reference</th><th></th></tr></thead>
                <tbody>
                    @forelse($beneficiary->kycRecords as $record)
                        <tr>
                            <td class="text-xs text-slate-500">{{ $record->submitted_at?->format('j M Y') ?? '—' }}</td>
                            <td class="text-xs">{{ $record->provider }}</td>
                            <td><span class="badge {{ $record->verification_status === 'verified' ? 'badge-green' : ($record->verification_status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ $record->verification_status }}</span></td>
                            <td class="max-w-[10rem] break-all font-mono text-[0.6rem]">{{ $record->provider_reference ?? '—' }}</td>
                            <td>@if($record->document_path && $canReviewKyc)<a href="{{ route('admin.beneficiaries.kyc-document', [$beneficiary, $record]) }}" class="btn btn-secondary btn-sm">Document</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-xs text-slate-500">No KYC submissions.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Settlement holds</h2></div>
        <div class="divide-y divide-line">
            @forelse($beneficiary->settlementHolds as $hold)
                <div class="p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="font-mono text-[0.65rem] font-bold">{{ $hold->order?->public_reference }}</p>
                        <span class="badge {{ $hold->hold_status === 'active' ? 'badge-amber' : 'badge-green' }}">{{ $hold->hold_status }}</span>
                    </div>
                    <p class="mt-1 text-xs text-slate-600">{{ $hold->hold_reason }}</p>
                    <p class="mt-1 text-xs font-bold">{{ \App\Support\Money::fromMinor($hold->amount_minor, $hold->currency)->format() }}</p>
                    @if($hold->hold_status === 'active' && auth('admin')->user()?->canManageMoney())
                        <form method="POST" action="{{ route('admin.settlement-holds.release', $hold) }}" class="mt-2 flex gap-1.5">
                            @csrf
                            <input class="input h-8 flex-1 text-xs" name="reason" placeholder="Release reason" required>
                            <button class="btn btn-primary btn-sm" type="submit">Release</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="p-6 text-center text-xs text-slate-500">No holds.</p>
            @endforelse
        </div>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Recent orders</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Reference</th><th>Status</th><th>Amount</th><th>Risk</th><th>Created</th><th></th></tr></thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td class="font-mono text-[0.65rem] font-bold">{{ $order->public_reference }}</td>
                        <td><span class="badge {{ $order->status->badgeTone() }}">{{ $order->status->label() }}</span></td>
                        <td class="text-xs">{{ $order->collectionMoney()->format() }}</td>
                        <td class="text-xs">{{ $order->risk_status }} / {{ $order->risk_score }}</td>
                        <td class="text-xs text-slate-500">{{ $order->created_at?->format('j M Y') }}</td>
                        <td><a href="{{ route('admin.orders.show', $order) }}" class="btn btn-secondary btn-sm">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-6 text-center text-xs text-slate-500">No orders.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
