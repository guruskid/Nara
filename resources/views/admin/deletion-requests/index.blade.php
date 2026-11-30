@extends('layouts.admin')

@section('title', 'Deletion requests')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Account deletion requests</h1>
        <p class="mt-1 text-xs text-slate-500">Approving deactivates the account, revokes API keys and anonymises the profile.</p>
    </div>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.deletion-requests.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <select class="input max-w-[12rem]" name="status">
            @foreach(['pending' => 'Pending', 'completed' => 'Completed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', '' => 'All'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm" type="submit">Filter</button>
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Requested</th><th>Developer</th><th>Reason</th><th>Status</th><th>Reviewed</th><th></th></tr></thead>
            <tbody>
                @forelse($requests as $item)
                    <tr>
                        <td class="whitespace-nowrap text-xs text-slate-500">{{ $item->requested_at?->format('j M Y, g:ia') ?? $item->created_at?->format('j M Y, g:ia') }}</td>
                        <td>
                            <p class="text-xs font-bold text-brand-950">{{ $item->user?->name }}</p>
                            <p class="text-[0.65rem] text-slate-500">{{ $item->user?->email }}</p>
                        </td>
                        <td class="max-w-md text-xs text-slate-600">{{ \Illuminate\Support\Str::limit($item->reason ?? '—', 200) }}</td>
                        <td><span class="badge {{ $item->status === 'completed' ? 'badge-green' : ($item->status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($item->status) }}</span></td>
                        <td class="text-xs text-slate-500">{{ $item->reviewed_at?->format('j M Y') ?? '—' }}</td>
                        <td>
                            @if($item->status === 'pending')
                                <div class="flex flex-col items-end gap-2">
                                    <form method="POST" action="{{ route('admin.deletion-requests.approve', $item) }}" onsubmit="return confirm('Approve deletion and anonymise this account? This cannot be undone.');" class="flex gap-1.5">
                                        @csrf
                                        <input class="input h-8 w-40 text-xs" name="admin_notes" placeholder="Optional note">
                                        <button class="btn btn-primary btn-sm" type="submit">Approve</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.deletion-requests.reject', $item) }}" class="flex gap-1.5">
                                        @csrf
                                        <input class="input h-8 w-40 text-xs" name="admin_notes" placeholder="Rejection reason" required>
                                        <button class="btn btn-secondary btn-sm" type="submit">Reject</button>
                                    </form>
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No deletion requests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-line p-4">{{ $requests->links() }}</div>
</div>
@endsection
