@props(['tone' => 'slate', 'label' => null])

<span {{ $attributes->merge(['class' => 'badge badge-'.$tone]) }}>
    @if($label)
        {{ $label }}
    @else
        {{ $slot }}
    @endif
</span>
