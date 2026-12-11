@props([
    'action',
    'params' => '',
    'title' => 'Confirm action',
    'message' => 'This action cannot be undone. Please confirm that you want to continue.',
    'confirmLabel' => 'Confirm',
    'cancelLabel' => 'Cancel',
    'variant' => 'danger',
    'icon' => 'trash',
    'class' => 'button button-danger-soft button-small',
])

<div
    x-data="{
        open: false,
        busy: false,
        run() {
            this.busy = true;
            Promise.resolve($wire.{{ $action }}({{ $params }})).finally(() => {
                this.busy = false;
                this.open = false;
            });
        }
    }"
    x-on:keydown.escape.window="open = false"
>
    <button type="button" class="{{ $class }}" x-on:click="open = true">
        @if ($icon)
            <x-icon :name="$icon" :size="14" />
        @endif
        <span>{{ $slot }}</span>
    </button>

    <template x-teleport="body">
        <div class="modal-layer" x-show="open" x-cloak style="display: none" role="dialog" aria-modal="true" aria-label="{{ $title }}">
            <div class="modal-backdrop" x-on:click="open = false"></div>
            <div class="modal-card modal-narrow">
                <header class="modal-header">
                    <div>
                        <h2>{{ $title }}</h2>
                    </div>
                    <button type="button" class="modal-close" x-on:click="open = false" aria-label="Close dialog">
                        <x-icon name="x" :size="16" />
                    </button>
                </header>
                <div class="modal-body">
                    <p class="muted" style="margin: 0; font-size: 11px; line-height: 1.65;">{{ $message }}</p>
                </div>
                <footer class="modal-footer">
                    <button type="button" class="button button-secondary" x-on:click="open = false">{{ $cancelLabel }}</button>
                    <button type="button" class="button button-{{ $variant }}" x-on:click="run()" x-bind:disabled="busy">
                        <span x-show="! busy">{{ $confirmLabel }}</span>
                        <span x-show="busy" class="inline"><span class="spinner"></span> Working…</span>
                    </button>
                </footer>
            </div>
        </div>
    </template>
</div>
