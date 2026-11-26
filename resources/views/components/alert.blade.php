@props(['message' => null, 'type' => 'success'])

@if($message)
    @php
        $classes = match ($type) {
            'error' => 'border-red-200 bg-red-50 text-red-800',
            'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
            default => 'border-brand-100 bg-brand-50 text-brand-900',
        };
    @endphp
    <div {{ $attributes->merge(['class' => 'rounded-xl border px-4 py-3 text-sm font-semibold '.$classes]) }} role="status">
        {{ $message }}
    </div>
@endif
