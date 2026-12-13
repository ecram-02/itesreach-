@props([
    'items' => [],
])

@if (! empty($items))
    <nav {{ $attributes->merge(['class' => 'breadcrumbs']) }} aria-label="Breadcrumb">
        @foreach ($items as $crumb)
            @if (! $loop->first)
                <x-icon name="chevron-right" :size="10" />
            @endif

            @if (! empty($crumb['url']))
                <a href="{{ $crumb['url'] }}" wire:navigate.hover>{{ $crumb['label'] }}</a>
            @else
                <span aria-current="page">{{ $crumb['label'] }}</span>
            @endif
        @endforeach
    </nav>
@endif
