@extends('layouts.admin')

@section('title', 'Dual approvals')

@section('content')
@php($currentAdminId = (int) auth('admin')->id())
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Dual approvals</h1>
        <p class="mt-1 text-xs text-slate-500">High-value refunds, payout retries, hold releases and payout destination approvals require a different administrator.</p>
    </div>
    <a href="{{ route('admin.risk.index') }}" class="btn btn-secondary btn-sm">Risk overview</a>
</div>

@include('partials.flashes')

<div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900">
    You cannot approve your own request. If you created the request, sign out and sign in as a different super admin or finance user, then return to this page.
</div>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Requested</th><th>Action</th><th>Subject</th><th>Requested by</th><th>Status</th><th>Expires</th><th></th></tr></thead>
            <tbody>
                @forelse($approvals as $approval)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $approval->created_at?->format('j M g:ia') }}</td>
                        <td><span class="badge badge-slate">{{ $approval->action }}</span></td>
                        <td class="max-w-xs break-all text-[0.65rem] text-slate-600">{{ class_basename($approval->subject_type) }} #{{ $approval->subject_id }}<br>{{ json_encode($approval->payload) }}</td>
                        <td class="text-xs">{{ $approval->requester?->email }}</td>
                        <td><span class="badge {{ $approval->status === 'approved' ? 'badge-green' : ($approval->status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ $approval->status }}</span></td>
                        <td class="text-xs text-slate-500">{{ $approval->expires_at?->diffForHumans() ?? '—' }}</td>
                        <td>
                            @if($approval->status === 'pending')
                                @if((int) $approval->requested_by_admin_id === $currentAdminId)
                                    <div class="max-w-[16rem] rounded-lg border border-amber-200 bg-amber-50 p-2 text-[0.65rem] leading-relaxed text-amber-900">
                                        You requested this. Sign in as a different super admin or finance user to approve or reject it.
                                    </div>
                                @elseif(auth('admin')->user()?->canManageMoney())
                                    <div class="flex flex-col gap-1.5">
                                        <form method="POST" action="{{ route('admin.risk.approvals.approve', $approval) }}" onsubmit="return confirm('Approve and execute this action?');">
                                            @csrf
                                            <button class="btn btn-primary btn-sm" type="submit">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.risk.approvals.reject', $approval) }}" class="flex gap-1.5">
                                            @csrf
                                            <input class="input h-8 w-32 text-xs" name="notes" placeholder="Reason" required>
                                            <button class="btn btn-secondary btn-sm" type="submit">Reject</button>
                                        </form>
                                    </div>
                                @else
                                    <p class="max-w-[14rem] text-[0.65rem] text-slate-500">Read-only: auditors can view but not approve financial actions.</p>
                                @endif
                            @elseif($approval->notes)
                                <p class="max-w-[12rem] text-[0.65rem] text-slate-500">{{ $approval->notes }}</p>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No approvals.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="border-t border-line p-4">{{ $approvals->links() }}</div>
</div>
@endsection
