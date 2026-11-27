<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Set up MFA · NARA Admin</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
</head>
<body class="flex min-h-screen items-center justify-center bg-canvas px-5 py-10 antialiased">
<div class="w-full max-w-lg">
    <x-logo />
    <div class="card mt-6 p-6 sm:p-8">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Security required</p>
        <h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Enable multi-factor authentication</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Before using the administration console, add NARA to an authenticator app such as Google Authenticator, 1Password or Authy.</p>

        @include('partials.flashes')

        <div class="mt-5 flex flex-col items-center gap-3 rounded-xl border border-line bg-canvas p-4 sm:flex-row sm:items-start">
            <img src="{{ $qr }}" alt="Authenticator QR code" class="h-40 w-40 rounded-lg border border-line bg-white p-2">
            <div class="min-w-0 flex-1">
                <p class="text-xs font-extrabold text-brand-950">Scan with your authenticator app</p>
                <p class="mt-1 text-[0.65rem] leading-relaxed text-slate-500">Or enter the manual key below. Then confirm the 6-digit code.</p>
            </div>
        </div>

        <div class="mt-4 rounded-xl border border-line bg-canvas p-4">
            <p class="text-[0.65rem] font-extrabold uppercase tracking-wider text-slate-500">Manual setup key</p>
            <div class="mt-2 flex items-center gap-2">
                <code class="min-w-0 flex-1 break-all rounded-lg bg-white px-3 py-2 font-mono text-xs font-bold text-brand-950 ring-1 ring-line">{{ $secret }}</code>
                <button type="button" class="btn btn-secondary btn-sm" x-data="copyButton(@js($secret))" @click="copy()" x-text="copied ? 'Copied' : 'Copy'"></button>
            </div>
            <p class="mt-2 break-all text-[0.65rem] text-slate-500">{{ $uri }}</p>
        </div>

        <form method="POST" action="{{ route('admin.mfa.setup.store') }}" class="mt-5 space-y-4">
            @csrf
            <div>
                <label class="field-label" for="code">Enter the 6-digit code from your authenticator</label>
                <input id="code" name="code" inputmode="numeric" class="input font-mono text-lg tracking-[0.3em]" maxlength="6" required autocomplete="one-time-code" placeholder="000000">
                @error('code')<p class="error">{{ $message }}</p>@enderror
            </div>
            <button class="btn btn-primary w-full" type="submit">Enable MFA and continue</button>
        </form>

        <form method="POST" action="{{ route('admin.mfa.skip') }}" class="mt-3">
            @csrf
            <button type="submit" class="w-full text-center text-[0.7rem] font-bold text-slate-500 underline-offset-4 hover:text-brand-900 hover:underline">Skip for now</button>
        </form>
        <p class="mt-2 text-[0.65rem] leading-relaxed text-slate-500">You can enable MFA later from the security banner in the admin dashboard. Skipping reduces account security.</p>
        <p class="mt-2 text-center text-[0.65rem]"><a href="{{ route('admin.security') }}" class="font-bold text-brand-900 underline">Use email authentication instead</a></p>
    </div>
</div>
</body>
</html>
