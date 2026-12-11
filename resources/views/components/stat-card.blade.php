@props([
    'label',
    'value' => null,
    'icon' => 'chart',
    'tone' => 'blue',
    'caption' => null,
    'href' => null,
    'trend' => null,
])

@php
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'stat-card']) }}>
    <span class="stat-icon stat-icon-{{ $tone }}">
        <x-icon :name="$icon" :size="17" />
    </span>
    <span class="stat-content">
        <span class="stat-label">{{ $label }}</span>
        <span class="stat-value">{{ $value }}</span>
        @if ($caption || $trend)
            <span class="stat-caption">
                @if ($trend)
                    <span class="stat-trend {{ $trend['direction'] ?? 'positive' }}">
                        <x-icon :name="($trend['direction'] ?? 'positive') === 'positive' ? 'arrow-up-right' : 'arrow-right'" :size="10" />
                        {{ $trend['label'] ?? '' }}
                    </span>
                @endif
                {{ $caption }}
            </span>
        @endif
    </span>
</{{ $tag }}>
