@props([
    'title' => null,
    'description' => null,
    'bodyClass' => null,
    'flush' => false,
])

<section {{ $attributes->merge(['class' => 'panel']) }}>
    @if ($title || isset($actions))
        <header class="panel-header">
            <div>
                @if ($title)
                    <h2>{{ $title }}</h2>
                @endif
                @if ($description)
                    <p>{{ $description }}</p>
                @endif
                {{ $heading ?? '' }}
            </div>
            @isset($actions)
                <div class="panel-header-actions">{{ $actions }}</div>
            @endisset
        </header>
    @endif

    @if ($flush)
        {{ $slot }}
    @else
        <div class="panel-body {{ $bodyClass }}">{{ $slot }}</div>
    @endif

    @isset($footer)
        <div class="panel-footer">{{ $footer }}</div>
    @endisset
</section>
