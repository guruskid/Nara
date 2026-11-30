@extends('layouts.admin')

@section('title', 'KYC review')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">KYC review</h1>
        <p class="mt-1 text-xs text-slate-500">Review submitted beneficiary identity details, document and matching before approval.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

<div class="mt-4 grid gap-3 sm:grid-cols-3">
    @foreach([
        ['Pending review', $stats['pending']],
        ['Verified today', $stats['verified_today']],
        ['Rejected today', $stats['rejected_today']],
    ] as [$label, $value])
        <div class="card p-4">
            <p class="text-[0.65rem] font-bold uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-2xl font-extrabold text-brand-950">{{ number_format($value) }}</p>
        </div>
    @endforeach
</div>

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.kyc-review.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <select class="input max-w-[14rem]" name="status">
            @foreach(['pending' => 'Pending review', 'verified' => 'Verified', 'rejected' => 'Rejected', '' => 'All submissions'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Submitted</th><th>Beneficiary</th><th>ID type</th><th>Provider</th><th>Status</th><th>Document</th><th></th></tr></thead>
            <tbody>
                @forelse($records as $record)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $record->submitted_at?->format('j M g:ia') ?? '—' }}</td>
                        <td class="text-xs">
                            @if($record->beneficiary)
                                <a href="{{ route('admin.beneficiaries.show', $record->beneficiary) }}" class="font-bold text-brand-900 underline">{{ $record->beneficiary->full_name ?: $record->beneficiary->account_name }}</a>
                                <p class="text-[0.62rem] text-slate-500">{{ $record->beneficiary->email() ?? 'No email' }}</p>
                            @else
                                —
                            @endif
                        </td>
                        <td class="text-xs">{{ strtoupper((string) $record->id_type) ?: '—' }}</td>
                        <td class="text-xs">{{ $record->provider }}</td>
                        <td><span class="badge {{ $record->verification_status === 'verified' ? 'badge-green' : ($record->verification_status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ $record->verification_status }}</span></td>
                        <td>
                            @if($record->document_path && $record->beneficiary && auth('admin')->user()?->canViewSensitiveData())
                                <a href="{{ route('admin.beneficiaries.kyc-document', [$record->beneficiary, $record]) }}" class="btn btn-secondary btn-sm">View</a>
                            @elseif($record->document_path)
                                <span class="text-[0.62rem] text-slate-500">Sensitive access required</span>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if($record->beneficiary)
                                <a href="{{ route('admin.beneficiaries.show', $record->beneficiary) }}" class="btn btn-primary btn-sm">Review</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No KYC submissions for this filter.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $records->links() }}</div>
</div>
@endsection
