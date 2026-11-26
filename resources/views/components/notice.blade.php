@props(['title' => null, 'description' => null])

<div {{ $attributes->merge(['class' => 'rounded-xl border border-line bg-white px-4 py-3.5']) }}>
    <div class="flex items-start gap-3">
        <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-brand-50 text-brand-900">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.6 17.2A2 2 0 0 0 4.3 20h15.4a2 2 0 0 0 1.7-2.8L13.7 3.9a2 2 0 0 0-3.4 0Z"/>
            </svg>
        </span>
        <div class="min-w-0">
            @if($title)
                <p class="text-[0.8rem] font-extrabold text-brand-950">{{ $title }}</p>
            @endif
            <div class="text-[0.78rem] leading-relaxed text-slate-600">{{ $slot }}</div>
        </div>
    </div>
</div>
