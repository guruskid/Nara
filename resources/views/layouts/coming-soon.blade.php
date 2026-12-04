<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Coming soon · NARA')</title>
    <meta name="description" content="@yield('description', 'NARA is preparing accountless payment collection and automatic settlement.')">
    <meta name="robots" content="{{ ($lockdown ?? false) ? 'noindex,nofollow' : 'index,follow' }}">
    <meta name="theme-color" content="#064E3B">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:title" content="NARA — Request. Receive. Done.">
    <meta property="og:description" content="Accountless payment collection with automatic settlement.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('images/og-nara.png') }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @if(config('services.turnstile.enabled') && config('services.turnstile.site_key'))
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer data-cfasync="false"></script>
    @endif
</head>
<body class="min-h-screen bg-brand-950 text-white antialiased">
    @include('partials.preloader')
    <div class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute -right-40 -top-40 h-[34rem] w-[34rem] rounded-full bg-emerald-400/10 blur-3xl"></div>
        <div class="absolute -bottom-40 -left-32 h-[28rem] w-[28rem] rounded-full bg-emerald-300/10 blur-3xl"></div>
    </div>

    <header class="container-nara flex h-20 items-center">
        <x-logo variant="light" />
    </header>

    <main class="container-nara py-10 sm:py-16">
        @yield('content')
    </main>

    <footer class="container-nara flex flex-col gap-2 border-t border-white/10 py-6 text-[0.65rem] text-brand-100/50 sm:flex-row sm:items-center sm:justify-between">
        <p>© {{ date('Y') }} NARA. All rights reserved.</p>
        <div class="flex gap-4">
            <a href="{{ route('terms') }}" class="hover:text-white">Terms</a>
            <a href="{{ route('privacy') }}" class="hover:text-white">Privacy</a>
        </div>
    </footer>
</body>
</html>
