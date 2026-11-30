<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin sign in · NARA</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @if(config('services.turnstile.enabled') && config('services.turnstile.site_key'))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer data-cfasync="false"></script>
    @endif
</head>
<body class="min-h-screen bg-canvas antialiased">
<div class="grid min-h-screen lg:grid-cols-2">
    <div class="hidden flex-col justify-between bg-brand-950 p-10 text-white lg:flex">
        <x-logo variant="light" />
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-brand-100/60">Operations console</p>
            <h1 class="mt-4 max-w-md text-4xl font-extrabold tracking-[-0.04em]">Every movement, verified.</h1>
            <p class="mt-4 max-w-md text-sm leading-relaxed text-brand-100/70">Review collections, reconcile exceptions and monitor settlements. Administrative access is role-based, MFA-protected and fully audited.</p>
            <div class="mt-8 grid gap-3 text-xs text-brand-100/80">
                <p class="flex gap-2"><span class="text-brand-400">✓</span> Signed webhook verification</p>
                <p class="flex gap-2"><span class="text-brand-400">✓</span> Immutable financial ledger</p>
                <p class="flex gap-2"><span class="text-brand-400">✓</span> No blind payout retries</p>
            </div>
        </div>
        <p class="text-[0.65rem] text-brand-100/40">NARA · {{ config('nara.brand.domain') }}</p>
    </div>

    <div class="flex items-center justify-center px-5 py-12">
        <div class="w-full max-w-sm">
            <div class="lg:hidden"><x-logo /></div>
            <p class="mt-8 text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600 lg:mt-0">Restricted access</p>
            <h1 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-brand-950">Administrator sign in</h1>
            <p class="mt-1 text-xs text-slate-500">Use your NARA administrator credentials. If MFA is enabled, the authenticator prompt appears next.</p>

            <div class="mt-6">
                @include('partials.flashes')
            </div>

            <form method="POST" action="{{ route('admin.login.store') }}" class="mt-5 space-y-4">
                @csrf
                <div>
                    <label class="field-label" for="email">Email address</label>
                    <input id="email" name="email" type="email" class="input" value="{{ old('email') }}" required autofocus autocomplete="username">
                </div>
                <div>
                    <label class="field-label" for="password">Password</label>
                    <input id="password" name="password" type="password" class="input" required autocomplete="current-password">
                </div>
                <x-turnstile />
                <button type="submit" class="btn btn-primary h-11 w-full">Sign in securely</button>
            </form>

            <p class="mt-4 text-center text-xs"><a href="{{ route('admin.password.request') }}" class="font-extrabold text-brand-900 underline">Forgot password?</a></p>
            <p class="mt-6 text-center text-[0.65rem] leading-relaxed text-slate-500">All sign-in attempts, MFA changes and sensitive actions are logged. Unauthorised access is prohibited.</p>
            <div class="mt-4 text-center"><a href="{{ route('home') }}" class="text-xs font-bold text-brand-900 hover:underline">← Back to NARA</a></div>
        </div>
    </div>
</div>
</body>
</html>
