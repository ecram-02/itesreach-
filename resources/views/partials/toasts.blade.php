@php
    $initialToasts = [];
    foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'status' => 'success'] as $key => $type) {
        if (session($key)) {
            $initialToasts[] = ['type' => $type, 'message' => session($key)];
        }
    }
@endphp

<div
    class="toast-stack"
    aria-live="polite"
    aria-atomic="false"
    x-data="{
        toasts: [],
        sequence: 0,
        push(detail) {
            if (! detail || ! detail.message) return;
            const id = ++this.sequence;
            this.toasts.push({
                id,
                type: detail.type || 'info',
                title: detail.title || ({ success: 'Done', danger: 'Action failed', warning: 'Please check', info: 'Notice' }[detail.type] || 'Notice'),
                message: detail.message,
            });
            setTimeout(() => this.remove(id), detail.timeout || 6000);
        },
        remove(id) {
            this.toasts = this.toasts.filter((toast) => toast.id !== id);
        }
    }"
    x-init="@foreach ($initialToasts as $toast) push({{ Illuminate\Support\Js::from($toast) }}); @endforeach"
    x-on:notify.window="push($event.detail)"
>
    <template x-for="toast in toasts" :key="toast.id">
        <div
            class="toast"
            x-bind:class="{
                'is-success': toast.type === 'success',
                'is-danger': toast.type === 'danger',
                'is-warning': toast.type === 'warning'
            }"
            role="status"
        >
            <span class="toast-icon">
                <template x-if="toast.type === 'success'"><x-icon name="check" :size="12" /></template>
                <template x-if="toast.type === 'danger'"><x-icon name="alert-circle" :size="12" /></template>
                <template x-if="toast.type === 'warning'"><x-icon name="alert-triangle" :size="12" /></template>
                <template x-if="! ['success', 'danger', 'warning'].includes(toast.type)"><x-icon name="info" :size="12" /></template>
            </span>
            <span class="toast-copy">
                <strong x-text="toast.title"></strong>
                <span x-text="toast.message"></span>
            </span>
            <button type="button" class="toast-close" x-on:click="remove(toast.id)" aria-label="Dismiss notification">&times;</button>
        </div>
    </template>
</div>
