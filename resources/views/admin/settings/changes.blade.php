@extends('layouts.admin')

@section('title', 'Settings approvals')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Sensitive settings approvals</h1>
        <p class="mt-1 text-xs text-slate-500">KYC and risk policy changes require a different administrator. Approved changes are applied and recorded.</p>
    </div>
    <a href="{{ route('admin.settings.index') }}" class="btn btn-secondary btn-sm">System settings</a>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Pending and recent requests</h2></div>
    <div class="divide-y divide-line">
        @forelse($requests as $changeRequest)
            <div class="p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge {{ $changeRequest->status === 'pending' ? 'badge-amber' : ($changeRequest->status === 'approved' ? 'badge-green' : 'badge-red') }}">{{ ucfirst($changeRequest->status) }}</span>
                            <span class="text-[0.65rem] text-slate-500">{{ $changeRequest->created_at?->format('j M Y, g:ia') }}</span>
                            <span class="text-[0.65rem] text-slate-500">by {{ $changeRequest->requester?->email }}</span>
                        </div>
                        <div class="mt-2 grid gap-1 text-xs">
                            @foreach((array) $changeRequest->changes as $key => $change)
                                <p><span class="font-mono font-bold text-brand-950">{{ $key }}</span>: <span class="text-slate-500">{{ is_scalar($change['old'] ?? null) ? $change['old'] : json_encode($change['old'] ?? null) }}</span> → <span class="font-bold text-brand-950">{{ is_scalar($change['new'] ?? null) ? $change['new'] : json_encode($change['new'] ?? null) }}</span></p>
                            @endforeach
                        </div>
                    </div>
                    @if($changeRequest->status === 'pending')
                        <div class="flex flex-col gap-2">
                            <form method="POST" action="{{ route('admin.settings.changes.approve', $changeRequest) }}" onsubmit="return confirm('Approve and apply this sensitive settings change?');">
                                @csrf
                                <button class="btn btn-primary btn-sm" type="submit">Approve &amp; apply</button>
                            </form>
                            <form method="POST" action="{{ route('admin.settings.changes.reject', $changeRequest) }}" class="flex gap-1.5">
                                @csrf
                                <input class="input h-8 w-40 text-xs" name="notes" placeholder="Rejection reason" required>
                                <button class="btn btn-secondary btn-sm" type="submit">Reject</button>
                            </form>
                        </div>
                    @elseif($changeRequest->notes)
                        <p class="max-w-xs text-[0.65rem] text-slate-500">{{ $changeRequest->notes }}</p>
                    @endif
                </div>
            </div>
        @empty
            <p class="p-8 text-center text-xs text-slate-500">No settings change requests.</p>
        @endforelse
    </div>
    <div class="border-t border-line p-4">{{ $requests->links() }}</div>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Immutable change history</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Time</th><th>Key</th><th>Old</th><th>New</th><th>Source</th></tr></thead>
            <tbody>
                @forelse($history as $log)
                    <tr>
                        <td class="whitespace-nowrap text-[0.65rem] text-slate-500">{{ $log->created_at?->format('j M Y, g:ia') }}</td>
                        <td class="font-mono text-[0.65rem] font-bold">{{ $log->key }}</td>
                        <td class="text-[0.65rem] text-slate-500">{{ is_scalar($log->old_value) ? $log->old_value : json_encode($log->old_value) }}</td>
                        <td class="text-[0.65rem] font-bold">{{ is_scalar($log->new_value) ? $log->new_value : json_encode($log->new_value) }}</td>
                        <td><span class="badge badge-slate">{{ $log->source }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-xs text-slate-500">No settings history.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
