@extends('layouts.admin')

@section('title', 'API clients')

@php
    // Keep the form open after a failed submit so the person sees their input and the errors.
    $formOpen = $errors->any() || filled(old('name'));
@endphp

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div class="max-w-2xl">
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Developer API clients</h1>
        <p class="mt-1 text-sm text-slate-500">Issue and revoke API keys for the versioned developer API. Keys are stored only as hashes.</p>
    </div>
    <div class="flex items-center gap-2">
        <button type="button" id="open-client-btn" class="btn btn-primary btn-sm"
                aria-expanded="{{ $formOpen ? 'true' : 'false' }}" aria-controls="client-form-panel">
            Create API client
        </button>
        <a href="{{ route('admin.activity.index') }}" class="btn btn-secondary btn-sm">Audit log</a>
    </div>
</div>

@if(session('api_key_created'))
    <div class="mt-4 rounded-xl border border-amber-300 bg-amber-50 p-4" role="status">
        <p class="text-sm font-extrabold text-amber-900">Copy this API key now. It will not be shown again.</p>
        <div class="mt-3 flex flex-col gap-2 sm:flex-row">
            <code class="min-w-0 flex-1 break-all rounded-lg bg-white px-3 py-2 font-mono text-xs font-bold text-brand-950 ring-1 ring-amber-200">{{ session('api_key_created') }}</code>
            <button type="button" class="btn btn-secondary btn-sm" x-data="copyButton(@js(session('api_key_created')))" @click="copy()" x-text="copied ? 'Copied' : 'Copy key'"></button>
        </div>
        <p class="mt-2 text-xs text-amber-800">Send it as <code>X-API-Key</code> or <code>Authorization: Bearer &lt;key&gt;</code>.</p>
    </div>
@endif

@if($errors->any())
    <div class="mt-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800" role="alert">
        <p class="font-bold">The API client was not created. Fix the following and try again:</p>
        <ul class="mt-1 list-inside list-disc">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Create form: hidden until "Create API client" is clicked --}}
<form id="client-form-panel" method="POST" action="{{ route('admin.api-clients.store') }}"
      class="card mt-4 p-5 {{ $formOpen ? '' : 'hidden' }}">
    @csrf
    <h2 class="text-sm font-extrabold text-brand-950">New API client</h2>

    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div>
            <label class="field-label" for="name">Client name</label>
            <input class="input" id="name" name="name" value="{{ old('name') }}" required placeholder="My integration">
        </div>
        <div>
            <label class="field-label" for="environment">Environment</label>
            <select class="input" id="environment" name="environment">
                <option value="sandbox" @selected(old('environment', 'sandbox') === 'sandbox')>Sandbox</option>
                <option value="live" @selected(old('environment') === 'live')>Live</option>
            </select>
        </div>
        <div>
            <label class="field-label" for="rate_limit_per_minute">Rate limit per minute</label>
            <input class="input" id="rate_limit_per_minute" name="rate_limit_per_minute" type="number" min="1" max="10000" value="{{ old('rate_limit_per_minute', 60) }}" required>
        </div>
        <div>
            <label class="field-label" for="user_id">Developer <span class="font-normal text-slate-500">(optional)</span></label>
            <select class="input" id="user_id" name="user_id">
                <option value="">Admin-issued (no owner)</option>
                @foreach($developers as $developer)
                    <option value="{{ $developer->id }}" @selected((string) old('user_id') === (string) $developer->id)>{{ $developer->name }} · {{ $developer->email }}</option>
                @endforeach
            </select>
        </div>
        <p class="help sm:col-span-2 lg:col-span-4">
            Assigning a live key lets the developer see the key and its orders in their dashboard. The raw key is still shown only once here.
            Live keys should only be created after provider production approval. Keys can query only orders created by the same client.
        </p>
    </div>

    <div class="mt-4 flex items-center gap-2">
        <button class="btn btn-primary" type="submit">Generate key</button>
        <button class="btn btn-secondary" type="button" id="cancel-client-btn">Cancel</button>
    </div>
