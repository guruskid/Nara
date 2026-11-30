@extends('layouts.admin')

@section('title', 'Edit API client')

@section('content')
<a href="{{ route('admin.api-clients.index') }}" class="text-[0.68rem] font-bold text-slate-500 hover:text-brand-900">← API clients</a>
<h1 class="mt-1 text-xl font-extrabold tracking-tight text-brand-950">Edit {{ $client->name }}</h1>
<p class="mt-1 text-xs text-slate-500">{{ $client->environment }} · {{ $client->key_prefix }}… · {{ $client->user?->email ?? 'Admin-issued' }}</p>

@include('partials.flashes')

@if(session('api_signing_secret'))
    <div class="mt-4 max-w-3xl rounded-xl border border-brand-200 bg-brand-50 p-4">
        <p class="text-xs font-extrabold text-brand-950">Request-signing secret</p>
        <p class="mt-1 text-[0.68rem] text-brand-900/70">Copy this secret now. It cannot be shown again.</p>
        <input class="input mt-2 font-mono text-xs" value="{{ session('api_signing_secret') }}" readonly onclick="this.select()">
    </div>
@endif

<form method="POST" action="{{ route('admin.api-clients.update', $client) }}" class="card mt-4 max-w-3xl p-5">
    @csrf
    @method('PUT')

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="field-label" for="name">Client name</label>
            <input class="input" id="name" name="name" value="{{ old('name', $client->name) }}" required>
            @error('name')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="rate_limit_per_minute">Rate limit / minute</label>
            <input class="input" id="rate_limit_per_minute" name="rate_limit_per_minute" type="number" min="1" max="10000" value="{{ old('rate_limit_per_minute', $client->rate_limit_per_minute) }}" required>
            @error('rate_limit_per_minute')<p class="error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="field-label" for="expires_at">Expires at <span class="font-normal text-slate-400">(optional)</span></label>
            <input class="input" id="expires_at" name="expires_at" type="datetime-local" value="{{ old('expires_at', $client->expires_at?->format('Y-m-d\\TH:i')) }}">
            @error('expires_at')<p class="error">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-2 pt-6 text-xs font-bold text-slate-700">
            <input type="checkbox" name="active" value="1" class="rounded border-line" @checked(old('active', $client->active))>
            Key active
        </label>
        <label class="flex items-center gap-2 pt-6 text-xs font-bold text-slate-700">
            <input type="checkbox" name="require_request_signing" value="1" class="rounded border-line" @checked(old('require_request_signing', $client->require_request_signing))>
            Require signed requests
        </label>
    </div>

    <fieldset class="mt-5">
        <legend class="field-label">Scopes</legend>
        <p class="help">Leave all unchecked to deny every API action. A key with no scopes can authenticate but cannot call endpoints.</p>
        <div class="mt-2 grid gap-2 sm:grid-cols-2">
            @foreach($scopes as $scope => $label)
                <label class="flex items-center gap-2 rounded-lg border border-line bg-canvas px-3 py-2 text-xs font-semibold text-slate-700">
                    <input type="checkbox" name="scopes[]" value="{{ $scope }}" class="h-4 w-4 rounded border-line text-brand-900" @checked(in_array($scope, old('scopes', $client->scopes ?? []), true))>
                    <span>{{ $label }} <code class="ml-1 text-[0.6rem] text-slate-400">{{ $scope }}</code></span>
                </label>
            @endforeach
        </div>
        @error('scopes')<p class="error">{{ $message }}</p>@enderror
        @error('scopes.*')<p class="error">{{ $message }}</p>@enderror
    </fieldset>

    <div class="mt-5">
        <label class="field-label" for="allowed_ips">Allowed IP addresses / CIDR ranges</label>
        <textarea class="input min-h-24 font-mono text-xs" id="allowed_ips" name="allowed_ips" placeholder="203.0.113.10&#10;198.51.100.0/24">{{ old('allowed_ips', implode("\n", $client->allowed_ips ?? [])) }}</textarea>
        <p class="help">One per line. Empty allows any IP. IPv4 and IPv6 are supported.</p>
        @error('allowed_ips')<p class="error">{{ $message }}</p>@enderror
    </div>

    <div class="mt-5 flex gap-2">
        <button class="btn btn-primary" type="submit">Save changes</button>
        <a href="{{ route('admin.api-clients.index') }}" class="btn btn-secondary">Cancel</a>
    </div>
</form>

<div class="card mt-4 max-w-3xl p-5">
    <h2 class="text-sm font-extrabold text-brand-950">Request signing</h2>
    <p class="mt-1 text-xs text-slate-500">
        Signed requests send <code>X-NARA-Timestamp</code>, <code>X-NARA-Nonce</code> and
        <code>X-NARA-Signature</code>. The signature is HMAC-SHA256 over timestamp, nonce, method, path and raw body.
    </p>
    <p class="mt-2 text-xs text-slate-500">Status: <span class="font-bold">{{ $client->require_request_signing ? 'Required' : 'Optional' }}</span> · Secret: <span class="font-bold">{{ $client->signingSecret() ? 'Set' : 'Not set' }}</span></p>

    <form method="POST" action="{{ route('admin.api-clients.signing-secret', $client) }}" class="mt-3" onsubmit="return confirm('Rotate the signing secret? Existing integrations will stop signing successfully until updated.');">
        @csrf
        <button class="btn btn-secondary btn-sm" type="submit">Rotate signing secret</button>
    </form>
</div>
@endsection
