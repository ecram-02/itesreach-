@props([
    'show' => false,
    'close' => null,
    'title' => null,
    'description' => null,
    'size' => null,
])

@if ($show)
    <div
        class="modal-layer"
        role="dialog"
        aria-modal="true"
        @if($title) aria-label="{{ $title }}" @endif
        @if($close) wire:keydown.escape.window="{{ $close }}" @endif
        wire:cloak
    >
        <div class="modal-backdrop" @if($close) wire:click="{{ $close }}" @endif></div>
        <div class="modal-card {{ $size ? 'modal-'.$size : '' }}">
            @if ($title || $close)
                <header class="modal-header">
                    <div>
                        @if ($title)
                            <h2>{{ $title }}</h2>
                        @endif
                        @if ($description)
                            <p>{{ $description }}</p>
                        @endif
                    </div>
                    @if ($close)
                        <button type="button" class="modal-close" wire:click="{{ $close }}" aria-label="Close dialog">
                            <x-icon name="x" :size="16" />
                        </button>
                    @endif
                </header>
            @endif

            <div class="modal-body">
                {{ $slot }}
            </div>

            @if (isset($footer))
                <footer class="modal-footer">
                    {{ $footer }}
                </footer>
            @endif
        </div>
    </div>
@endif
