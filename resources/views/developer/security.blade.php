@extends('layouts.app')

@section('title', 'Developer security')
@section('content')
<div class="container-nara max-w-4xl py-8 sm:py-12">
    @include('partials.flashes')
    @if(session('mfa_recovery_codes'))
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4">
            <p class="text-sm font-extrabold text-amber-900">Save these recovery codes. They are shown once.</p>
            <div class="mt-3 grid grid-cols-2 gap-2 font-mono text-xs text-amber-950 sm:grid-cols-4">
                @foreach(session('mfa_recovery_codes') as $code)
                    <span class="rounded bg-white/70 px-2 py-1.5">{{ $code }}</span>
                @endforeach
            </div>
        </div>
    @endif

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Account security</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Multi-factor authentication</h1>
            <p class="mt-1 text-xs text-slate-500">Protect API keys and account access with an authenticator app, email codes, or both.</p>
        </div>
        <a href="{{ route('developer.dashboard') }}" class="btn btn-secondary btn-sm">Back to dashboard</a>
    </div>

    <div class="mt-5 grid gap-4 lg:grid-cols-2">
        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-brand-950">Authenticator app</h2>
                    <p class="mt-1 text-xs text-slate-500">Time-based codes from a TOTP app.</p>
                </div>
                <span class="badge {{ $totpEnabled ? 'badge-green' : 'badge-slate' }}">{{ $totpEnabled ? 'Enabled' : 'Not enabled' }}</span>
            </div>
            @if($totpEnabled)
                <p class="mt-4 rounded-lg bg-brand-50 p-3 text-xs text-brand-900">Authenticator protection is active. {{ $recoveryCodesCount }} recovery code(s) remain.</p>
            @else
                <a href="{{ route('developer.security.mfa.setup') }}" class="btn btn-primary btn-sm mt-4">Set up authenticator app</a>
            @endif
        </div>

        <div class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-extrabold text-brand-950">Email authentication</h2>
                    <p class="mt-1 text-xs text-slate-500">Receive a 6-digit code at <strong>{{ $user->email }}</strong>.</p>
                </div>
                <span class="badge {{ $emailEnabled ? 'badge-green' : 'badge-slate' }}">{{ $emailEnabled ? 'Enabled' : 'Not enabled' }}</span>
            </div>

            <form method="POST" action="{{ route('developer.security.email.'.($emailEnabled ? 'disable' : 'enable')) }}" class="mt-4 space-y-3">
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
                <p class="mt-1 text-xs leading-relaxed text-slate-500">Sign out every other browser or device signed into this developer account. This session stays active.</p>
            </div>
            <form method="POST" action="{{ route('developer.security.sessions.revoke') }}" onsubmit="return confirm('Sign out all other sessions?');">
                @csrf
                <button class="btn btn-secondary btn-sm" type="submit">Sign out other sessions</button>
            </form>
        </div>
    </div>

    <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs leading-relaxed text-amber-900">
        <p class="font-extrabold">Skipping is allowed, but not recommended.</p>
        <p class="mt-1">If you enable either method, NARA will ask for a code the next time you sign in. Email codes expire after 10 minutes.</p>
    </div>
</div>
@endsection
