<div>
    <x-page-header
        eyebrow="Compliance"
        title="Suppression list"
        description="Addresses that must never receive outreach. Unsubscribes, hard bounces and complaints are added automatically; administrators can add or review entries here."
    >
        <x-slot:actions>
            @can('suppressions.manage')
                <button type="button" class="button button-primary" wire:click="openCreate">
                    <x-icon name="plus" :size="14" />
                    Add address
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="alert alert-info" style="margin-bottom: 18px;">
        <x-icon name="shield" :size="15" />
        <div>
            <strong>Suppression is global.</strong>
            An address on this list is excluded from every campaign and every repeat email. Removing an entry restores eligibility for future outreach, so only do it when there is a legitimate reason.
        </div>
    </div>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search by email or note…" aria-label="Search suppression list">
                </label>
                <select class="filter-select" wire:model.live="reason" aria-label="Filter by suppression reason">
                    <option value="">All reasons</option>
                    @foreach ($reasons as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="table-toolbar-right">
                <span class="counter"><strong>{{ $suppressions->total() }}</strong> suppressed {{ Str::plural('address', $suppressions->total()) }}</span>
            </div>
        </div>

        @if ($suppressions->isEmpty())
            <x-empty-state
                icon="shield"
                title="{{ $search !== '' || $reason !== '' ? 'No suppressed addresses match' : 'The suppression list is empty' }}"
                description="{{ $search !== '' || $reason !== '' ? 'Try another search term or reason.' : 'Unsubscribes and hard bounces will be added here automatically once campaigns are sending.' }}"
            />
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="row-number-header">#</th>
                            <th>Email</th>
                            <th>Reason</th>
                            <th>Contact</th>
                            <th>Added by</th>
                            <th>Added</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($suppressions as $suppression)
                            <tr wire:key="suppression-{{ $suppression->id }}">
                                <td class="row-number-cell">{{ $loop->iteration }}</td>
                                <td><span class="cell-title">{{ $suppression->email }}</span></td>
                                <td>
                                    <x-status-pill :tone="in_array($suppression->reason, ['bounced', 'complaint'], true) ? 'danger' : 'muted'" :label="$reasons[$suppression->reason] ?? $suppression->reasonLabel()" />
                                    @if ($suppression->source)
                                        <small>{{ str($suppression->source)->replace('_', ' ') }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($suppression->contact)
                                        <a href="{{ route('contacts.show', $suppression->contact) }}" class="record-link">{{ $suppression->contact->full_name }}</a>
                                    @else
                                        <span class="muted-small">No contact record</span>
                                    @endif
                                </td>
                                <td>{{ $suppression->creator?->name ?? 'Automation' }}</td>
                                <td class="numeric">{{ $suppression->created_at?->format('j M Y') }}</td>
                                <td class="row-actions">
                                    @can('suppressions.manage')
                                        <x-confirm-button
                                            action="delete"
                                            :params="$suppression->id"
                                            title="Remove this suppression?"
                                            message="This address will become eligible for future campaigns and repeat emails. Only proceed if you have a legitimate basis to contact them."
                                            confirm-label="Remove suppression"
                                            icon="shield"
                                            class="button button-ghost button-small"
                                        >
                                            Remove
                                        </x-confirm-button>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pagination-wrapper">
                {{ $suppressions->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showForm" close="closeForm" title="Add suppressed address" description="Use this for do-not-contact requests, invalid addresses or complaints received outside the platform.">
        <div class="form-grid">
            <x-field label="Email address" name="email" class="field-full" required>
                <input type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email" placeholder="name@example.com">
            </x-field>
            <x-field label="Reason" name="newReason" required>
                <select class="form-select @error('newReason') is-invalid @enderror" wire:model="newReason">
                    @foreach ($reasons as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Notes" name="notes" class="field-full" optional>
                <textarea rows="2" class="form-textarea" wire:model="notes" placeholder="Where did this request come from?"></textarea>
            </x-field>
        </div>

        <div class="form-note section-spaced">
            <x-icon name="info" :size="14" />
            <span>If a matching contact exists, its status is updated and pending repeat emails are cancelled.</span>
        </div>

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeForm">Cancel</button>
            <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                <x-icon name="shield" :size="14" />
                Suppress address
            </button>
        </x-slot:footer>
    </x-modal>
</div>
