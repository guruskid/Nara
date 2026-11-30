@extends('layouts.admin')

@section('title', 'Confirmed-fraud watchlist')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Fraud watchlist</h1>
        <p class="mt-1 text-xs text-slate-500">Confirmed fraud propagates to linked devices, IPs, emails, phones and bank accounts.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-3 sm:grid-cols-3">
    @foreach([
        ['Active entries', $stats['active']],
        ['Propagated identities', $stats['identities']],
        ['Cleared entries', $stats['cleared']],
    ] as [$label, $value])
        <div class="card p-4">
            <p class="text-[0.65rem] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-950">{{ number_format($value) }}</p>
        </div>
    @endforeach
</div>

@if(auth('admin')->user()?->canManageRisk())
<form method="POST" action="{{ route('admin.risk.watchlist.store') }}" class="card mt-4 p-5">
    @csrf
    <h2 class="text-sm font-extrabold text-brand-950">Confirm a beneficiary as fraud</h2>
    <p class="mt-1 text-[0.68rem] text-slate-500">This suspends the beneficiary, blocks all linked identities and holds outstanding settlements.</p>
    <div class="mt-3 grid gap-3 sm:grid-cols-[10rem_1fr_auto]">
        <div>
            <label class="field-label" for="beneficiary_id">Beneficiary ID</label>
            <input class="input" id="beneficiary_id" name="beneficiary_id" type="number" min="1" required value="{{ old('beneficiary_id') }}">
        </div>
        <div>
            <label class="field-label" for="reason">Reason</label>
            <input class="input" id="reason" name="reason" required maxlength="1000" value="{{ old('reason') }}" placeholder="Confirmed scam, mule account, chargeback fraud...">
        </div>
        <div class="flex items-end">
            <button class="btn btn-primary" type="submit" onclick="return confirm('Confirm fraud and block all linked identities?');">Confirm fraud</button>
        </div>
    </div>
</form>
@endif

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Confirmed</th><th>Beneficiary</th><th>Reason</th><th>Identities</th><th>Status</th><th>Confirmed by</th><th></th></tr></thead>
            <tbody>
                @forelse($entries as $entry)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $entry->confirmed_at?->format('j M g:ia') }}</td>
                        <td class="text-xs">
                            @if($entry->beneficiary)
                                <a href="{{ route('admin.beneficiaries.show', $entry->beneficiary) }}" class="font-bold text-brand-900 underline">{{ $entry->beneficiary->full_name ?: $entry->beneficiary->account_name }}</a>
                            @else
                                {{ $entry->beneficiary_uuid ?? '—' }}
                            @endif
                        </td>
                        <td class="max-w-md text-xs text-slate-600">{{ $entry->reason }}</td>
                        <td class="font-bold">{{ $entry->identities_count }}</td>
                        <td><span class="badge {{ $entry->status === 'active' ? 'badge-red' : 'badge-slate' }}">{{ $entry->status }}</span></td>
                        <td class="text-xs text-slate-500">{{ $entry->confirmedBy?->email ?? '—' }}</td>
                        <td>
                            @if($entry->status === 'active' && auth('admin')->user()?->canManageRisk())
                                <form method="POST" action="{{ route('admin.risk.watchlist.clear', $entry) }}" class="flex gap-1.5" onsubmit="return confirm('Clear this watchlist entry? Blocklist entries will remain active.');">
                                    @csrf
                                    <input class="input h-8 w-40 text-xs" name="reason" placeholder="Clear reason" required>
                                    <button class="btn btn-secondary btn-sm" type="submit">Clear</button>
                                </form>
                            @elseif($entry->clear_reason)
                                <p class="max-w-[14rem] text-[0.65rem] text-slate-500">{{ $entry->clear_reason }}</p>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No confirmed-fraud entries.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $entries->links() }}</div>
</div>
@endsection
