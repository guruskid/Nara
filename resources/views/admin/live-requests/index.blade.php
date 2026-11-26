@extends('layouts.admin')

@section('title', 'Live access requests')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Live access requests</h1>
        <p class="mt-1 text-xs text-slate-500">KYB/KYC applications. Approval enables the developer to create a live API key.</p>
    </div>
    <form method="GET" class="flex items-end gap-2">
        <select name="status" class="input py-1.5 text-xs">
            <option value="">All</option>
            @foreach(['pending', 'approved', 'rejected'] as $status)
                <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        <button class="btn btn-secondary btn-sm">Filter</button>
    </form>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Developer</th><th>Business</th><th>Country</th><th>Volume</th><th>Status</th><th>Submitted</th><th></th></tr></thead>
            <tbody>
                @forelse($requests as $liveRequest)
                    <tr>
                        <td><p class="font-bold text-brand-950">{{ $liveRequest->user->name }}</p><p class="text-[0.65rem] text-slate-500">{{ $liveRequest->user->email }}</p></td>
                        <td><p class="font-bold">{{ $liveRequest->legal_name }}</p><p class="text-[0.65rem] text-slate-500">{{ $liveRequest->business_type }}</p></td>
                        <td class="text-xs">{{ $liveRequest->country }}</td>
                        <td class="text-xs font-bold">{{ $liveRequest->volumeMoney()?->format() ?? '—' }}</td>
                        <td><span class="badge {{ $liveRequest->status === 'approved' ? 'badge-green' : ($liveRequest->status === 'rejected' ? 'badge-red' : 'badge-amber') }}">{{ ucfirst($liveRequest->status) }}</span></td>
                        <td class="text-xs text-slate-500">{{ $liveRequest->created_at->format('j M Y') }}</td>
                        <td><a href="{{ route('admin.live-requests.show', $liveRequest) }}" class="btn btn-secondary btn-sm">Review</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No live access requests.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-4">{{ $requests->links() }}</div>
@endsection
