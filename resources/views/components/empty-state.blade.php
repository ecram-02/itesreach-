@props([
    'icon' => 'inbox',
    'title' => 'Nothing here yet',
    'description' => null,
    'compact' => false,
])

<div {{ $attributes->merge(['class' => 'empty-state'.($compact ? ' empty-state-compact' : '')]) }}>
    <span class="empty-icon">
        <x-icon :name="$icon" :size="$compact ? 15 : 18" />
    </span>
    <strong>{{ $title }}</strong>
    @if ($description)
        <p>{{ $description }}</p>
    @endif
    {{ $slot }}
</div>
