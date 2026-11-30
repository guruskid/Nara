<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $adminTitle = trim($__env->yieldContent('title'));
    @endphp
    <title>{{ $adminTitle !== '' ? $adminTitle.' · ' : '' }}NARA Admin</title>
    <meta name="robots" content="noindex,nofollow">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
</head>
<body class="min-h-screen bg-[#f4f7f4] text-ink antialiased" x-data="{ sidebar: false }">
<div class="lg:flex">
    <div x-show="sidebar" x-cloak class="fixed inset-0 z-40 bg-black/40 lg:hidden" @click="sidebar = false"></div>

    <aside class="fixed inset-y-0 left-0 z-50 w-64 transform bg-brand-950 transition-transform lg:sticky lg:top-0 lg:h-screen lg:translate-x-0" :class="sidebar ? 'translate-x-0' : '-translate-x-full'" aria-label="Admin navigation">
        <div class="flex h-16 items-center justify-between px-5">
            <x-logo variant="light" :href="route('admin.dashboard')" />
            <button class="rounded-lg p-1.5 text-white/70 hover:bg-white/10 lg:hidden" @click="sidebar = false" aria-label="Close menu">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>

        <nav class="h-[calc(100vh-4rem)] overflow-y-auto px-3 pb-6">
            @php
                $groups = [
                    'Overview' => [
                        ['admin.dashboard', 'Dashboard', 'M3 12l9-8 9 8M5 10v10h14V10'],
                    ],
                    'Payments' => [
                        ['admin.transactions.index', 'Transactions', 'M4 5h16v14H4zM4 9h4m4 0h8M4 13h16M4 17h10'],
                        ['admin.orders.index', 'Payment orders', 'M4 5h16v14H4zM4 9h16M8 13h3'],
                        ['admin.collections.index', 'Collections', 'M12 3v18m5-14H9.5a3 3 0 000 6H14a3 3 0 010 6H7'],
                        ['admin.settlements.index', 'Settlements', 'M4 7h16v10H4zM8 12h8'],
                        ['admin.payouts.index', 'Payouts', 'M5 12h14m-5-5 5 5-5 5'],
                        ['admin.refunds.index', 'Refunds', 'M4 12a8 8 0 1016 0 8 8 0 00-16 0m11 3-3-3 3-3M8 12h6'],
                        ['admin.recoveries.index', 'Recovery queue', 'M12 3v18m5-14H9.5a3 3 0 000 6H14a3 3 0 010 6H7'],
                        ['admin.payment-reports.index', 'Payer reports', 'M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0Z'],
                        ['admin.disputes.index', 'Disputes', 'M4 4h16v16H4zM8 8h8M8 12h5M8 16h3'],
                        ['admin.conversions.index', 'Conversions', 'M4 8h13l-3-3m3 11H4l3 3'],
                    ],
                    'Risk & compliance' => [
                        ['admin.risk.index', 'Risk overview', 'M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0Z'],
                        ['admin.risk.alerts', 'Risk alerts', 'M12 8v4m0 4h.01M4 4h16v16H4z'],
                        ['admin.risk.blocklist', 'Blocklist', 'M18 6 6 18M6 6l12 12'],
                        ['admin.kyc-review.index', 'KYC review', 'M6 3h12v18H6zM9 7h6M9 11h6M9 15h4'],
                        ['admin.risk.watchlist', 'Fraud watchlist', 'M12 3l8 4v6c0 5-3.5 7.5-8 8-4.5-.5-8-3-8-8V7l8-4Zm-3 9 2 2 4-4'],
                        ['admin.risk.cases', 'Compliance cases', 'M8 7h8M8 11h8M8 15h5M5 3h14v18H5z'],
                        ['admin.risk.screenings', 'Screening', 'M11 4a7 7 0 104.2 12.6L21 22l-5.4-5.8A7 7 0 0011 4Z'],
                        ['admin.risk.network', 'Network graph', 'M12 3v6m0 6v6M5 12h14M7 7l10 10M17 7 7 17'],
                        ['admin.risk.identity-graph', 'Identity links', 'M7 8a3 3 0 100-6 3 3 0 000 6m10 0a3 3 0 100-6 3 3 0 000 6M7 8v4a4 4 0 004 4h2a4 4 0 004-4V8M9 22h6'],
                        ['admin.risk.payout-destinations', 'Payout destinations', 'M4 7h16v10H4zM8 12h8m-8 4h4'],
                        ['admin.risk.device-intelligence', 'Device intelligence', 'M9 3h6v3H9zM5 8h14v13H5zM9 13h6m-6 4h4'],
                        ['admin.risk.email-intelligence', 'Email intelligence', 'M3 5h18v14H3zM3 6l9 7 9-7'],
                        ['admin.risk.disposable-emails', 'Disposable emails', 'M3 5h18v14H3zM3 6l9 7 9-7M4 20 20 4'],
                        ['admin.risk.approvals', 'Approvals', 'M9 12l2 2 4-4M12 3a9 9 0 100 18 9 9 0 000-18'],
                        ['admin.risk.assurance', 'Fraud assurance', 'M4 20V10m5 10V4m5 16v-7m5 7V7'],
                        ['admin.legal-requests.index', 'Legal requests', 'M6 3h9l3 3v15H6zM9 9h6M9 13h6M9 17h4'],
                        ['admin.filings.index', 'SAR / STR filings', 'M6 3h12v18H6zM9 7h6M9 11h6M9 15h4'],
                    ],
                    'Finance' => [
                        ['admin.commissions.index', 'Commission rules', 'M12 3v18M8 7h6a3 3 0 010 6H8m0 0h7a3 3 0 010 6H8'],
                        ['admin.ledger.index', 'Financial ledger', 'M5 4h14v16H5zM8 8h8M8 12h8M8 16h5'],
                        ['admin.reconciliation.index', 'Reconciliation', 'M4 4v6h6M20 20v-6h-6M5.5 15a7 7 0 0012 2M18.5 9a7 7 0 00-12-2'],
                        ['admin.reports.index', 'Reports', 'M5 20V10m5 10V4m5 16v-7m5 7V7'],
                    ],
                    'Accounts' => [
                        ['admin.live-requests.index', 'Live access', 'M9 12l2 2 4-4m5.6-2.6A9 9 0 1112 21a9 9 0 01-6.4-2.6'],
                        ['admin.developers.index', 'Developers', 'M16 20v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M10 10a4 4 0 100-8 4 4 0 000 8m8 10v-2a4 4 0 00-3-3.87M16 2.13a4 4 0 010 7.75'],
                        ['admin.deletion-requests.index', 'Deletion requests', 'M4 7h16M9 7V5h6v2m-8 0 1 13h8l1-13M10 11v5m4-5v5'],
                        ['admin.beneficiaries.index', 'Beneficiaries', 'M16 20v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M10 10a4 4 0 100-8 4 4 0 000 8m10 10v-2a4 4 0 00-3-3.87M16 2.13a4 4 0 010 7.75'],
                    ],
                    'System' => [
                        ['admin.providers.index', 'Providers', 'M4 7h16v10H4zM8 7V5h8v2M8 17v2h8v-2'],
                        ['admin.webhooks.index', 'Webhook logs', 'M8 3v6m8-6v6M5 9h14v12H5zM9 15l2 2 4-4'],
                        ['admin.developer-webhooks.index', 'Developer webhooks', 'M4 6h16M4 12h16M4 18h16M18 15v6m-3-3h6'],
                        ['admin.activity.index', 'Activity logs', 'M12 8v4l3 2M12 3a9 9 0 100 18 9 9 0 000-18'],
                        ['admin.api-clients.index', 'API clients', 'M15 7a3 3 0 11-6 0 3 3 0 016 0ZM8 13a5 5 0 00-5 5v2h8m5-6v7m-3.5-3.5h7'],
                        ['admin.settings.index', 'System settings', 'M12 15a3 3 0 100-6 3 3 0 000 6m0-12v2m0 14v2M3 12h2m14 0h2M5.6 5.6l1.4 1.4m10 10 1.4 1.4m0-12.8-1.4 1.4m-10 10-1.4 1.4'],
                        ['admin.emergency.index', 'Emergency controls', 'M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 001.7 3h17a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0Z'],
                        ['admin.users.index', 'Admin users', 'M16 20v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2M10 10a4 4 0 100-8 4 4 0 000 8m8 10v-2a4 4 0 00-3-3.87M16 2.13a4 4 0 010 7.75'],
                        ['admin.queue.index', 'Queue monitor', 'M4 6h16M4 12h16M4 18h10M18 16v6m-3-3h6'],
                    ],
                ];
            @endphp

            @php
                $adminRole = auth('admin')->user()?->role->value;
                $groupRoles = [
                    'Risk & compliance' => ['super_admin', 'admin', 'finance', 'compliance', 'auditor'],
                    'Finance' => ['super_admin', 'admin', 'finance', 'auditor'],
                    'System' => ['super_admin'],
                ];
                $linkRoles = [
                    'admin.risk.blocklist' => ['super_admin', 'admin', 'compliance', 'auditor'],
                    'admin.risk.approvals' => ['super_admin', 'admin', 'finance', 'auditor'],
                    'admin.risk.network' => ['super_admin', 'admin', 'compliance', 'auditor'],
                    'admin.risk.identity-graph' => ['super_admin', 'admin', 'compliance', 'auditor'],
                    'admin.risk.device-intelligence' => ['super_admin', 'admin', 'compliance', 'auditor'],
                    'admin.risk.email-intelligence' => ['super_admin', 'admin', 'compliance', 'auditor'],
                    'admin.risk.disposable-emails' => ['super_admin', 'admin', 'compliance', 'auditor'],
                    'admin.legal-requests.index' => ['super_admin', 'admin', 'finance', 'compliance', 'auditor'],
                    'admin.filings.index' => ['super_admin', 'admin', 'finance', 'compliance', 'auditor'],
                    'admin.refunds.index' => ['super_admin', 'admin', 'finance', 'auditor'],
                    'admin.recoveries.index' => ['super_admin', 'admin', 'finance', 'compliance', 'auditor'],
                    'admin.conversions.index' => ['super_admin', 'admin', 'finance', 'auditor'],
                    'admin.live-requests.index' => ['super_admin', 'admin', 'finance', 'compliance', 'auditor', 'support'],
                    'admin.developers.index' => ['super_admin', 'support'],
                    'admin.deletion-requests.index' => ['super_admin', 'support'],
                ];
            @endphp

            @foreach($groups as $group => $links)
                @if(! isset($groupRoles[$group]) || in_array($adminRole, $groupRoles[$group], true))
                    @php
                        $visibleLinks = collect($links)->filter(function (array $link) use ($adminRole, $linkRoles): bool {
                            return ! isset($linkRoles[$link[0]]) || in_array($adminRole, $linkRoles[$link[0]], true);
                        });
                    @endphp

                    @if($visibleLinks->isNotEmpty())
                        <p class="mt-5 px-2 text-[0.6rem] font-extrabold uppercase tracking-[0.16em] text-white/35">{{ $group }}</p>
                        <div class="mt-1.5 space-y-0.5">
                            @foreach($visibleLinks as [$routeName, $label, $iconPath])
                                @if(Route::has($routeName))
                                    <a href="{{ route($routeName) }}" class="admin-link {{ request()->routeIs(str_replace('.index', '.*', $routeName)) || request()->routeIs($routeName) ? 'admin-link-active' : '' }}">
                                        <svg viewBox="0 0 24 24" class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $iconPath }}"/></svg>
                                        {{ $label }}
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    @endif
                @endif
            @endforeach

            <div class="mt-6 border-t border-white/10 px-2 pt-4">
                <a href="{{ route('home') }}" target="_blank" class="admin-link">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M14 3h7v7m0-7L10 14M5 5h5v2H7v10h10v-3h2v5H5z"/></svg>
                    Open public site
                </a>
            </div>
        </nav>
    </aside>

    <div class="min-w-0 flex-1">
        <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b border-line bg-white/90 px-4 backdrop-blur sm:px-6">
            <div class="flex min-w-0 items-center gap-3">
                <button class="rounded-lg border border-line p-2 text-brand-900 lg:hidden" @click="sidebar = true" aria-label="Open menu">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
                <div class="min-w-0">
                    <p class="truncate text-sm font-extrabold text-brand-950">@yield('title', 'Administration')</p>
                    <p class="text-[0.65rem] text-slate-500">NARA operations console</p>
                </div>
            </div>

            <div class="flex items-center gap-3" x-data="{ menu: false }">
                <span class="hidden rounded-full bg-brand-50 px-2.5 py-1 text-[0.6rem] font-extrabold uppercase tracking-wide text-brand-900 sm:inline-flex">{{ auth('admin')->user()?->role->label() }}</span>
                <div class="relative">
                    <button class="flex items-center gap-2 rounded-lg border border-line bg-white px-2.5 py-1.5 text-xs font-extrabold text-brand-950" @click="menu = !menu">
                        <span class="flex h-6 w-6 items-center justify-center rounded-full bg-brand-900 text-[0.6rem] text-white">{{ auth('admin')->user()?->initials() }}</span>
                        <span class="hidden max-w-[9rem] truncate sm:block">{{ auth('admin')->user()?->name }}</span>
                        <svg viewBox="0 0 24 24" class="h-3 w-3" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div x-show="menu" x-cloak @click.outside="menu = false" class="absolute right-0 z-50 mt-2 w-56 rounded-xl border border-line bg-white p-2 shadow-xl">
                        <p class="px-3 py-2 text-[0.65rem] font-bold text-slate-500">{{ auth('admin')->user()?->email }}</p>
                        <a href="{{ route('admin.security') }}" class="block rounded-lg px-3 py-2 text-xs font-extrabold text-brand-900 hover:bg-brand-50">Security &amp; MFA</a>
                        <form method="POST" action="{{ route('admin.logout') }}">
                            @csrf
                            <button class="w-full rounded-lg px-3 py-2 text-left text-xs font-extrabold text-red-700 hover:bg-red-50">Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <main class="p-4 sm:p-6">
            @if(session('mfa_recovery_codes'))
                <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4">
                    <p class="text-sm font-extrabold text-amber-900">Save these recovery codes now. They will not be shown again.</p>
                    <div class="mt-3 grid grid-cols-2 gap-2 font-mono text-xs text-amber-950 sm:grid-cols-4">
                        @foreach(session('mfa_recovery_codes') as $code)
                            <span class="rounded bg-white/70 px-2 py-1.5">{{ $code }}</span>
                        @endforeach
                    </div>
                </div>
            @endif

            @if(auth('admin')->user() && ! auth('admin')->user()->hasMfa())
                <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-xs text-amber-900">
                    <p><strong>MFA is not enabled.</strong> Add an authenticator app or email codes to protect this administrator account.</p>
                    <a href="{{ route('admin.security') }}" class="btn btn-secondary btn-sm">Set up MFA</a>
                </div>
            @endif

            @include('partials.flashes')
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
