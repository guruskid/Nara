<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    @php
        $authTitle = trim($__env->yieldContent('title'));
    @endphp
    <title>{{ $authTitle !== '' ? $authTitle.' · NARA' : 'NARA Developers' }}</title>
    <meta name="description" content="NARA developer portal — accountless payment collection API.">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @if(config('services.turnstile.enabled') && config('services.turnstile.site_key'))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer data-cfasync="false"></script>
    @endif
</head>
<body class="min-h-screen bg-canvas antialiased">
@include('partials.preloader')
<div class="grid min-h-screen lg:grid-cols-2">
    <div class="hidden flex-col justify-between bg-brand-950 p-10 text-white lg:flex">
        <x-logo variant="light" />
        <div>
            <p class="text-xs font-extrabold uppercase tracking-[0.16em] text-brand-100/60">NARA Developers</p>
            <h1 class="mt-4 max-w-md text-4xl font-extrabold tracking-[-0.04em]">Build collection into your product.</h1>
            <p class="mt-4 max-w-md text-sm leading-relaxed text-brand-100/70">Create accountless payment orders, share temporary receiving accounts, and track settlement through a versioned API. Sandbox keys are self-service; live keys require administrator approval.</p>
            <div class="mt-8 grid gap-3 text-xs text-brand-100/80">
                <p class="flex gap-2"><span class="text-brand-400">✓</span> Versioned REST API</p>
                <p class="flex gap-2"><span class="text-brand-400">✓</span> Sandbox payment simulator</p>
                <p class="flex gap-2"><span class="text-brand-400">✓</span> Safe status tracking</p>
            </div>
        </div>
        <p class="text-[0.65rem] text-brand-100/40">NARA · {{ config('nara.brand.domain') }}</p>
    </div>

    <div class="flex items-center justify-center px-5 py-10 sm:py-14">
        <div class="w-full max-w-md">
            <div class="lg:hidden"><x-logo /></div>
            <div class="mt-8 lg:mt-0">
                @include('partials.flashes')
                @yield('content')
            </div>
            <div class="mt-6 text-center text-[0.65rem] leading-relaxed text-slate-500">
                <a href="{{ route('home') }}" class="font-bold text-brand-900 hover:underline">← Back to NARA</a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
