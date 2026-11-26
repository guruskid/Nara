@extends('layouts.auth')

@section('title', 'Set up authenticator')
@section('content')
<p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Developer security</p>
<h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Set up authenticator app</h1>
<p class="mt-1 text-xs leading-relaxed text-slate-500">Scan the QR code with Google Authenticator, 1Password, Authy or another TOTP app. You can skip and enable it later.</p>

<div class="mt-5 flex flex-col items-center gap-4 rounded-xl border border-line bg-canvas p-4 sm:flex-row sm:items-start">
    <img src="{{ $qr }}" alt="Authenticator QR code" class="h-40 w-40 rounded-lg border border-line bg-white p-2">
    <div class="min-w-0 flex-1">
        <p class="text-xs font-extrabold text-brand-950">Scan this QR code</p>
        <p class="mt-1 text-[0.65rem] leading-relaxed text-slate-500">Or use the manual setup key below.</p>
        <div class="mt-2 flex items-center gap-2">
            <code class="min-w-0 flex-1 break-all rounded-lg bg-white px-2 py-1.5 font-mono text-[0.65rem] font-bold text-brand-950 ring-1 ring-line">{{ $secret }}</code>
            <button type="button" class="btn btn-secondary btn-sm" x-data="copyButton(@js($secret))" @click="copy()" x-text="copied ? 'Copied' : 'Copy'"></button>
        </div>
    </div>
</div>

<form method="POST" action="{{ route('developer.security.mfa.store') }}" class="mt-5 space-y-4">
    @csrf
    <div>
        <label class="field-label" for="code">Enter the 6-digit code</label>
        <input id="code" name="code" inputmode="numeric" class="input font-mono text-lg tracking-[0.3em]" maxlength="6" required autocomplete="one-time-code" placeholder="000000">
        @error('code')<p class="error">{{ $message }}</p>@enderror
    </div>
    <button class="btn btn-primary h-11 w-full" type="submit">Enable authenticator</button>
</form>

<form method="POST" action="{{ route('developer.security.mfa.skip') }}" class="mt-3">
    @csrf
    <button type="submit" class="w-full text-center text-xs font-bold text-slate-500 underline-offset-4 hover:text-brand-900 hover:underline">Skip for now</button>
</form>
<p class="mt-3 text-center text-[0.65rem] text-slate-500">Prefer email codes? <a href="{{ route('developer.security') }}" class="font-bold text-brand-900 underline">Enable email authentication instead</a></p>
<p class="mt-2 text-center text-[0.65rem] text-slate-500"><a href="{{ route('developer.security') }}" class="font-bold text-brand-900 hover:underline">← Back to security</a></p>
@endsection
