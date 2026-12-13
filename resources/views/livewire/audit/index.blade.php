<div>
    <x-page-header
        eyebrow="Administration"
        title="Audit log"
        description="An append-only record of sensitive actions: sign-ins, configuration changes, role updates, sends and report exports. Values for passwords and secrets are redacted."
    >
        <x-slot:actions>
            <span class="badge">{{ number_format($logs->total()) }} entries</span>
        </x-slot:actions>
    </x-page-header>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search event, model or IP…" aria-label="Search audit log">
                </label>
                <select class="filter-select" wire:model.live="event" aria-label="Filter by event">
                    <option value="">All events</option>
                    @foreach ($events as $eventName)
                        <option value="{{ $eventName }}">{{ $eventName }}</option>
                    @endforeach
                </select>
                <select class="filter-select" wire:model.live="userId" aria-label="Filter by user">
                    <option value="">All users</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="table-toolbar-right">
                <div class="inline" style="gap: 6px;">
                    <label class="filter-field" style="margin:0;">
                        <span class="sr-only">From date</span>
                        <input type="date" class="form-control form-control-small" wire:model.live="from" aria-label="From date">
                    </label>
                    <span class="muted-small">to</span>
                    <label class="filter-field" style="margin:0;">
                        <span class="sr-only">To date</span>
                        <input type="date" class="form-control form-control-small" wire:model.live="to" aria-label="To date">
                    </label>
                </div>
            </div>
        </div>

        @if ($logs->isEmpty())
            <x-empty-state icon="audit" title="No audit entries match" description="Adjust the filters or perform an action that is audited, such as updating settings or sending a campaign." />
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="row-number-header">#</th>
                            <th>When</th>
                            <th>Event</th>
                            <th>Actor</th>
                            <th>Object</th>
                            <th>IP address</th>
                            <th class="row-actions">Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr wire:key="audit-{{ $log->id }}">
                                <td class="row-number-cell">{{ $loop->iteration }}</td>
                                <td class="numeric" style="white-space: nowrap;">{{ $log->created_at?->format('j M Y, H:i:s') }}</td>
                                <td><span class="badge badge-blue">{{ $log->event }}</span></td>
                                <td>
                                    <span class="cell-title">{{ $log->user?->name ?? 'System' }}</span>
                                    @if ($log->user)
                                        <small>{{ $log->user->email }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($log->auditable_type)
                                        <span class="cell-title">{{ class_basename($log->auditable_type) }}</span>
                                        @if ($log->auditable_id)
                                            <small>#{{ $log->auditable_id }}</small>
                                        @endif
                                    @else
                                        <span class="muted-small">—</span>
                                    @endif
                                </td>
                                <td class="numeric">{{ $log->ip_address ?? '—' }}</td>
                                <td class="row-actions">
                                    <button type="button" class="button button-ghost button-small" wire:click="openDetail({{ $log->id }})">
                                        <x-icon name="eye" :size="13" />
                                        View
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pagination-wrapper">
                {{ $logs->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showDetail" close="closeDetail" title="Audit entry" description="Redacted values are shown where sensitive fields were involved." size="wide">
        @if ($viewing)
            <div class="meta-grid" style="margin-bottom: 14px;">
                <div class="meta-card">
                    <small>Event</small>
                    <strong>{{ $viewing->event }}</strong>
                </div>
                <div class="meta-card">
                    <small>When</small>
                    <strong>{{ $viewing->created_at?->format('j M Y, H:i:s') }}</strong>
                </div>
                <div class="meta-card">
                    <small>Actor</small>
                    <strong>{{ $viewing->user?->name ?? 'System' }}</strong>
                    <span>{{ $viewing->user?->email ?? 'Automated action' }}</span>
                </div>
                <div class="meta-card">
                    <small>IP address</small>
                    <strong>{{ $viewing->ip_address ?? 'Not recorded' }}</strong>
                </div>
            </div>

            <div class="form-section">
                <h3 class="form-section-title">Object</h3>
                <p class="muted-small" style="margin:0;">
                    {{ $viewing->auditable_type ? class_basename($viewing->auditable_type).' #'.$viewing->auditable_id : 'No object associated with this event.' }}
                </p>
            </div>

            <div class="form-section">
                <h3 class="form-section-title">Changes</h3>
                @if ($viewing->old_values || $viewing->new_values)
                    <div class="table-wrap" style="border:1px solid var(--line); border-radius:8px;">
                        <table class="data-table" data-no-normalize>
                            <thead><tr><th>Field</th><th>Old value</th><th>New value</th></tr></thead>
                            <tbody>
                                @php
                                    $old = $viewing->old_values ?? [];
                                    $new = $viewing->new_values ?? [];
                                    $keys = collect(array_keys($old))->merge(array_keys($new))->unique();
                                @endphp
                                @foreach ($keys as $key)
                                    <tr>
                                        <td><span class="cell-title">{{ $key }}</span></td>
                                        <td class="mobile-show"><span class="mobile-label">Old value</span><code style="font-size: 10px;">{{ is_scalar($old[$key] ?? null) ? ($old[$key] ?? '—') : json_encode($old[$key] ?? null) }}</code></td>
                                        <td class="mobile-show"><span class="mobile-label">New value</span><code style="font-size: 10px;">{{ is_scalar($new[$key] ?? null) ? ($new[$key] ?? '—') : json_encode($new[$key] ?? null) }}</code></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="muted-small">No structured values were recorded for this entry.</p>
                @endif
            </div>

            @if ($viewing->metadata)
                <div class="form-section">
                    <h3 class="form-section-title">Metadata</h3>
                    <pre style="margin:0; padding:10px; background:var(--surface-muted); border-radius:7px; font-size:10px; overflow:auto;">{{ json_encode($viewing->metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                </div>
            @endif

            @if ($viewing->user_agent)
                <p class="muted-small" style="margin-top: 12px;">User agent: {{ $viewing->user_agent }}</p>
            @endif
        @endif

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeDetail">Close</button>
        </x-slot:footer>
    </x-modal>
</div>
