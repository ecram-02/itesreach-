@props([
    'id' => 'chart-'.uniqid(),
    'options' => [],
    'height' => 260,
    'class' => '',
])

<div wire:ignore {{ $attributes->merge(['class' => 'chart-host '.$class]) }} style="min-height: {{ $height }}px;">
    <div
        id="{{ $id }}"
        data-chart-id="{{ $id }}"
        x-data
        x-init="$nextTick(() => window.ITESReach.render($el, {{ Illuminate\Support\Js::from($options) }}))"
        style="min-height: {{ $height }}px;"
    ></div>
</div>
