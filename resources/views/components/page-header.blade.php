@props([
    'title' => null,
    'description' => null,
    'eyebrow' => null,
    'back' => null,
    'backLabel' => 'Back',
])

<div {{ $attributes->merge(['class' => 'page-header']) }}>
    <div class="page-header-copy">
        @if ($back)
            <a href="{{ $back }}" class="back-link">
                <x-icon name="arrow-left" :size="12" />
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
