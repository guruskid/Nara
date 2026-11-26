@props(['tracking'])

<div class="card p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <p class="text-[0.65rem] font-extrabold uppercase tracking-[0.14em] text-brand-600">Tracking</p>
            <h2 class="mt-1 text-lg font-extrabold text-brand-950">{{ $tracking['headline'] }}</h2>
            <p class="mt-1 max-w-2xl text-xs leading-relaxed text-slate-600">{{ $tracking['message'] }}</p>
        </div>
        <span class="badge {{ in_array($tracking['state'], ['settled'], true) ? 'badge-green' : (in_array($tracking['state'], ['expired','late_payment_review','mismatch_review','review','failed'], true) ? 'badge-amber' : 'badge-blue') }}">
            {{ str_replace('_', ' ', $tracking['state']) }}
        </span>
    </div>

    <ol class="mt-5 space-y-0">
        @foreach($tracking['steps'] as $step)
            @php
                $dot = match ($step['state']) {
                    'done' => 'bg-brand-600 text-white',
                    'active' => 'bg-brand-100 text-brand-900 ring-2 ring-brand-500',
                    'failed' => 'bg-red-100 text-red-700',
                    default => 'bg-slate-100 text-slate-400',
                };
            @endphp
            <li class="flex gap-3">
                <div class="flex flex-col items-center">
                    <span class="flex h-6 w-6 items-center justify-center rounded-full text-[0.6rem] font-extrabold {{ $dot }}">
                        @if($step['state'] === 'done')
                            <svg viewBox="0 0 20 20" class="h-3 w-3" fill="currentColor"><path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd"/></svg>
                        @elseif($step['state'] === 'failed')
                            !
                        @else
                            {{ $loop->iteration }}
                        @endif
                    </span>
                    @if(! $loop->last)
                        <span class="my-1 h-5 w-px {{ $step['state'] === 'done' ? 'bg-brand-300' : 'bg-line' }}"></span>
                    @endif
                </div>
                <div class="pb-2">
                    <p class="text-xs font-extrabold {{ $step['state'] === 'pending' ? 'text-slate-400' : 'text-brand-950' }}">{{ $step['label'] }}</p>
                    @if($step['detail'])
                        <p class="mt-0.5 text-[0.65rem] text-slate-500">{{ $step['detail'] }}</p>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</div>
