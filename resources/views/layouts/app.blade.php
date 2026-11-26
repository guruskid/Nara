<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $pageTitle = trim($__env->yieldContent('title'));
    @endphp
    <title>{{ $pageTitle !== '' ? $pageTitle.' · NARA' : 'NARA — Request. Receive. Done.' }}</title>
    <meta name="description" content="@yield('description', 'Create a payment request in under a minute, share a temporary bank account, and receive automatic settlement. No account required.')">
    <meta name="theme-color" content="#064E3B">
    <meta property="og:title" content="{{ $pageTitle !== '' ? $pageTitle.' · NARA' : 'NARA — Request. Receive. Done.' }}">
    <meta property="og:description" content="@yield('description', 'Accountless payment collection across Africa with automatic NGN settlement.')">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:site_name" content="NARA">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="flex min-h-screen flex-col bg-canvas text-ink antialiased">
    <header x-data="{ open: false }" class="sticky top-0 z-40 border-b border-line/80 bg-canvas/90 backdrop-blur">
        <div class="container-nara flex h-16 items-center justify-between gap-4">
            <x-logo />

            <nav class="hidden items-center gap-1 lg:flex" aria-label="Main navigation">
                @foreach([
                    ['route' => 'how-it-works', 'label' => 'How it works'],
                    ['route' => 'pricing', 'label' => 'Pricing'],
                    ['route' => 'track', 'label' => 'Track payment'],
                    ['route' => 'developers', 'label' => 'Developers'],
                    ['route' => 'faq', 'label' => 'FAQ'],
                    ['route' => 'contact', 'label' => 'Contact'],
                ] as $item)
                    <a href="{{ route($item['route']) }}"
                       class="rounded-lg px-3 py-2 text-[0.82rem] font-bold transition {{ request()->routeIs($item['route']) ? 'bg-brand-50 text-brand-900' : 'text-slate-600 hover:bg-white hover:text-brand-900' }}">
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="hidden items-center gap-2 lg:flex">
                @if(auth('admin')->check())
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary btn-sm">Admin console</a>
                @elseif(auth()->check())
                    <a href="{{ route('developer.dashboard') }}" class="btn btn-secondary btn-sm">Developer dashboard</a>
                @endif
                <a href="{{ route('create.start') }}" class="btn btn-primary btn-sm">Create payment</a>
            </div>

            <button type="button" class="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-line bg-white text-brand-900 lg:hidden" @click="open = !open" :aria-expanded="open" aria-label="Toggle navigation">
                <svg x-show="!open" viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
                <svg x-show="open" x-cloak viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>

        <div x-show="open" x-cloak class="border-t border-line bg-canvas lg:hidden">
            <nav class="container-nara grid gap-1 py-3" aria-label="Mobile navigation">
                @foreach([
                    ['route' => 'how-it-works', 'label' => 'How it works'],
                    ['route' => 'pricing', 'label' => 'Pricing'],
                    ['route' => 'track', 'label' => 'Track payment'],
                    ['route' => 'developers', 'label' => 'Developers'],
                    ['route' => 'faq', 'label' => 'FAQ'],
                    ['route' => 'contact', 'label' => 'Contact'],
                ] as $item)
                    <a href="{{ route($item['route']) }}" class="rounded-lg px-3 py-2.5 text-sm font-bold text-slate-700 hover:bg-white">{{ $item['label'] }}</a>
                @endforeach
                @if(auth('admin')->check())
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary mt-2">Admin console</a>
                @elseif(auth()->check())
                    <a href="{{ route('developer.dashboard') }}" class="btn btn-secondary mt-2">Developer dashboard</a>
                @endif
                <a href="{{ route('create.start') }}" class="btn btn-primary mt-2">Create payment</a>
            </nav>
        </div>
    </header>

    <main class="flex-1">
        @yield('content')
    </main>

    <footer class="mt-auto border-t border-line bg-white">
        <div class="container-nara grid gap-10 py-12 md:grid-cols-[1.4fr_1fr_1fr_1fr]">
            <div>
                <x-logo />
                <p class="mt-4 max-w-xs text-sm leading-relaxed text-slate-600">Request. Receive. Done. Accountless payment collection with automatic settlement to your bank.</p>
                <p class="mt-4 text-xs font-semibold text-slate-500">{{ config('nara.brand.company') }} · {{ config('nara.brand.address') }}</p>
            </div>
            <div>
                <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Product</p>
                <ul class="mt-3 space-y-2 text-sm font-semibold text-slate-700">
                    <li><a class="hover:text-brand-900" href="{{ route('how-it-works') }}">How it works</a></li>
                    <li><a class="hover:text-brand-900" href="{{ route('pricing') }}">Pricing</a></li>
                    <li><a class="hover:text-brand-900" href="{{ route('track') }}">Track payment</a></li>
                    <li><a class="hover:text-brand-900" href="{{ route('developers') }}">Developers</a></li>
                </ul>
            </div>
            <div>
                <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Company</p>
                <ul class="mt-3 space-y-2 text-sm font-semibold text-slate-700">
                    <li><a class="hover:text-brand-900" href="{{ route('contact') }}">Contact</a></li>
                    <li><a class="hover:text-brand-900" href="{{ route('faq') }}">FAQ</a></li>
                    <li><a class="hover:text-brand-900" href="{{ route('security') }}">Security</a></li>
                </ul>
            </div>
            <div>
                <p class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Legal</p>
                <ul class="mt-3 space-y-2 text-sm font-semibold text-slate-700">
                    <li><a class="hover:text-brand-900" href="{{ route('terms') }}">Terms &amp; conditions</a></li>
                    <li><a class="hover:text-brand-900" href="{{ route('privacy') }}">Privacy policy</a></li>
                    <li><a class="hover:text-brand-900" href="{{ route('refunds') }}">Refund policy</a></li>
                </ul>
            </div>
        </div>
        <div class="border-t border-line">
            <div class="container-nara flex flex-col gap-2 py-5 text-[0.7rem] leading-relaxed text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                <p>© {{ date('Y') }} NARA. All rights reserved.</p>
                <p class="max-w-2xl sm:text-right">NARA is a payment technology platform, not a bank. Collections and payouts are processed through licensed payment partners. Non-NGN currencies and USD collections are available only where provider approval, corridor support and settlement arrangements are in place.</p>
            </div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
