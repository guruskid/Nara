@extends('layouts.admin')

@section('title', 'Risk alerts')

@section('content')
<div class="mx-auto space-y-4">
    <section class="relative overflow-hidden rounded-2xl bg-[#102a24] px-5 py-5 text-white shadow-[0_12px_32px_rgba(16,42,36,0.15)] sm:px-6">
        <div class="pointer-events-none absolute -right-20 -top-24 h-64 w-64 rounded-full bg-[#b8e66b]/15 blur-3xl"></div>
        <div class="relative flex flex-wrap items-end justify-between gap-5">
            <div>
                <div class="mb-3 inline-flex items-center gap-2 text-[0.62rem] font-extrabold uppercase tracking-[0.15em] text-[#b8e66b]"><span class="h-1.5 w-1.5 rounded-full bg-[#b8e66b]"></span>Risk operations</div>
                <h1 class="text-xl font-extrabold tracking-[-0.04em] sm:text-2xl">Review risk with confidence.</h1>
                <p class="mt-1.5 max-w-xl text-xs leading-relaxed text-white/65">Investigate signals, protect funds and document decisions before settlement.</p>
            </div>
            <a href="{{ route('admin.risk.index') }}" class="rounded-xl border border-white/15 bg-white/10 px-4 py-2.5 text-xs font-extrabold text-white hover:bg-white/20">Risk overview →</a>
        </div>
        <div class="relative mt-5 grid grid-cols-2 gap-2 border-t border-white/10 pt-3 sm:grid-cols-5">
            @foreach([['Open', $summary['open'], 'text-white'], ['Critical', $summary['critical'], 'text-red-300'], ['High', $summary['high'], 'text-amber-300'], ['Medium', $summary['medium'], 'text-sky-300'], ['Resolved', $summary['resolved'], 'text-[#b8e66b]']] as [$label, $value, $tone])
                <div><p class="text-[0.6rem] font-bold uppercase tracking-wider text-white/45">{{ $label }}</p><p class="mt-1 text-xl font-extrabold {{ $tone }}">{{ number_format($value) }}</p></div>
            @endforeach
        </div>
    </section>

    @include('partials.flashes')

    <section class="rounded-2xl border border-[#e1e9e2] bg-white p-4 shadow-[0_6px_20px_rgba(16,42,36,0.04)]">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-[0.62rem] font-extrabold uppercase tracking-[0.14em] text-brand-700">Alert inbox</p><h2 class="mt-1 text-lg font-extrabold tracking-tight text-[#102a24]">{{ $status === 'open' ? 'Alerts requiring review' : 'Risk alert history' }}</h2></div>
            <p class="text-xs text-slate-500">{{ $alerts->total() }} alert(s) matching your filters</p>
        </div>
        <form method="GET" action="{{ route('admin.risk.alerts') }}" class="mt-3 flex flex-nowrap items-center gap-2 overflow-x-auto pb-1">
            <select class="input min-w-[10rem]" name="status" aria-label="Alert status">
                @foreach(['open' => 'Open alerts', 'resolved' => 'Resolved alerts', '' => 'All alerts'] as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach
            </select>
            <select class="input min-w-[14rem]" name="type" aria-label="Alert type"><option value="">All alert types</option>@foreach($types as $option)<option value="{{ $option }}" @selected($type === $option)>{{ ucfirst(str_replace('_', ' ', $option)) }}</option>@endforeach</select>
            <button class="btn btn-secondary btn-sm shrink-0" type="submit">Apply filters</button>
        </form>
    </section>

    <section class="space-y-4" aria-label="Risk alerts">
        @forelse($alerts as $alert)
            @php
                $severity = $alert->severity;
                $accent = $severity === 'critical' ? 'border-l-red-500' : ($severity === 'high' ? 'border-l-amber-500' : 'border-l-sky-500');
                $severityBadge = $severity === 'critical' ? 'bg-red-100 text-red-700' : ($severity === 'high' ? 'bg-amber-100 text-amber-700' : 'bg-sky-100 text-sky-700');
            @endphp
            <article class="overflow-hidden rounded-2xl border border-[#e1e9e2] border-l-4 {{ $accent }} bg-white shadow-[0_6px_20px_rgba(16,42,36,0.04)]">
                <div class="flex flex-col gap-3 p-4 lg:flex-row lg:items-center">
                    <div class="flex min-w-0 flex-1 items-start gap-3">
                        <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-xl {{ $severityBadge }} text-xs font-extrabold">{{ strtoupper(substr($severity, 0, 1)) }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full px-2 py-1 text-[0.58rem] font-extrabold uppercase tracking-wide {{ $severityBadge }}">{{ $severity }}</span>
                                <span class="text-[0.62rem] font-bold uppercase tracking-wide text-slate-400">{{ str_replace('_', ' ', $alert->type) }}</span>
                                <span class="text-[0.62rem] text-slate-400">{{ $alert->created_at?->format('j M Y, g:ia') }}</span>
                            </div>
                            <div class="mt-1.5 flex flex-wrap items-baseline gap-x-2 gap-y-1">
                                @if($alert->order)<a href="{{ route('admin.orders.show', $alert->order) }}" class="font-mono text-xs font-extrabold text-brand-900 hover:underline">{{ $alert->order->public_reference }}</a><span class="text-[0.68rem] text-slate-500">{{ $alert->order->creator_name }} · {{ $alert->order->collectionMoney()->format() }}</span>@else<span class="text-xs font-extrabold text-[#102a24]">Unlinked alert</span>@endif
                            </div>
                            <p class="mt-1 line-clamp-1 text-[0.68rem] text-slate-600">{{ implode(' ', (array) $alert->reasons) }}</p>
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-2 lg:pl-3">
                        <span class="rounded-full px-2.5 py-1 text-[0.58rem] font-extrabold uppercase tracking-wide {{ $alert->status === 'open' ? 'bg-amber-100 text-amber-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $alert->status }}</span>
                        @if($alert->order)<a href="{{ route('admin.orders.show', $alert->order) }}" class="btn btn-secondary btn-sm">Open order</a>@endif
                    </div>
                </div>
                @if($alert->status === 'open' && auth('admin')->user()?->canManageMoney())
                    <div class="border-t border-[#edf1ed] bg-[#fbfdfb] px-4 py-3">
                        <form method="POST" action="{{ route('admin.risk.alerts.resolve', $alert) }}" x-data="{ action: 'clear' }">
                            @csrf
                            <div>
                                <p class="text-[0.62rem] font-extrabold uppercase tracking-wider text-brand-700">Decision</p>
                                <p class="mt-0.5 text-[0.68rem] text-slate-500">Choose how this alert should be handled.</p>
                            </div>
                            <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end">
                                <div class="w-full sm:w-40">
                                    <label class="field-label" for="risk-action-{{ $alert->id }}">Action</label>
                                    <select id="risk-action-{{ $alert->id }}" class="input" name="action" x-model="action" aria-label="Risk decision"><option value="clear">Clear and continue</option><option value="hold">Hold payout</option><option value="block">Block payment</option></select>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <label class="field-label" for="risk-note-{{ $alert->id }}">Required decision note</label>
                                    <input id="risk-note-{{ $alert->id }}" class="input" name="note" placeholder="Explain the evidence and decision" required maxlength="1000">
                                </div>
                                <div x-show="action !== 'clear'" x-cloak class="sm:w-28">
                                    <label class="field-label" for="risk-hours-{{ $alert->id }}">Hold hours</label>
                                    <input id="risk-hours-{{ $alert->id }}" class="input" name="hold_hours" type="number" min="1" max="168" placeholder="24">
                                </div>
                                <button class="btn btn-primary shrink-0" type="submit">Save decision</button>
                            </div>
                        </form>
                    </div>
                @elseif($alert->status === 'open')
                    <div class="border-t border-amber-100 bg-amber-50 px-4 py-2.5 text-[0.68rem] text-amber-900">You can investigate this alert, but only finance, admin or super administrator can resolve financial actions.</div>
                @else
                    <div class="border-t border-[#edf1ed] bg-[#fbfdfb] px-4 py-2.5 text-[0.68rem] text-slate-500"><strong class="text-slate-700">Resolution:</strong> {{ $alert->resolution ?: 'Recorded without a note.' }}</div>
                @endif
            </article>
        @empty
            <div class="rounded-2xl border border-dashed border-[#cdddc9] bg-[#f6f9f5] p-10 text-center"><div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-emerald-100 text-xl text-emerald-700">✓</div><p class="mt-3 text-sm font-extrabold text-[#102a24]">No risk alerts found</p><p class="mt-1 text-xs text-slate-500">Try changing the filters or continue monitoring.</p></div>
        @endforelse
    </section>

    @if($alerts->hasPages())<div>{{ $alerts->links() }}</div>@endif
</div>
@endsection
