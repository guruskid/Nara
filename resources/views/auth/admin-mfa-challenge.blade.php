<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Two-factor authentication · NARA Admin</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
</head>
<body class="flex min-h-screen items-center justify-center bg-brand-950 px-5 py-10 antialiased">
<div class="w-full max-w-sm rounded-2xl bg-white p-6 shadow-2xl">
    <x-logo />
    <p class="mt-6 text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Administrator security</p>
    <h1 class="mt-2 text-xl font-extrabold text-brand-950">Authenticator code</h1>
    <p class="mt-1 text-xs leading-relaxed text-slate-500">Enter the 6-digit code for <strong>{{ $email }}</strong> to continue.</p>

    @if(session('status'))
        <div class="mt-3 rounded-lg border border-brand-100 bg-brand-50 px-3 py-2 text-[0.7rem] font-semibold text-brand-900">{{ session('status') }}</div>
    @endif
    @if($emailCodeSent && ! $totpEnabled)
        <div class="mt-3 rounded-lg border border-brand-100 bg-brand-50 px-3 py-2 text-[0.7rem] text-brand-900">A code was emailed to {{ $emailMasked }}. It expires in 10 minutes.</div>
    @endif
    @if($emailError)
        <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-[0.7rem] text-red-700">{{ $emailError }}</div>
    @endif
    @if($errors->any())
        <div class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-[0.7rem] text-red-700">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.mfa.challenge.verify') }}" class="mt-5 space-y-4">
        @csrf
        <div>
            <label class="field-label" for="code">{{ $totpEnabled ? 'Authenticator or recovery code' : 'Email code' }}</label>
            <input id="code" name="code" inputmode="numeric" class="input font-mono text-lg tracking-[0.3em]" maxlength="12" required autofocus autocomplete="one-time-code" placeholder="000000">
        </div>
        <button class="btn btn-primary h-11 w-full" type="submit">Verify and continue</button>
    </form>

    @if($emailEnabled && $totpEnabled)
        <form method="POST" action="{{ route('admin.mfa.challenge.email') }}" class="mt-3">
            @csrf
            <button class="btn btn-secondary btn-sm w-full" type="submit">Email me a code instead</button>
        </form>
    @elseif($emailEnabled)
        <form method="POST" action="{{ route('admin.mfa.challenge.email') }}" class="mt-3">
            @csrf
            <button class="text-xs font-bold text-brand-900 underline-offset-4 hover:underline" type="submit">Resend email code</button>
        </form>
    @endif

    <p class="mt-5 text-center text-[0.65rem] text-slate-500"><a href="{{ route('admin.login') }}" class="font-bold text-brand-900 hover:underline">← Use a different account</a></p>
</div>
</body>
</html>