</form>

<div class="card mt-4 overflow-hidden">
    <div class="border-b border-line px-5 py-4">
        <h2 class="text-sm font-extrabold text-brand-950">Issued clients</h2>
    </div>
    <div class="overflow-x-auto">
        <table class="table-nara">
            <caption class="sr-only">Issued API clients</caption>
            <thead>
                <tr>
                    <th scope="col">Client</th>
                    <th scope="col">Environment</th>
                    <th scope="col">Prefix</th>
                    <th scope="col" class="whitespace-nowrap">Rate</th>
                    <th scope="col">Scopes</th>
                    <th scope="col">Expires</th>
                    <th scope="col">Status</th>
                    <th scope="col">Last used</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse($clients as $client)
                    <tr>
                        <td class="align-top">
                            <p class="text-sm font-bold text-brand-950">{{ $client->name }}</p>
                            <p class="text-xs font-normal text-slate-500">{{ $client->user?->email ?? 'Admin-issued' }}</p>
                        </td>
                        <td class="align-top"><span class="badge {{ $client->environment === 'live' ? 'badge-green' : 'badge-blue' }}">{{ ucfirst($client->environment) }}</span></td>
                        <td class="align-top font-mono text-xs">{{ $client->key_prefix }}…</td>
                        <td class="whitespace-nowrap align-top text-xs tabular-nums">{{ $client->rate_limit_per_minute }}/min</td>
                        <td class="align-top">
                            <div class="flex max-w-[14rem] flex-wrap gap-1">
                                @if($client->scopes === null)
                                    <span class="badge badge-green">All</span>
                                @elseif($client->scopes === [])
                                    <span class="badge badge-red">None</span>
                                @else
                                    @foreach($client->scopes as $scope)
                                        <span class="badge badge-slate">{{ $scope }}</span>
                                    @endforeach
                                @endif
                            </div>
                        </td>
                        <td class="whitespace-nowrap align-top text-xs {{ $client->isExpired() ? 'font-bold text-red-700' : 'text-slate-500' }}">
                            {{ $client->expires_at?->format('j M Y') ?? 'Never' }}@if($client->isExpired()) (expired)@endif
                        </td>
                        <td class="align-top"><span class="badge {{ $client->active ? 'badge-green' : 'badge-red' }}">{{ $client->active ? 'Active' : 'Revoked' }}</span></td>
                        <td class="whitespace-nowrap align-top text-xs text-slate-500">{{ $client->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                        <td class="align-top">
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('admin.api-clients.edit', $client) }}" class="btn btn-secondary btn-sm">Edit</a>
                                @if($client->active)
                                    <form method="POST" action="{{ route('admin.api-clients.revoke', $client) }}" onsubmit="return confirm('Revoke this API key? Existing requests will stop working immediately.');">
                                        @csrf
                                        <button class="btn btn-danger btn-sm" type="submit">Revoke</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="px-4 py-10 text-center">
                            <p class="text-sm font-semibold text-slate-700">No API clients yet</p>
                            <p class="mt-1 text-xs text-slate-500">Use “Create API client” above to issue the first key.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-3">{{ $clients->withQueryString()->links() }}</div>
</div>

<script>
    (function () {
        var openBtn = document.getElementById('open-client-btn');
        var cancelBtn = document.getElementById('cancel-client-btn');
        var panel = document.getElementById('client-form-panel');
        if (!openBtn || !panel) return;

        function setOpen(open) {
            panel.classList.toggle('hidden', !open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) {
                panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                var first = document.getElementById('name');
                if (first) first.focus({ preventScroll: true });
            } else {
                openBtn.focus();
            }
        }

        openBtn.addEventListener('click', function () {
            setOpen(panel.classList.contains('hidden'));
        });
        if (cancelBtn) cancelBtn.addEventListener('click', function () { setOpen(false); });
        panel.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') setOpen(false);
        });
    })();
</script>
@endsection