@extends('layouts.admin')

@section('title', 'Payout destination intelligence')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Payout destinations</h1>
        <p class="mt-1 text-xs text-slate-500">Destination account age, shared-account, name mismatch, velocity and bank risk before payout.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.risk.payout-destinations') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <label class="field-label self-center" for="min_score">Minimum score</label>
        <input class="input max-w-[10rem]" id="min_score" name="min_score" type="number" min="0" max="100" value="{{ $minScore }}">
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Order</th><th>Beneficiary</th><th>Bank</th><th>Score</th><th>Review</th><th>Rules</th><th></th></tr></thead>
            <tbody>
                @forelse($assessments as $assessment)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $assessment->assessed_at?->format('j M g:ia') }}</td>
                        <td class="font-mono text-[0.65rem] font-bold">{{ $assessment->order?->public_reference }}</td>
                        <td class="text-xs">{{ $assessment->order?->beneficiary?->full_name ?? $assessment->order?->beneficiary?->account_name }}</td>
                        <td class="text-xs">{{ $assessment->order?->beneficiary?->bank_name }} · {{ $assessment->order?->beneficiary?->maskedAccountNumber() }}</td>
                        <td><span class="badge {{ $assessment->risk_score >= 70 ? 'badge-red' : ($assessment->risk_score >= 50 ? 'badge-amber' : 'badge-slate') }}">{{ $assessment->risk_score }} · {{ $assessment->risk_level }}</span></td>
                        <td>
                            <span class="badge {{ $assessment->review_status === 'approved' ? 'badge-green' : ($assessment->review_status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ $assessment->review_status }}</span>
                            @if($assessment->reviewer)
                                <p class="mt-1 text-[0.6rem] text-slate-500">{{ $assessment->reviewer->email }} · {{ $assessment->reviewed_at?->format('j M g:ia') }}</p>
                            @endif
                        </td>
                        <td class="max-w-md text-xs text-slate-600">{{ implode(' ', (array) $assessment->triggered_rules) }}</td>
                        <td>
                            @if($assessment->review_status === 'pending' && $assessment->order && auth('admin')->user()?->canManageMoney())
                                <form method="POST" action="{{ route('admin.risk.payout-destinations.approve', $assessment) }}" class="flex flex-col gap-1.5">
                                    @csrf
                                    <input class="input h-8 w-44 text-xs" name="note" placeholder="Review note" required>
                                    <div class="flex gap-1.5">
                                        <button class="btn btn-primary btn-sm" type="submit">Approve</button>
                                        <button class="btn btn-secondary btn-sm" type="submit" formaction="{{ route('admin.risk.payout-destinations.reject', $assessment) }}">Reject</button>
                                    </div>
                                </form>
                            @elseif($assessment->order)
                                <a href="{{ route('admin.orders.show', $assessment->order) }}" class="btn btn-secondary btn-sm">Order</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-xs text-slate-500">No destination assessments.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $assessments->links() }}</div>
</div>
@endsection
