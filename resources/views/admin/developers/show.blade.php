@extends('layouts.admin')

@section('title', 'Developer · '.$developer->name)

@section('content')
<a href="{{ route('admin.developers.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← Developers</a>
<div class="mt-1 flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">{{ $developer->name }}</h1>
        <p class="mt-1 text-xs text-slate-500">{{ $developer->email }} · {{ $developer->company_name ?: 'Independent developer' }}</p>
    </div>
    <span class="badge {{ $developer->is_active ? 'badge-green' : 'badge-red' }}">{{ $developer->is_active ? 'Active' : 'Disabled' }}</span>
</div>

@include('partials.flashes')

<div class="mt-4 grid gap-4 lg:grid-cols-3">
    <div class="card p-5">
        <h2 class="text-sm font-extrabold text-brand-950">Account</h2>
        <dl class="mt-3 space-y-2 text-xs">
            <div class="flex justify-between gap-3"><dt class="text-slate-500">Role</dt><dd class="font-bold">{{ $developer->role->label() }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-500">Live access</dt><dd class="font-bold">{{ $developer->live_access_status }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-500">Verified</dt><dd class="font-bold">{{ $developer->hasVerifiedEmail() ? 'Yes' : 'No' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-500">MFA</dt><dd class="font-bold">{{ $developer->hasMfa() ? 'Enabled' : 'Not set' }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-500">Joined</dt><dd class="font-bold">{{ $developer->created_at?->format('j M Y') }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-500">Last login</dt><dd class="font-bold">{{ $developer->last_login_at?->diffForHumans() ?? 'Never' }}</dd></div>
        </dl>

        <div class="mt-5 grid gap-2">
            <form method="POST" action="{{ route('admin.developers.toggle', $developer) }}">
                @csrf
                <button class="btn btn-secondary btn-sm w-full" type="submit">{{ $developer->is_active ? 'Disable account' : 'Enable account' }}</button>
            </form>
            @unless($developer->hasVerifiedEmail())
                <form method="POST" action="{{ route('admin.developers.resend-verification', $developer) }}">
                    @csrf
                    <button class="btn btn-secondary btn-sm w-full" type="submit">Resend verification</button>
                </form>
            @endunless
            <form method="POST" action="{{ route('admin.developers.password-reset', $developer) }}">
                @csrf
                <button class="btn btn-secondary btn-sm w-full" type="submit">Send password reset</button>
            </form>
            @if($developer->hasMfa())
                <form method="POST" action="{{ route('admin.developers.reset-mfa', $developer) }}" onsubmit="return confirm('Reset developer MFA?');">
                    @csrf
                    <button class="btn btn-secondary btn-sm w-full" type="submit">Reset MFA</button>
                </form>
            @endif
            <form method="POST" action="{{ route('admin.developers.revoke-keys', $developer) }}" onsubmit="return confirm('Revoke every active API key for this developer?');">
                @csrf
                <button class="btn btn-secondary btn-sm w-full text-red-700" type="submit">Revoke all API keys</button>
            </form>
        </div>
    </div>

    <div class="card overflow-hidden lg:col-span-2">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">API clients</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Name</th><th>Environment</th><th>Rate</th><th>Scopes</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($clients as $client)
                        <tr>
                            <td class="font-bold">{{ $client->name }}</td>
                            <td><span class="badge badge-slate">{{ $client->environment }}</span></td>
                            <td>{{ $client->rate_limit_per_minute }}/min</td>
                            <td class="text-[0.65rem] text-slate-500">{{ $client->scopes === null ? 'All' : (count($client->scopes) ? implode(', ', $client->scopes) : 'None') }}</td>
                            <td><span class="badge {{ $client->active ? 'badge-green' : 'badge-red' }}">{{ $client->active ? 'Active' : 'Revoked' }}</span></td>
                            <td><a href="{{ route('admin.api-clients.edit', $client) }}" class="btn btn-secondary btn-sm">Edit</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-xs text-slate-500">No API clients.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Recent API orders</h2></div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <thead><tr><th>Reference</th><th>Status</th><th>Amount</th><th>Created</th><th></th></tr></thead>
            <tbody>
                @forelse($orders as $order)
                    <tr>
                        <td class="font-mono text-[0.65rem] font-bold">{{ $order->public_reference }}</td>
                        <td><span class="badge {{ $order->status->badgeTone() }}">{{ $order->status->label() }}</span></td>
                        <td class="text-xs">{{ $order->collectionMoney()->format() }}</td>
                        <td class="text-xs text-slate-500">{{ $order->created_at?->format('j M Y') }}</td>
                        <td><a href="{{ route('admin.orders.show', $order) }}" class="btn btn-secondary btn-sm">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-xs text-slate-500">No orders.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
