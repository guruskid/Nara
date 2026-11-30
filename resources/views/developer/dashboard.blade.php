@extends('layouts.app')

@section('title', 'Developer dashboard')
@section('description', 'Manage your NARA sandbox API keys and watch API-created orders.')

@section('content')
<div class="container-nara py-8 sm:py-12">
    @if(session('api_key_created'))
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4">
            <p class="text-sm font-extrabold text-amber-900">Copy your API key now. It will not be shown again.</p>
            <div class="mt-3 flex flex-col gap-2 sm:flex-row">
                <code class="min-w-0 flex-1 break-all rounded-lg bg-white px-3 py-2 font-mono text-xs font-bold text-brand-950 ring-1 ring-amber-200">{{ session('api_key_created') }}</code>
                <button type="button" class="btn btn-secondary btn-sm" x-data="copyButton(@js(session('api_key_created')))" @click="copy()" x-text="copied ? 'Copied' : 'Copy key'"></button>
            </div>
        </div>
    @endif

    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer portal</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-[-0.03em] text-brand-950">Welcome, {{ $user->name }}</h1>
            <p class="mt-1 text-sm text-slate-600">{{ $organisation?->name ?? ($user->company_name ?: 'Independent developer') }} · {{ $user->email }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('developer.profile') }}" class="btn btn-secondary btn-sm">Profile</a>
            <a href="{{ route('developer.security') }}" class="btn btn-secondary btn-sm">Security</a>
            <a href="{{ route('developer.webhooks.index') }}" class="btn btn-secondary btn-sm">Webhooks</a>
            <a href="{{ route('developer.organisation.show') }}" class="btn btn-secondary btn-sm">Team</a>
            <a href="{{ route('developer.statements.index') }}" class="btn btn-secondary btn-sm">Statements</a>
            <a href="{{ route('developers') }}" class="btn btn-secondary btn-sm">API guide</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-secondary btn-sm" type="submit">Sign out</button>
            </form>
        </div>
    </div>

    @if(! $user->hasVerifiedEmail())
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900">
            <p><strong>Verify your email address.</strong> Email verification is required before creating API keys or applying for live access.</p>
            <a href="{{ route('verification.notice') }}" class="btn btn-secondary btn-sm">Verify email</a>
        </div>
    @endif

    @if(! $user->hasMfa())
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900">
            <p><strong>Add multi-factor authentication.</strong> Protect your API keys with an authenticator app or email codes.</p>
            <a href="{{ route('developer.security') }}" class="btn btn-secondary btn-sm">Set up security</a>
        </div>
    @endif

    <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach([
            ['API keys', $stats['keys'], 'All keys'],
            ['Active keys', $stats['active_keys'], 'Usable now'],
            ['API orders', $stats['orders'], 'Created through your keys'],
            ['Settled orders', $stats['settled'], 'Provider-confirmed payouts'],
        ] as [$label, $value, $sub])
            <div class="stat-card">
                <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">{{ $label }}</p>
                <p class="mt-2 text-2xl font-extrabold text-brand-950">{{ number_format($value) }}</p>
                <p class="mt-1 text-[0.68rem] text-slate-500">{{ $sub }}</p>
            </div>
        @endforeach
    </div>

    @if($user->hasLiveAccess())
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-brand-200 bg-brand-50 p-4 text-xs text-brand-900">
            <p><strong>Live access approved.</strong> You can now create a live API key and use real funds. Start with a small controlled transaction.</p>
            <span class="badge badge-green">Approved</span>
        </div>
    @elseif($user->live_access_status === 'pending')
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
            <p><strong>Live access under review.</strong> NARA is reviewing your KYB/KYC submission. You can continue using sandbox keys.</p>
            <span class="badge badge-amber">Pending</span>
        </div>
    @elseif($user->live_access_status === 'rejected')
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-xs text-red-900">
            <p><strong>Live access was not approved.</strong> {{ $user->live_access_rejection_reason }}</p>
            <a href="{{ route('developer.live-access.show') }}" class="btn btn-secondary btn-sm">Update &amp; reapply</a>
        </div>
    @else
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-white p-4 text-xs text-slate-700">
            <p><strong>Ready for live payments?</strong> Submit your KYB/KYC details for approval. Sandbox keys keep working while you wait.</p>
            <a href="{{ route('developer.live-access.show') }}" class="btn btn-primary btn-sm">Request live access</a>
        </div>
    @endif

    <div class="mt-5 grid gap-4 lg:grid-cols-[1.1fr_0.9fr]">
        <div class="card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-brand-950">Your API keys</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Self-service keys are sandbox keys. Live keys require administrator approval.</p>
                </div>
                <a href="{{ route('developers') }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">Implementation guide →</a>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="table-nara">
                    <thead><tr><th>Name</th><th>Environment</th><th>Prefix</th><th>Rate</th><th>Status</th><th>Last used</th><th></th></tr></thead>
                    <tbody>
                        @forelse($clients as $client)
                            <tr>
                                <td class="font-bold text-brand-950">{{ $client->name }}</td>
                                <td><span class="badge {{ $client->environment === 'sandbox' ? 'badge-blue' : 'badge-green' }}">{{ $client->environment }}</span></td>
                                <td class="font-mono text-[0.65rem]">{{ $client->key_prefix }}…</td>
                                <td>{{ $client->rate_limit_per_minute }}/min</td>
                                <td><span class="badge {{ $client->active ? 'badge-green' : 'badge-red' }}">{{ $client->active ? 'Active' : 'Revoked' }}</span></td>
                                <td class="text-[0.65rem] text-slate-500">{{ $client->last_used_at?->diffForHumans() ?? 'never' }}</td>
                                <td>
                                    @if($client->active)
                                        <form method="POST" action="{{ route('developer.api-keys.revoke', $client) }}" onsubmit="return confirm('Revoke this key?');">
                                            @csrf
                                            <button class="btn btn-danger btn-sm" type="submit">Revoke</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-6 text-center text-xs text-slate-500">No API keys yet. Create a sandbox key below.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <form method="POST" action="{{ route('developer.api-keys.store') }}" class="mt-5 space-y-2 rounded-xl border border-line bg-canvas p-3">
                @csrf
                <div class="flex flex-col gap-2 sm:flex-row">
                    <input name="name" class="input flex-1" placeholder="Key name, e.g. production-server" required maxlength="120" value="{{ old('name') }}">
                    @if($user->hasLiveAccess())
                        <select name="environment" class="input sm:w-40">
                            <option value="sandbox" @selected(old('environment', 'sandbox') === 'sandbox')>Sandbox</option>
                            <option value="live" @selected(old('environment') === 'live')>Live</option>
                        </select>
                    @else
                        <input type="hidden" name="environment" value="sandbox">
                    @endif
                    <button class="btn btn-primary btn-sm" type="submit">Create key</button>
                </div>
                @error('name')<p class="error">{{ $message }}</p>@enderror
                @error('environment')<p class="error">{{ $message }}</p>@enderror
                @if(! $user->hasLiveAccess())
                    <p class="text-[0.65rem] text-slate-500">Self-service keys are sandbox only until live access is approved.</p>
                @endif
            </form>
        </div>

        <div class="space-y-4">
            <div class="card p-5">
                <h2 class="text-sm font-extrabold text-brand-950">Quick start</h2>
                <ol class="mt-3 space-y-2 text-xs leading-relaxed text-slate-600">
                    <li><strong class="text-brand-950">1.</strong> Create a sandbox key above.</li>
                    <li><strong class="text-brand-950">2.</strong> Call <code class="rounded bg-slate-100 px-1">GET /api/v1/currencies</code>.</li>
                    <li><strong class="text-brand-950">3.</strong> Create an order with <code class="rounded bg-slate-100 px-1">POST /api/v1/payment-orders</code>.</li>
                    <li><strong class="text-brand-950">4.</strong> Simulate payment with the sandbox endpoint.</li>
                    <li><strong class="text-brand-950">5.</strong> Poll status/tracking and run queue workers.</li>
                </ol>
                <a href="{{ route('developers') }}#create" class="btn btn-secondary btn-sm mt-4">Open code examples</a>
            </div>

            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900">
                <p class="font-extrabold">Live keys</p>
                <p class="mt-1">Contact NARA support to request a live API client after provider approval and a successful sandbox integration.</p>
                <a href="{{ route('developer.live-access.show') }}" class="mt-2 inline-flex font-extrabold underline">Request live access</a>
            </div>
        </div>
    </div>

    <div class="card mt-5 overflow-hidden">
        <div class="border-b border-line px-5 py-4">
            <h2 class="text-sm font-extrabold text-brand-950">Recent API requests</h2>
            <p class="mt-0.5 text-xs text-slate-500">Method, path, response status and latency.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Time</th><th>Method</th><th>Path</th><th>Status</th><th>Latency</th></tr></thead>
                <tbody>
                    @forelse($apiLogs as $log)
                        <tr>
                            <td class="text-[0.65rem] text-slate-500">{{ $log->created_at?->format('j M g:ia') }}</td>
                            <td class="font-mono text-[0.65rem] font-bold">{{ $log->method }}</td>
                            <td class="max-w-xs break-all font-mono text-[0.65rem] text-slate-600">{{ $log->path }}</td>
                            <td><span class="badge {{ $log->status_code < 400 ? 'badge-green' : ($log->status_code < 500 ? 'badge-amber' : 'badge-red') }}">{{ $log->status_code }}</span></td>
                            <td class="text-xs text-slate-500">{{ $log->duration_ms }} ms</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-xs text-slate-500">No API requests yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-4 overflow-hidden">
        <div class="flex items-center justify-between border-b border-line px-5 py-4">
            <div>
                <h2 class="text-sm font-extrabold text-brand-950">Recent API orders</h2>
                <p class="mt-0.5 text-xs text-slate-500">Orders created by your API keys.</p>
            </div>
            <a href="{{ route('track') }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">Track by transaction ID</a>
        </div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Reference</th><th>Transaction ID</th><th>Amount</th><th>Status</th><th>Created</th><th></th></tr></thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td class="font-mono text-[0.68rem] font-bold text-brand-950">{{ $order->public_reference }}</td>
                            <td class="max-w-[10rem] break-all font-mono text-[0.62rem] text-slate-500">{{ $order->collections->sortByDesc('id')->first()?->provider_transaction_id ?? $order->provider_reference ?? '—' }}</td>
                            <td class="font-bold">{{ $order->isOpenAmount() && ! $order->paid_at ? 'Open amount' : $order->collectionMoney()->format() }}</td>
                            <td><x-badge :tone="$order->status->badgeTone()" :label="$order->status->label()" /></td>
                            <td class="text-xs text-slate-500">{{ $order->created_at->format('j M Y, g:ia') }}</td>
                            <td><a href="{{ route('track', ['reference' => $order->public_reference]) }}" class="text-[0.68rem] font-extrabold text-brand-900 hover:underline">View status</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-xs text-slate-500">No API orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
