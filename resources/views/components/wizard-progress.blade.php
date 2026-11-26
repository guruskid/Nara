@props(['steps' => [], 'current' => 1])

<ol class="flex items-center gap-1.5 sm:gap-3" aria-label="Payment request progress">
    @foreach($steps as $number => $label)
        <li class="flex flex-1 items-center gap-1.5 sm:gap-2">
            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-[0.65rem] font-extrabold
                {{ $number < $current ? 'bg-brand-100 text-brand-900' : ($number === $current ? 'bg-brand-900 text-white' : 'bg-white text-slate-400 ring-1 ring-line') }}">
                @if($number < $current)
                    <svg viewBox="0 0 20 20" class="h-3 w-3" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                @else
                    {{ $number }}
                @endif
            </span>
            <span class="hidden text-[0.7rem] font-bold sm:block {{ $number === $current ? 'text-brand-900' : 'text-slate-500' }}">{{ $label }}</span>
            @if(! $loop->last)
                <span class="h-px flex-1 {{ $number < $current ? 'bg-brand-500' : 'bg-line' }}"></span>
            @endif
        </li>
    @endforeach
</ol>
