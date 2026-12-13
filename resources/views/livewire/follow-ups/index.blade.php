<div>
    <x-page-header
        eyebrow="Outreach"
        title="Repeat emails"
        description="Sequences that send a similar email until someone replies. Repeat emails stop automatically when a contact responds to the campaign."
    >
        <x-slot:actions>
            @can('followups.dispatch')
                <button type="button" class="button button-secondary" wire:click="dispatchDue" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="dispatchDue" class="inline">
                        <x-icon name="play" :size="14" />
                        Dispatch due ({{ number_format($dueCount) }})
                    </span>
                    <span wire:loading wire:target="dispatchDue" class="inline">
                        <span class="spinner"></span>
                        Dispatching…
                    </span>
                </button>
            @endcan
            @can('followups.manage')
                <button type="button" class="button button-primary" wire:click="openCreate">
                    <x-icon name="plus" :size="14" />
                    New rule
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="tabs" style="margin-bottom: 16px;">
        <button type="button" class="tab {{ $tab === 'rules' ? 'is-active' : '' }}" wire:click="setTab('rules')">
            Rules
            <span class="tab-count">{{ $rules->count() }}</span>
        </button>
        <button type="button" class="tab {{ $tab === 'scheduled' ? 'is-active' : '' }}" wire:click="setTab('scheduled')">
            Scheduled repeat emails
            <span class="tab-count">{{ $dueCount }}</span>
        </button>
    </div>

    @if ($tab === 'rules')
        <div class="table-toolbar panel" style="border-radius: var(--radius-panel); margin-bottom: 14px;">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search rules…" aria-label="Search repeat email rules">
                </label>
            </div>
            <div class="table-toolbar-right">
                <span class="counter">{{ $rules->count() }} {{ Str::plural('rule', $rules->count()) }}</span>
            </div>
        </div>

        @if ($rules->isEmpty())
            <x-panel>
                <x-empty-state icon="repeat" title="No repeat email rules yet" description="A rule defines the delay and message for each repeat email. Create one, then select it on a campaign.">
                    @can('followups.manage')
                        <button type="button" class="button button-primary button-small" wire:click="openCreate">Create a rule</button>
                    @endcan
                </x-empty-state>
            </x-panel>
        @else
            <div class="grid-two">
                @foreach ($rules as $rule)
                    <x-panel wire:key="rule-{{ $rule->id }}" flush>
                        <div style="padding: 16px 18px 12px;">
                            <div class="inline" style="justify-content: space-between; width: 100%; align-items: flex-start;">
                                <div style="min-width: 0;">
                                    <div class="inline" style="gap: 7px; flex-wrap: wrap;">
                                        <h2 style="margin:0; font-size: 13px; font-weight: 650; color: var(--ink);">{{ $rule->name }}</h2>
                                        @if ($rule->is_default)
                                            <span class="badge badge-blue">Default</span>
                                        @endif
                                        <x-status-pill tone="{{ $rule->is_active ? 'success' : 'muted' }}" :label="$rule->is_active ? 'Active' : 'Inactive'" />
                                    </div>
                                    @if ($rule->description)
                                        <p class="muted-small" style="margin: 4px 0 0;">{{ $rule->description }}</p>
                                    @endif
                                </div>
                                @can('followups.manage')
                                    <div class="action-group">
                                        @if (! $rule->is_default && $rule->is_active)
                                            <button type="button" class="button button-ghost button-small" wire:click="makeDefault({{ $rule->id }})">Make default</button>
                                        @endif
                                        <button type="button" class="button button-ghost button-small button-icon" wire:click="openEdit({{ $rule->id }})" aria-label="Edit {{ $rule->name }}">
                                            <x-icon name="edit" :size="14" />
                                        </button>
                                        @can('delete', $rule)
                                            <x-confirm-button
                                                action="delete"
                                                :params="$rule->id"
                                                title="Delete this repeat email rule?"
                                                message="Rules used by campaigns or set as default cannot be deleted. You can edit or deactivate them instead."
                                                confirm-label="Delete rule"
                                                icon="trash"
                                                class="button button-ghost button-small button-icon"
                                            >
                                                <span class="sr-only">Delete</span>
                                            </x-confirm-button>
                                        @endcan
                                    </div>
                                @endcan
                            </div>

                            <div class="meta-grid" style="margin-top: 12px;">
                                <div class="meta-card">
                                    <small>Steps</small>
                                    <strong>{{ $rule->steps->count() }} · max {{ $rule->max_follow_ups }}</strong>
                                </div>
                                <div class="meta-card">
                                    <small>Window</small>
                                    <strong>{{ $rule->sending_window_start }}–{{ $rule->sending_window_end }}</strong>
                                </div>
                                <div class="meta-card">
                                    <small>Working days</small>
                                    <strong>{{ $rule->use_working_days ? 'Weekdays only' : 'Any day' }}</strong>
                                </div>
                                <div class="meta-card">
                                    <small>Campaigns</small>
                                    <strong>{{ $rule->campaigns_count }}</strong>
                                </div>
                            </div>
                        </div>

                        <div class="table-wrap" style="border-top: 1px solid var(--line);">
                            <table class="data-table" style="font-size: 10px;" data-no-normalize>
                                <thead>
                                    <tr><th>Step</th><th>Template</th><th>Delay</th></tr>
                                </thead>
                                <tbody>
                                    @forelse ($rule->steps as $step)
                                        <tr>
                                            <td><span class="badge">{{ $step->sequence }}</span></td>
                                            <td class="cell-truncate mobile-show" style="max-width: 230px;">
                                                <span class="mobile-label">Template</span>
                                                {{ $step->template?->name ?? 'Same as campaign' }}
                                            </td>
                                            <td class="numeric mobile-show">
                                                <span class="mobile-label">Delay</span>
                                                {{ $step->delay_days }} {{ Str::plural('day', $step->delay_days) }} after previous step
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="muted-small">No steps configured. This rule cannot schedule repeat emails.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </x-panel>
                @endforeach
            </div>
        @endif
    @else
        <x-panel flush>
            <div class="table-toolbar">
                <div class="table-toolbar-left">
                    <label class="table-search">
                        <x-icon name="search" :size="14" />
                        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search contact or campaign…" aria-label="Search scheduled repeat emails">
                    </label>
                    <select class="filter-select" wire:model.live="status" aria-label="Filter scheduled repeat emails by status">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="table-toolbar-right">
                    <span class="counter"><strong>{{ $scheduled->total() }}</strong> scheduled repeat emails</span>
                </div>
            </div>

            @if ($scheduled->isEmpty())
                <x-empty-state icon="clock" title="No scheduled repeat emails" description="Once an initial campaign email is sent successfully, its repeat email steps appear here." />
            @else
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="row-number-header">#</th>
                                <th>Contact</th>
                                <th>Scheduled for</th>
                                <th>Status</th>
                                <th>Campaign</th>
                                <th>Step</th>
                                <th class="row-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($scheduled as $followUp)
                                <tr wire:key="scheduled-{{ $followUp->id }}">
                                    <td class="row-number-cell">{{ $loop->iteration }}</td>
                                    <td>
                                        <span class="cell-title">{{ $followUp->contact?->full_name ?? 'Deleted contact' }}</span>
                                        <small>{{ $followUp->contact?->email }}</small>
                                    </td>
                                    <td class="numeric mobile-show">
                                        <span class="mobile-label">Scheduled</span>
                                        {{ $followUp->scheduled_for?->format('j M Y, H:i') }}
                                        <small>{{ $followUp->timezone }}</small>
                                    </td>
                                    <td class="mobile-show">
                                        <x-status-pill
                                            :tone="match($followUp->status) {
                                                'sent' => 'success',
                                                'queued' => 'info',
                                                'failed' => 'danger',
                                                'cancelled' => 'muted',
                                                default => 'neutral',
                                            }"
                                            :label="str($followUp->status)->title()"
                                        />
                                        @if ($followUp->reason)
                                            <small>{{ str($followUp->reason)->replace('_', ' ') }}</small>
                                        @endif
                                    </td>
                                    <td class="mobile-show cell-truncate" style="max-width: 200px;">{{ $followUp->campaign?->name ?? 'Deleted campaign' }}</td>
                                    <td>
                                        <span class="badge">{{ $followUp->sequence }}</span>
                                        <small>{{ $followUp->step?->template?->name ?? 'Same as campaign' }}</small>
                                    </td>
                                    <td class="row-actions">
                                        @can('followups.manage')
                                            @if (in_array($followUp->status, ['pending', 'queued'], true))
                                                <x-confirm-button
                                                    action="cancelScheduled"
                                                    :params="$followUp->id"
                                                    title="Cancel this scheduled repeat email?"
                                                    message="This step will not be sent. Other scheduled steps for the contact are not affected."
                                                    confirm-label="Cancel repeat email"
                                                    icon="x"
                                                    class="button button-ghost button-small"
                                                >
                                                    Cancel
                                                </x-confirm-button>
                                            @else
                                                <span class="muted-small">—</span>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="pagination-wrapper">
                    {{ $scheduled->links() }}
                </div>
            @endif
        </x-panel>
    @endif

    <x-modal
        :show="$showForm"
        close="closeForm"
        :title="$editing ? 'Edit repeat email rule' : 'New repeat email rule'"
        description="Steps run in order. Each delay is counted from the previous successful send."
        size="wide"
    >
        <div class="form-grid">
            <x-field label="Rule name" name="name" required>
                <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name" placeholder="e.g. Standard three-step repeat">
            </x-field>
            <x-field label="Maximum repeat emails" name="max_follow_ups" required hint="Capped by the global maximum of {{ $globalMax }}.">
                <input type="number" min="1" max="{{ $globalMax }}" class="form-control @error('max_follow_ups') is-invalid @enderror" wire:model="max_follow_ups">
            </x-field>
            <x-field label="Description" name="description" class="field-full" optional>
                <input type="text" class="form-control" wire:model="description">
            </x-field>
            <x-field label="Window starts" name="sending_window_start" required>
                <input type="time" class="form-control @error('sending_window_start') is-invalid @enderror" wire:model="sending_window_start">
            </x-field>
            <x-field label="Window ends" name="sending_window_end" required>
                <input type="time" class="form-control @error('sending_window_end') is-invalid @enderror" wire:model="sending_window_end">
            </x-field>
            <x-field label="Timezone" name="timezone" class="field-full" required>
                <select class="form-select" wire:model="timezone">
                    @foreach (timezone_identifiers_list() as $zone)
                        <option value="{{ $zone }}">{{ $zone }}</option>
                    @endforeach
                </select>
            </x-field>
            <label class="form-check">
                <input type="checkbox" wire:model="is_active">
                <span class="form-check-copy"><strong>Active</strong><small>Available to new campaigns.</small></span>
            </label>
            <label class="form-check">
                <input type="checkbox" wire:model="is_default">
                <span class="form-check-copy"><strong>Default rule</strong><small>Preselected for new campaigns.</small></span>
            </label>
            <label class="form-check field-full">
                <input type="checkbox" wire:model="use_working_days">
                <span class="form-check-copy"><strong>Use working days</strong><small>Weekend dates move to the next Monday.</small></span>
            </label>
        </div>

        <div class="form-section">
            <div class="section-title">
                <h3>Repeat email steps</h3>
                <button type="button" class="button button-secondary button-small" wire:click="addStep" @disabled(count($steps) >= 10)>
                    <x-icon name="plus" :size="12" />
                    Add step
                </button>
            </div>

            @error('steps')
                <p class="field-error">{{ $message }}</p>
            @enderror

            <div class="stack" style="gap: 9px;">
                @foreach ($steps as $index => $step)
                    <div wire:key="step-row-{{ $index }}" class="repeat-step-row">
                        <div class="field">
                            <span class="field-label">Step</span>
                            <div class="form-control" style="display:flex;align-items:center;justify-content:center;font-weight:650;">{{ $index + 1 }}</div>
                        </div>
                        <x-field :label="'Delay (days)'" :name="'steps.'.$index.'.delay_days'" required>
                            <input type="number" min="1" max="60" class="form-control" wire:model="steps.{{ $index }}.delay_days">
                        </x-field>
                        <x-field label="Email content" :name="'steps.'.$index.'.email_template_id'" optional hint="Choose a template or reuse the campaign message.">
                            <select class="form-select" wire:model="steps.{{ $index }}.email_template_id">
                                <option value="">Same as campaign</option>
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}">{{ $template->name }} · {{ $template->typeLabel() }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        <button type="button" class="button button-ghost button-icon" wire:click="removeStep({{ $index }})" aria-label="Remove step {{ $index + 1 }}" @disabled(count($steps) === 1)>
                            <x-icon name="trash" :size="14" />
                        </button>
                    </div>
                    @error('steps.'.$index.'.delay_days')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                    @error('steps.'.$index.'.email_template_id')
                        <p class="field-error">{{ $message }}</p>
                    @enderror
                @endforeach
            </div>
        </div>

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeForm">Cancel</button>
            <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save" class="inline">
                    <x-icon name="check" :size="14" />
                    Save rule
                </span>
                <span wire:loading wire:target="save" class="inline">
                    <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                    Saving…
                </span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
