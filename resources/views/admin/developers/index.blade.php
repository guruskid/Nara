@extends('layouts.admin')

@section('title', 'Developers')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Developer accounts</h1>
        <p class="mt-1 text-xs text-slate-500">Manage developer access, API keys and verification.</p>
    </div>
</div>

@include('partials.flashes')

<div class="card mt-4 overflow-hidden">
    <form method="GET" action="{{ route('admin.developers.index') }}" class="flex flex-wrap gap-2 border-b border-line p-4">
        <input class="input max-w-xs" name="q" value="{{ $search }}" placeholder="Search name, email or company">
        <button class="btn btn-secondary btn-sm" type="submit">Search</button>
        @if($search !== '')
            <a href="{{ route('admin.developers.index') }}" class="btn btn-secondary btn-sm">Clear</a>
        @endif
    </form>

    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Developer</th><th>Live access</th><th>Keys</th><th>Orders</th><th>MFA</th><th>Verified</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($developers as $developer)
                    <tr>
                        <td>
                            <p class="text-xs font-bold text-brand-950">{{ $developer->name }}</p>
                            <p class="text-[0.65rem] text-slate-500">{{ $developer->email }}</p>
                            @if($developer->company_name)<p class="text-[0.62rem] text-slate-400">{{ $developer->company_name }}</p>@endif
                        </td>
                        <td><span class="badge {{ $developer->live_access_status === 'approved' ? 'badge-green' : 'badge-slate' }}">{{ $developer->live_access_status }}</span></td>
                        <td>{{ $developer->api_clients_count }}</td>
                        <td>{{ $developer->orders_count }}</td>
                        <td><span class="badge {{ $developer->hasMfa() ? 'badge-green' : 'badge-amber' }}">{{ $developer->hasMfa() ? 'On' : 'Off' }}</span></td>
                        <td><span class="badge {{ $developer->hasVerifiedEmail() ? 'badge-green' : 'badge-amber' }}">{{ $developer->hasVerifiedEmail() ? 'Yes' : 'No' }}</span></td>
                        <td><span class="badge {{ $developer->is_active ? 'badge-green' : 'badge-red' }}">{{ $developer->is_active ? 'Active' : 'Disabled' }}</span></td>
                        <td><a href="{{ route('admin.developers.show', $developer) }}" class="btn btn-secondary btn-sm">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-8 text-center text-xs text-slate-500">No developer accounts found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="border-t border-line p-4">{{ $developers->links() }}</div>
</div>
@endsection
