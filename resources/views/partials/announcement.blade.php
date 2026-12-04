@php
    $announcement = $announcement ?? [];
    $announcementEnabled = (bool) ($announcement['enabled'] ?? false);

    $tones = [
        'info' => [
            'bar' => 'from-brand-800 via-brand-500 to-[#b8e66b]',
            'chip' => 'bg-brand-50 text-brand-800 ring-brand-100',
            'dot' => 'bg-brand-500',
            'glow' => 'bg-brand-100',
            'icon' => 'bg-brand-50 text-brand-800 ring-brand-100',
            'button' => 'bg-brand-900 hover:bg-brand-950 focus-visible:ring-brand-900/40',
        ],
        'success' => [
            'bar' => 'from-emerald-700 via-emerald-500 to-lime-300',
            'chip' => 'bg-emerald-50 text-emerald-800 ring-emerald-100',
            'dot' => 'bg-emerald-500',
            'glow' => 'bg-emerald-100',
            'icon' => 'bg-emerald-50 text-emerald-700 ring-emerald-100',
            'button' => 'bg-emerald-700 hover:bg-emerald-800 focus-visible:ring-emerald-700/40',
        ],
        'warning' => [
            'bar' => 'from-amber-600 via-amber-400 to-yellow-200',
            'chip' => 'bg-amber-50 text-amber-800 ring-amber-100',
            'dot' => 'bg-amber-500',
            'glow' => 'bg-amber-100',
            'icon' => 'bg-amber-50 text-amber-700 ring-amber-100',
            'button' => 'bg-amber-600 hover:bg-amber-700 focus-visible:ring-amber-600/40',
        ],
        'critical' => [
            'bar' => 'from-rose-700 via-rose-500 to-orange-300',
            'chip' => 'bg-rose-50 text-rose-800 ring-rose-100',
            'dot' => 'bg-rose-500',
            'glow' => 'bg-rose-100',
            'icon' => 'bg-rose-50 text-rose-700 ring-rose-100',
            'button' => 'bg-rose-700 hover:bg-rose-800 focus-visible:ring-rose-700/40',
        ],
    ];

    $tone = $tones[$announcement['tone'] ?? 'info'] ?? $tones['info'];
@endphp

@if($announcementEnabled)
    <div
        x-data="announcementModal(@js($announcement['version'] ?? ''))"
        x-show="open"
        x-cloak
        class="fixed inset-0 z-[90] flex items-end justify-center p-4 sm:items-center"
        role="dialog"
        aria-modal="true"
        aria-labelledby="announcement-title"
        aria-describedby="announcement-body"
        @keydown.escape.window="dismiss()"
    >
        <div
            class="absolute inset-0 bg-brand-950/60 backdrop-blur-sm"
            @click="dismiss()"
            x-show="open"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
        ></div>

        <div
            x-ref="panel"
            tabindex="-1"
            class="relative w-full max-w-md overflow-hidden rounded-[1.75rem] bg-white shadow-[0_32px_90px_-24px_rgba(3,43,33,0.65)] ring-1 ring-black/5 outline-none"
            x-show="open"
            x-transition:enter="transition ease-out duration-300 delay-75"
            x-transition:enter-start="opacity-0 translate-y-6 scale-[0.96]"
            x-transition:enter-end="opacity-100 translate-y-0 scale-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100 translate-y-0 scale-100"
            x-transition:leave-end="opacity-0 translate-y-4 scale-[0.98]"
        >
            <div class="h-1.5 w-full bg-gradient-to-r {{ $tone['bar'] }}"></div>
            <div class="pointer-events-none absolute -right-12 -top-14 h-44 w-44 rounded-full blur-3xl {{ $tone['glow'] }} opacity-70" aria-hidden="true"></div>

            <div class="relative px-6 pb-6 pt-6">
                <button
                    type="button"
                    x-ref="dismissButton"
                    @click="dismiss()"
                    class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-900/40"
                    aria-label="Close announcement"
                >
                    <svg viewBox="0 0 20 20" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 5l10 10M15 5L5 15"/></svg>
                </button>

                <div class="flex items-start gap-4">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl ring-1 {{ $tone['icon'] }}">
                        @if(($announcement['tone'] ?? 'info') === 'success')
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                        @elseif(($announcement['tone'] ?? 'info') === 'warning')
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                        @elseif(($announcement['tone'] ?? 'info') === 'critical')
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8v5m0 3h.01"/><circle cx="12" cy="12" r="9"/></svg>
                        @else
                            <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3Z"/></svg>
                        @endif
                    </span>
                    <div class="min-w-0 pt-0.5">
                        <span class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-[0.62rem] font-extrabold uppercase tracking-[0.16em] ring-1 {{ $tone['chip'] }}">
                            <span class="h-1.5 w-1.5 rounded-full {{ $tone['dot'] }}"></span>
                            {{ $announcement['eyebrow'] }}
                        </span>
                        <h2 id="announcement-title" class="mt-3 text-[1.35rem] font-extrabold leading-tight tracking-[-0.03em] text-brand-950">
                            {{ $announcement['title'] }}
                        </h2>
                    </div>
                </div>

                @if(($announcement['lines'] ?? []) !== [])
                    <div id="announcement-body" class="mt-4 space-y-2 text-sm leading-relaxed text-slate-600">
                        @foreach($announcement['lines'] as $line)
                            <p>{{ $line }}</p>
                        @endforeach
                    </div>
                @else
                    <p id="announcement-body" class="sr-only">{{ $announcement['title'] }}</p>
                @endif
            </div>

            <div class="relative flex flex-col gap-2 border-t border-line bg-canvas/70 px-6 py-5">
                @if(($announcement['cta_url'] ?? '') !== '' && ($announcement['cta_label'] ?? '') !== '')
                    <a
                        href="{{ $announcement['cta_url'] }}"
                        @click="dismiss()"
                        class="btn w-full justify-center text-white shadow-sm focus:outline-none focus-visible:ring-4 {{ $tone['button'] }}"
                        @if(str_starts_with($announcement['cta_url'], 'http')) rel="noopener noreferrer" @endif
                    >
                        {{ $announcement['cta_label'] }}
                        <span aria-hidden="true">→</span>
                    </a>
                @endif
                <button type="button" @click="dismiss()" class="text-xs font-bold text-slate-500 transition hover:text-brand-900">
                    Maybe later
                </button>
            </div>
        </div>
    </div>
@endif
