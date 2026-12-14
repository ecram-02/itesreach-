<div>
    <x-page-header
        eyebrow="Outreach"
        title="Contacts"
        description="The companies your team is building relationships with. Suppressed, bounced and unsubscribed contacts remain visible but are excluded from outreach."
    >
        <x-slot:actions>
            @can('contacts.import')
                <button type="button" class="button button-secondary" wire:click="openImport">
                    <x-icon name="upload" :size="14" />
                    Import companies
                </button>
            @endcan
            @can('contacts.export')
                <button type="button" class="button button-secondary" wire:click="export" wire:loading.attr="disabled">
                    <x-icon name="download" :size="14" />
                    Export
                </button>
            @endcan
            @can('contacts.create')
                <a href="{{ route('contacts.create') }}" class="button button-primary">
                    <x-icon name="plus" :size="14" />
                    New company
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search company, email or position…" aria-label="Search contacts">
                </label>
                <select class="filter-select" wire:model.live="status" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <select class="filter-select" wire:model.live="category" aria-label="Filter by category">
                    <option value="">All categories</option>
                    @foreach ($categories as $item)
                        <option value="{{ $item }}">{{ $item }}</option>
                    @endforeach
                </select>
                <select class="filter-select" wire:model.live="officer" aria-label="Filter by assigned officer">
                    <option value="">All officers</option>
                    @foreach ($officers as $item)
                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
                @if ($hasFilters)
                    <button type="button" class="button button-ghost button-small" wire:click="clearFilters">
                        <x-icon name="x" :size="12" />
                        Clear
                    </button>
                @endif
            </div>
            <div class="table-toolbar-right">
                <span class="counter">Showing <strong>{{ $contacts->total() }}</strong> {{ Str::plural('company', $contacts->total()) }}</span>
            </div>
        </div>

        @if ($contacts->isEmpty())
            <x-empty-state
                icon="users"
                :title="$hasFilters ? 'No companies match those filters' : 'No companies yet'"
                :description="$hasFilters ? 'Try a different search or clear the filters to see everyone.' : 'Add company contacts individually or import a CSV. Campaigns draw their audience from this shared contact database.'"
            >
                @if ($hasFilters)
                    <button type="button" class="button button-secondary button-small" wire:click="clearFilters">Clear filters</button>
                @elseif (auth()->user()->can('contacts.create'))
                    <a href="{{ route('contacts.create') }}" class="button button-primary button-small">
                        <x-icon name="plus" :size="13" />
                        Add the first company
                    </a>
                @endif
            </x-empty-state>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="row-number-header">#</th>
                            <th>Company</th>
                            <th>Status</th>
                            <th>Category</th>
                            <th>Assigned to</th>
                            <th>Campaigns</th>
                            <th>Last contacted</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contacts as $contact)
                            <tr wire:key="contact-{{ $contact->id }}">
                                <td class="row-number-cell">{{ $loop->iteration }}</td>
                                <td>
                                    <div class="record-identity">
                                        <span class="avatar">{{ $contact->initials() }}</span>
                                        <span class="record-identity-copy">
                                            <a href="{{ route('contacts.show', $contact) }}" class="cell-title record-link">{{ $contact->full_name }}</a>
                                            <small>
                                                {{ $contact->email }}
                                                @if ($contact->position)
                                                    · {{ $contact->position }}
                                                @endif
                                            </small>
                                        </span>
                                    </div>
                                </td>
                                <td><x-status-pill :tone="$contact->statusTone()" :label="$contact->statusLabel()" /></td>
                                <td>{{ $contact->category ?? '—' }}</td>
                                <td>{{ $contact->assignedOfficer?->name ?? 'Unassigned' }}</td>
                                <td>
                                    @if ($contact->campaigns->isEmpty())
                                        <span class="muted-small">—</span>
                                    @else
                                        @foreach ($contact->campaigns as $campaign)
                                            <a href="{{ route('campaigns.show', $campaign) }}" class="record-link" style="display: block;" title="{{ $campaign->name }}">{{ $campaign->name }}</a>
                                        @endforeach
                                    @endif
                                </td>
                                <td class="numeric">{{ $contact->last_contacted_at?->diffForHumans(short: true) ?? 'Never' }}</td>
                                <td class="row-actions">
                                    <div class="action-group" style="justify-content: flex-end;">
                                        <a href="{{ route('contacts.show', $contact) }}" class="button button-ghost button-small button-icon" aria-label="View {{ $contact->full_name }}">
                                            <x-icon name="eye" :size="14" />
                                        </a>
                                        @can('update', $contact)
                                            <a href="{{ route('contacts.edit', $contact) }}" class="button button-ghost button-small button-icon" aria-label="Edit {{ $contact->full_name }}">
                                                <x-icon name="edit" :size="14" />
                                            </a>
                                        @endcan
                                        @can('delete', $contact)
                                            <x-confirm-button
                                                action="delete"
                                                :params="$contact->id"
                                                title="Delete this company?"
                                                message="The company will be removed from the active contact list. Historical campaign messages are kept, but the company cannot be emailed again through this record."
                                                confirm-label="Delete company"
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
                {{ $contacts->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showImport" close="closeImport" title="Import company contacts" description="Download the simple template, fill in one company per row, then upload it here." size="wide">
        @if (empty($importSummary))
            <div class="stack">
                <div class="alert alert-info">
                    <x-icon name="download" :size="15" />
                    <div>
                        <strong>Use the simple template.</strong>
                        Company name and Email are both required. That is all you need to import your contacts.
                        <div style="margin-top: 8px;">
                            <button type="button" class="button button-secondary button-small" wire:click="downloadTemplate">
                                <x-icon name="download" :size="13" />
                                Download template
                            </button>
                        </div>
                    </div>
                </div>

                <x-field label="Category name" name="importCategory" required hint="Choose where these contacts are grouped.">
                    <input type="text" list="contact-category-options" class="form-control @error('importCategory') is-invalid @enderror" wire:model="importCategory" placeholder="e.g. Schools – Blantyre">
                    <datalist id="contact-category-options">
                        @foreach ($categories as $item)
                            <option value="{{ $item }}"></option>
                        @endforeach
                    </datalist>
                </x-field>

                <x-field label="Completed template" name="importFile" required hint="Upload the CSV file after filling in your company names and emails.">
                    <input type="file" accept=".csv,text/csv" class="form-control" wire:model="importFile">
                </x-field>
                <div wire:loading wire:target="importFile" class="muted-small">Uploading file…</div>
                @error('importFile')
                    <p class="field-error">{{ $message }}</p>
                @enderror
                <p class="muted-small" style="margin: 0;">Up to 5,000 contacts per file. Suppressed addresses are skipped automatically.</p>
            </div>
        @else
            <p class="muted-small" style="margin: 0 0 12px;">Imported into category <strong>{{ $importCategory }}</strong>.</p>
            <div class="stat-grid stat-grid-compact" style="margin-bottom: 14px;">
                <x-stat-card label="Created" :value="number_format($importSummary['created'])" icon="plus" tone="teal" />
                <x-stat-card label="Updated" :value="number_format($importSummary['updated'])" icon="edit" tone="blue" />
                <x-stat-card label="Skipped" :value="number_format($importSummary['skipped'])" icon="x" tone="orange" />
            </div>
            @if (! empty($importSummary['errors']))
                <div class="alert alert-warning" style="max-height: 220px; overflow:auto; display:block;">
                    <strong>Rows needing attention</strong>
                    <ul style="margin: 8px 0 0; padding-left: 18px;">
                        @foreach (array_slice($importSummary['errors'], 0, 50) as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    @if (count($importSummary['errors']) > 50)
                        <p class="muted-small">Showing the first 50 issues.</p>
                    @endif
                </div>
            @endif
        @endif

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeImport">{{ empty($importSummary) ? 'Cancel' : 'Close' }}</button>
            @if (empty($importSummary))
                <button type="button" class="button button-primary" wire:click="import" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="import" class="inline">
                        <x-icon name="upload" :size="14" />
                        Import companies
                    </span>
                    <span wire:loading wire:target="import" class="inline">
                        <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                        Importing…
                    </span>
                </button>
            @endif
        </x-slot:footer>
    </x-modal>
</div>
