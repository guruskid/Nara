@extends('layouts.admin')

@section('title', 'API clients')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Developer API clients</h1>
        <p class="mt-1 text-xs text-slate-500">Issue and revoke API keys for the versioned developer API. Keys are stored only as hashes.</p>
    </div>
    <a href="{{ route('admin.activity.index') }}" class="btn btn-secondary btn-sm">Audit log</a>
</div>

@if(session('api_key_created'))
    <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4">
        <p class="text-sm font-extrabold text-amber-900">Copy this API key now. It will not be shown again.</p>
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
            <code class="min-w-0 flex-1 break-all rounded-lg bg-white px-3 py-2 font-mono text-xs font-bold text-brand-950 ring-1 ring-amber-200">{{ session('api_key_created') }}</code>
            <button type="button" class="btn btn-secondary btn-sm" x-data="copyButton(@js(session('api_key_created')))" @click="copy()" x-text="copied ? 'Copied' : 'Copy key'"></button>
        </div>
        <p class="mt-2 text-[0.65rem] text-amber-800">Send it as <code>X-API-Key</code> or <code>Authorization: Bearer &lt;key&gt;</code>.</p>
    </div>
@endif

<div class="mt-4 grid gap-4 xl:grid-cols-[0.8fr_1.2fr]">
    <form method="POST" action="{{ route('admin.api-clients.store') }}" class="card p-5">
        @csrf
        <h2 class="text-sm font-extrabold text-brand-950">Create API client</h2>
        <div class="mt-4 space-y-3">
            <div>
                <label class="field-label" for="name">Client name</label>
                <input class="input" id="name" name="name" value="{{ old('name') }}" required placeholder="My integration">
            </div>
            <div>
                <label class="field-label" for="user_id">Assign to developer <span class="font-normal text-slate-400">(optional)</span></label>
                <select class="input" id="user_id" name="user_id">
                    <option value="">Admin-issued (no developer owner)</option>
                    @foreach($developers as $developer)
                        <option value="{{ $developer->id }}" @selected((string) old('user_id') === (string) $developer->id)>{{ $developer->name }} · {{ $developer->email }}</option>
                    @endforeach
                </select>
                <p class="help">Assigning a live key lets the developer see the key and its orders in their dashboard. The raw key is still shown only once here.</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="environment">Environment</label>
                    <select class="input" id="environment" name="environment">
                        <option value="sandbox" @selected(old('environment', 'sandbox') === 'sandbox')>Sandbox</option>
                        <option value="live" @selected(old('environment') === 'live')>Live</option>
                    </select>
                </div>
                <div>
                    <label class="field-label" for="rate_limit_per_minute">Rate limit / minute</label>
                    <input class="input" id="rate_limit_per_minute" name="rate_limit_per_minute" type="number" min="1" max="10000" value="{{ old('rate_limit_per_minute', 60) }}" required>
                </div>
            </div>
            <button class="btn btn-primary w-full" type="submit">Generate key</button>
        </div>
        <p class="mt-3 text-[0.65rem] leading-relaxed text-slate-500">Live keys should only be created after provider production approval. Keys can query only orders created by the same client.</p>
    </form>

    <div class="card overflow-hidden">
        <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Issued clients</h2></div>
        <div class="overflow-x-auto">
            <table class="table-nara">
                <thead><tr><th>Name</th><th>Owner</th><th>Environment</th><th>Prefix</th><th>Rate</th><th>Status</th><th>Last used</th><th></th></tr></thead>
                <tbody>
                    @forelse($clients as $client)
                        <tr>
                            <td class="font-bold text-brand-950">{{ $client->name }}<p class="text-[0.62rem] font-normal text-slate-500">{{ $client->user?->email ?? 'Admin-issued' }}</p></td>
                            <td><span class="badge {{ $client->environment === 'live' ? 'badge-green' : 'badge-blue' }}">{{ $client->environment }}</span></td>
                            <td class="font-mono text-[0.65rem]">{{ $client->key_prefix }}…</td>
                            <td>{{ $client->rate_limit_per_minute }}/min</td>
                            <td><span class="badge {{ $client->active ? 'badge-green' : 'badge-red' }}">{{ $client->active ? 'Active' : 'Revoked' }}</span></td>
                            <td class="text-[0.65rem] text-slate-500">{{ $client->last_used_at?->diffForHumans() ?? 'never' }}</td>
                            <td>
                                @if($client->active)
                                    <form method="POST" action="{{ route('admin.api-clients.revoke', $client) }}" onsubmit="return confirm('Revoke this API key? Existing requests will stop working immediately.');">
                                        @csrf
                                        <button class="btn btn-danger btn-sm" type="submit">Revoke</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-8 text-center text-xs text-slate-500">No API clients yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $clients->links() }}</div>
    </div>
</div>
@endsection
