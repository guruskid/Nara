@props(['variant' => 'dark', 'href' => null, 'markOnly' => false])

@php
    $href = $href ?? route('home');
    $textClass = $variant === 'light' ? 'text-white' : 'text-brand-900';
@endphp

<a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center gap-2.5']) }} aria-label="NARA home">
    <span class="inline-flex h-9 w-9 items-center justify-center rounded-[11px] bg-brand-900 shadow-sm ring-1 ring-brand-950/10">
        <svg viewBox="0 0 40 40" class="h-6 w-6" fill="none" aria-hidden="true">
            <path d="M11.5 29V11h4.2l8.6 10.4V11h4.2v18h-4.2l-8.6-10.4V29h-4.2Z" fill="white"/>
        </svg>
    </span>
    @unless($markOnly)
        <span class="text-[1.15rem] font-extrabold tracking-[0.2em] {{ $textClass }}">NARA</span>
    @endunless
</a>
