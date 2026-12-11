@props([
    'title' => null,
    'description' => null,
    'eyebrow' => null,
    'back' => null,
    'backLabel' => 'Back',
    'breadcrumbs' => [],
])

<div {{ $attributes->merge(['class' => 'page-header']) }}>
    <div class="page-header-copy">
        @if (! empty($breadcrumbs))
            <nav class="breadcrumbs" aria-label="Breadcrumb">
                @foreach ($breadcrumbs as $crumb)
                    @if (! $loop->first)
                        <x-icon name="chevron-right" :size="10" />
                    @endif
                    @if (! empty($crumb['url']))
                        <a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
                    @else
                        <span aria-current="page">{{ $crumb['label'] }}</span>
                    @endif
                @endforeach
            </nav>
        @elseif ($back)
            <a href="{{ $back }}" class="back-link">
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
