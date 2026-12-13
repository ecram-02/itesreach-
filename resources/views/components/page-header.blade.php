@props([
    'title' => null,
    'description' => null,
    'eyebrow' => null,
    'back' => null,
    'backLabel' => 'Back',
    'breadcrumbs' => [],
])

@php
    $trail = $breadcrumbs;

    if (empty($trail) && filled($title)) {
        $trail = [
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => $title],
        ];
    }
@endphp

<div {{ $attributes->merge(['class' => 'page-header']) }}>
    <div class="page-header-copy">
        @if (! empty($trail))
            <x-breadcrumbs :items="$trail" />
        @elseif ($back)
            <a href="{{ $back }}" class="back-link" wire:navigate.hover>
                <x-icon name="chevron-left" :size="12" />
                {{ $backLabel }}
            </a>
        @endif
        @if ($eyebrow)
            <p class="eyebrow">{{ $eyebrow }}</p>
        @endif
        <h1>{{ $title }}</h1>
        @if ($description)
            <p class="page-description">{{ $description }}</p>
        @endif
        {{ $slot }}
    </div>
    @isset($actions)
        <div class="page-actions">{{ $actions }}</div>
    @endisset
</div>
