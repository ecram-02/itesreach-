@props([
    'tone' => 'neutral',
    'label' => null,
])

<span {{ $attributes->merge(['class' => 'status-pill status-'.$tone]) }}>{{ $label ?? $slot }}</span>
