@extends('layouts.app')

@section('title', 'System status')
@section('description', 'NARA platform and payment provider status information.')

@section('content')
<section class="border-b border-line bg-white">
    <div class="container-nara max-w-4xl py-12 sm:py-16">
        <p class="text-xs font-extrabold uppercase tracking-[0.14em] text-brand-600">Status</p>
        <h1 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-brand-950 sm:text-4xl">NARA status</h1>
        <p class="mt-3 text-sm leading-relaxed text-slate-600">A simple view of the systems NARA depends on. Payment provider status is shown as configured mode, not a live uptime claim.</p>
    </div>
</section>

<section class="py-8 sm:py-12">
    <div class="container-nara max-w-4xl space-y-4">
        <div class="rounded-2xl border {{ $database && $cache ? 'border-brand-200 bg-brand-50' : 'border-amber-200 bg-amber-50' }} p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="text-xs font-extrabold uppercase tracking-wider {{ $database && $cache ? 'text-brand-700' : 'text-amber-800' }}">Overall</p>
                    <p class="mt-1 text-xl font-extrabold {{ $database && $cache ? 'text-brand-950' : 'text-amber-950' }}">{{ $database && $cache ? 'Operational' : 'Degraded' }}</p>
                </div>
                <span class="badge {{ $database && $cache ? 'badge-green' : 'badge-amber' }}">{{ $database && $cache ? 'All core checks passing' : 'Check required' }}</span>
            </div>
            <p class="mt-2 text-[0.68rem] text-slate-500">Checked {{ $checkedAt->toDayDateTimeString() }}</p>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
            @foreach([
                ['Web application', true, 'Public pages, order pages and tracking are served by Laravel.'],
                ['Database', $database, 'Orders, ledger and audit records.'],
                ['Cache', $cache, 'Provider token cache and application cache.'],
                ['Webhook processing', true, 'Signed provider events are accepted and queued.'],
            ] as [$name, $ok, $copy])
                <div class="card p-4">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-extrabold text-brand-950">{{ $name }}</p>
                        <x-badge :tone="$ok ? 'green' : 'red'" :label="$ok ? 'Operational' : 'Degraded'" />
                    </div>
                    <p class="mt-1 text-[0.68rem] leading-relaxed text-slate-500">{{ $copy }}</p>
                </div>
            @endforeach
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-line px-5 py-4"><h2 class="text-sm font-extrabold text-brand-950">Payment providers</h2></div>
            <div class="divide-y divide-line">
                @forelse($providers as $provider)
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-xs">
                        <div>
                            <p class="font-bold text-brand-950">{{ $provider['name'] }}</p>
                            <p class="mt-0.5 text-slate-500">{{ $provider['sandbox'] ? 'Sandbox configuration' : 'Live configuration' }}</p>
                        </div>
                        <span class="badge {{ $provider['sandbox'] ? 'badge-amber' : 'badge-green' }}">{{ $provider['mode'] }}</span>
                    </div>
                @empty
                    <p class="p-5 text-xs text-slate-500">No payment provider is currently enabled.</p>
                @endforelse
            </div>
        </div>

        <x-notice title="Provider incidents">
            If a provider reports an outage, payment status may remain pending until webhooks or reconciliation recover. Check the latest transaction status before retrying. NARA will never ask you to send a second transfer without checking the first.
        </x-notice>

        <p class="text-center text-xs text-slate-500"><a href="{{ route('track') }}" class="font-extrabold text-brand-900 underline">Track a transaction</a> or <a href="{{ route('contact') }}" class="font-extrabold text-brand-900 underline">contact support</a>.</p>
    </div>
</section>
@endsection
