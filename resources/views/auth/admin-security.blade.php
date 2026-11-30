@extends('layouts.admin')

@section('title', 'Security & MFA')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-xl font-extrabold tracking-tight text-brand-950">Security &amp; multi-factor authentication</h1>
        <p class="mt-1 text-xs text-slate-500">Use an authenticator app, email codes, or both. You can skip setup, but MFA is strongly recommended.</p>
    </div>
</div>

<div class="mt-4 grid gap-4 lg:grid-cols-2">
    <div class="card p-5">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-extrabold text-brand-950">Authenticator app</h2>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">Time-based codes from Google Authenticator, 1Password, Authy or another TOTP app.</p>
            </div>
            <span class="badge {{ $totpEnabled ? 'badge-green' : 'badge-slate' }}">{{ $totpEnabled ? 'Enabled' : 'Not enabled' }}</span>
        </div>

        @if($totpEnabled)
            <p class="mt-4 rounded-lg bg-brand-50 p-3 text-xs text-brand-900">Authenticator app protection is active. {{ $recoveryCodesCount }} recovery code(s) remain.</p>
        @else
            <a href="{{ route('admin.mfa.setup') }}" class="btn btn-primary btn-sm mt-4">Set up authenticator app</a>
        @endif
    </div>

    <div class="card p-5">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-extrabold text-brand-950">Email authentication</h2>
                <p class="mt-1 text-xs leading-relaxed text-slate-500">Receive a 6-digit code at <strong>{{ $admin->email }}</strong> when signing in.</p>
            </div>
            <span class="badge {{ $emailEnabled ? 'badge-green' : 'badge-slate' }}">{{ $emailEnabled ? 'Enabled' : 'Not enabled' }}</span>
        </div>

        <form method="POST" action="{{ route('admin.security.email.'.($emailEnabled ? 'disable' : 'enable')) }}" class="mt-4 space-y-3">
            @csrf
            <div>
                <label class="field-label" for="current_password">Confirm your password</label>
                <input id="current_password" name="current_password" type="password" class="input" required autocomplete="current-password">
                @error('current_password')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn {{ $emailEnabled ? 'btn-danger' : 'btn-primary' }} btn-sm" type="submit">{{ $emailEnabled ? 'Disable email codes' : 'Enable email codes' }}</button>
        </form>
    </div>
</div>

<div class="card mt-4 p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-extrabold text-brand-950">Active sessions</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-500">Sign out every other browser or device signed into this admin account. This session stays active.</p>
        </div>
        <form method="POST" action="{{ route('admin.security.sessions.revoke') }}" onsubmit="return confirm('Sign out all other admin sessions?');">
            @csrf
            <button class="btn btn-secondary btn-sm" type="submit">Sign out other sessions</button>
        </form>
    </div>
</div>

<div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900">
    <p class="font-extrabold">Security note</p>
    <p class="mt-1">If you enable email authentication while authenticator app MFA is off, emailed codes become your second factor. Skipping all MFA leaves this administrator account protected by password only. Enable at least one method.</p>
</div>
@endsection
