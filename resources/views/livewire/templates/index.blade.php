<div>
    <x-page-header
        eyebrow="Content"
        title="Email templates"
        description="Reusable initial and follow-up messages. Merge variables such as @{{ first_name }} and @{{ organisation }} are replaced per recipient at send time."
    >
        <x-slot:actions>
            @can('templates.create')
                <button type="button" class="button button-primary" wire:click="openCreate">
                    <x-icon name="plus" :size="14" />
                    New template
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search templates…" aria-label="Search templates">
                </label>
                <select class="filter-select" wire:model.live="type" aria-label="Filter by template type">
                    <option value="">All types</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="table-toolbar-right">
                <span class="counter"><strong>{{ $templates->total() }}</strong> {{ Str::plural('template', $templates->total()) }}</span>
            </div>
        </div>

        @if ($templates->isEmpty())
            <x-empty-state
                icon="template"
                :title="$search !== '' || $type !== '' ? 'No templates match' : 'No templates yet'"
                :description="$search !== '' || $type !== '' ? 'Try a different search or type.' : 'Create your first initial-email template, then add follow-up templates for the automation sequence.'"
            >
                @can('templates.create')
                    <button type="button" class="button button-primary button-small" wire:click="openCreate">New template</button>
                @endcan
            </x-empty-state>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Template</th>
                            <th>Type</th>
                            <th>Subject</th>
                            <th class="numeric">Used by</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($templates as $template)
                            <tr wire:key="template-{{ $template->id }}">
                                <td>
                                    <span class="cell-title">{{ $template->name }}</span>
                                    <small>{{ Str::limit(strip_tags((string) $template->body_html), 90) }}</small>
                                </td>
                                <td><span class="badge">{{ $template->typeLabel() }}</span></td>
                                <td class="cell-truncate" style="max-width: 260px;">{{ $template->subject }}</td>
                                <td class="numeric">{{ number_format($template->campaigns_count) }}</td>
                                <td><x-status-pill tone="{{ $template->is_active ? 'success' : 'muted' }}" :label="$template->is_active ? 'Active' : 'Inactive'" /></td>
                                <td class="numeric">{{ $template->updated_at?->diffForHumans(short: true) }}</td>
                                <td class="row-actions">
                                    <div class="action-group" style="justify-content: flex-end;">
                                        @can('update', $template)
                                            <button type="button" class="button button-ghost button-small" wire:click="toggleActive({{ $template->id }})">
                                                {{ $template->is_active ? 'Deactivate' : 'Activate' }}
                                            </button>
                                            <button type="button" class="button button-ghost button-small button-icon" wire:click="openEdit({{ $template->id }})" aria-label="Edit {{ $template->name }}">
                                                <x-icon name="edit" :size="14" />
                                            </button>
                                        @endcan
                                        @can('templates.create')
                                            <button type="button" class="button button-ghost button-small button-icon" wire:click="duplicate({{ $template->id }})" aria-label="Duplicate {{ $template->name }}">
                                                <x-icon name="copy" :size="14" />
                                            </button>
                                        @endcan
                                        @can('delete', $template)
                                            <x-confirm-button
                                                action="delete"
                                                :params="$template->id"
                                                title="Delete this template?"
                                                message="Templates used by campaigns cannot be deleted. Deactivate them instead to keep campaign history intact."
                                                confirm-label="Delete template"
                                                icon="trash"
                                                class="button button-ghost button-small button-icon"
                                            >
                                                <span class="sr-only">Delete</span>
                                            </x-confirm-button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pagination-wrapper">
                <span>{{ $templates->firstItem() }}–{{ $templates->lastItem() }} of {{ $templates->total() }}</span>
                {{ $templates->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal
        :show="$showForm"
        close="closeForm"
        :title="$editing ? 'Edit template' : 'New template'"
        description="Write in HTML. The footer and unsubscribe link are added automatically when sending."
        size="wide"
    >
        <div class="form-grid">
            <x-field label="Template name" name="name" required>
                <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name" placeholder="e.g. Partnership introduction">
            </x-field>
            <x-field label="Type" name="templateType" required>
                <select class="form-select" wire:model="templateType">
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Subject" name="subject" class="field-full" required>
                <input type="text" class="form-control @error('subject') is-invalid @enderror" wire:model="subject" placeholder="Subject line with merge variables">
            </x-field>
            <x-field label="HTML body" name="body_html" class="field-full" required hint="Use simple paragraphs. Merge variables are replaced per contact.">
                <textarea rows="8" class="form-textarea code @error('body_html') is-invalid @enderror" wire:model="body_html"></textarea>
            </x-field>
            <x-field label="Plain-text body" name="body_text" class="field-full" optional hint="Leave blank to derive text from the HTML.">
                <textarea rows="3" class="form-textarea" wire:model="body_text"></textarea>
            </x-field>
            <x-field label="Signature HTML" name="signature_html" class="field-full" optional hint="Appended after the body. Keep it short and professional.">
                <textarea rows="3" class="form-textarea code" wire:model="signature_html"></textarea>
            </x-field>
            <label class="form-check field-full">
                <input type="checkbox" wire:model="is_active">
                <span class="form-check-copy">
                    <strong>Active template</strong>
                    <small>Inactive templates are hidden from new campaigns.</small>
                </span>
            </label>
        </div>

        <div class="form-note section-spaced">
            <x-icon name="info" :size="14" />
            <span>Available variables: <code>@{{first_name}}</code>, <code>@{{last_name}}</code>, <code>@{{full_name}}</code>, <code>@{{email}}</code>, <code>@{{organisation}}</code>, <code>@{{position}}</code>, <code>@{{category}}</code>, <code>@{{country}}</code>, <code>@{{campaign_name}}</code>, <code>@{{assigned_officer}}</code>, <code>@{{unsubscribe_url}}</code>.</span>
        </div>

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeForm">Cancel</button>
            <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save" class="inline">
                    <x-icon name="check" :size="14" />
                    {{ $editing ? 'Save template' : 'Create template' }}
                </span>
                <span wire:loading wire:target="save" class="inline">
                    <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                    Saving…
                </span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
