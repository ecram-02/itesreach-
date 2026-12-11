@props([
    'href' => null,
    'variant' => 'primary',
    'size' => null,
    'icon' => null,
    'iconTrailing' => null,
    'type' => 'button',
    'block' => false,
])

@php
    $classes = collect([
        'button',
        'button-'.$variant,
        $size ? 'button-'.$size : null,
        $block ? 'button-full' : null,
    ])->filter()->implode(' ');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-icon :name="$icon" :size="15" />
        @endif
        <span>{{ $slot }}</span>
        @if ($iconTrailing)
            <x-icon :name="$iconTrailing" :size="14" />
        @endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <x-icon :name="$icon" :size="15" />
        @endif
        <span>{{ $slot }}</span>
        @if ($iconTrailing)
            <x-icon :name="$iconTrailing" :size="14" />
        @endif
    </button>
@endif
