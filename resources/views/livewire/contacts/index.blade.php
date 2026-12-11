<div>
    <x-page-header
        eyebrow="Outreach"
        title="Contacts"
        description="The people your team is building relationships with. Suppressed, bounced and unsubscribed contacts remain visible but are excluded from outreach."
    >
        <x-slot:actions>
            @can('contacts.import')
                <button type="button" class="button button-secondary" wire:click="openImport">
                    <x-icon name="upload" :size="14" />
                    Import CSV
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
                    New contact
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, email or organisation…" aria-label="Search contacts">
                </label>
                <select class="filter-select" wire:model.live="status" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <select class="filter-select" wire:model.live="organisation" aria-label="Filter by organisation">
                    <option value="">All organisations</option>
                    @foreach ($organisations as $org)
                        <option value="{{ $org->id }}">{{ $org->name }}</option>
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
                <span class="counter">Showing <strong>{{ $contacts->total() }}</strong> {{ Str::plural('contact', $contacts->total()) }}</span>
            </div>
        </div>

        @if ($contacts->isEmpty())
            <x-empty-state
                icon="users"
                :title="$hasFilters ? 'No contacts match those filters' : 'No contacts yet'"
                :description="$hasFilters ? 'Try a different search or clear the filters to see everyone.' : 'Add contacts individually or import a CSV. Campaigns draw their audience from this shared contact database.'"
            >
                @if ($hasFilters)
                    <button type="button" class="button button-secondary button-small" wire:click="clearFilters">Clear filters</button>
                @elseif (auth()->user()->can('contacts.create'))
                    <a href="{{ route('contacts.create') }}" class="button button-primary button-small">
                        <x-icon name="plus" :size="13" />
                        Add the first contact
                    </a>
                @endif
            </x-empty-state>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Contact</th>
                            <th>Organisation</th>
                            <th>Category</th>
                            <th>Status</th>
                            <th>Assigned to</th>
                            <th class="numeric">Campaigns</th>
                            <th>Last contacted</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contacts as $contact)
                            <tr wire:key="contact-{{ $contact->id }}">
                                <td>
                                    <div class="record-identity">
                                        <span class="avatar">{{ $contact->initials() }}</span>
                                        <span class="record-identity-copy">
                                            <a href="{{ route('contacts.show', $contact) }}" class="cell-title record-link">{{ $contact->full_name }}</a>
                                            <small>{{ $contact->email }}{{ $contact->position ? ' · '.$contact->position : '' }}</small>
                                        </span>
                                    </div>
                                </td>
                                <td>{{ $contact->organisation?->name ?? '—' }}</td>
                                <td>{{ $contact->category ?? '—' }}</td>
                                <td><x-status-pill :tone="$contact->statusTone()" :label="$contact->statusLabel()" /></td>
                                <td>{{ $contact->assignedOfficer?->name ?? 'Unassigned' }}</td>
                                <td class="numeric">{{ number_format($contact->campaign_contacts_count) }}</td>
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
                                                title="Delete this contact?"
                                                message="The contact will be removed from the active contact list. Historical campaign messages are kept, but the person cannot be emailed again through this record."
                                                confirm-label="Delete contact"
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
                <span>{{ $contacts->firstItem() }}–{{ $contacts->lastItem() }} of {{ $contacts->total() }}</span>
                {{ $contacts->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showImport" close="closeImport" title="Import contacts" description="Choose the category for this file, then upload a CSV with a header row. Every valid contact is added to that category." size="wide">
        @if (empty($importSummary))
            <div class="stack">
                <x-field label="Category name" name="importCategory" required hint="Create a new category or choose an existing one. All contacts in this file will be grouped here.">
                    <input type="text" list="contact-category-options" class="form-control @error('importCategory') is-invalid @enderror" wire:model="importCategory" placeholder="e.g. Schools – Blantyre">
                    <datalist id="contact-category-options">
                        @foreach ($categories as $item)
                            <option value="{{ $item }}"></option>
                        @endforeach
                    </datalist>
                </x-field>
                <div class="alert alert-info">
                    <x-icon name="info" :size="15" />
                    <div>
                        <strong>Required columns:</strong> <code>first_name</code>, <code>email</code>.
                        Optional: <code>last_name</code>, <code>organisation</code>, <code>position</code>, <code>phone</code>, <code>country</code>, <code>notes</code>.
                        Any <code>category</code> column in the file is replaced by the category above.
                    </div>
                </div>
                <div class="form-note">
                    <x-icon name="shield" :size="14" />
                    <span>Suppressed addresses are skipped. Up to 5,000 rows per file. Invalid rows are reported without stopping valid rows.</span>
                </div>
                <x-field label="CSV file" name="importFile" required>
                    <input type="file" accept=".csv,text/csv" class="form-control" wire:model="importFile">
                </x-field>
                <div wire:loading wire:target="importFile" class="muted-small">Uploading file…</div>
                @error('importFile')
                    <p class="field-error">{{ $message }}</p>
                @enderror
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
                        Import contacts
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
