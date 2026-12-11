<div>
    <x-page-header
        eyebrow="Outreach"
        title="Organisations"
        description="Group contacts by the organisation they work for. Organisations power merge variables such as @{{ organisation }} and let you see relationship coverage at a glance."
    >
        <x-slot:actions>
            @can('organisations.manage')
                <button type="button" class="button button-primary" wire:click="openCreate">
                    <x-icon name="plus" :size="14" />
                    New organisation
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search organisations…" aria-label="Search organisations">
                </label>
            </div>
            <div class="table-toolbar-right">
                <span class="counter"><strong>{{ $organisations->total() }}</strong> {{ Str::plural('organisation', $organisations->total()) }}</span>
            </div>
        </div>

        @if ($organisations->isEmpty())
            <x-empty-state
                icon="building"
                :title="$search !== '' ? 'No organisations match that search' : 'No organisations yet'"
                :description="$search !== '' ? 'Try a different name, domain or industry.' : 'Add organisations so contacts can be grouped and emails can reference the organisation name.'"
            >
                @can('organisations.manage')
                    @if ($search === '')
                        <button type="button" class="button button-primary button-small" wire:click="openCreate">
                            <x-icon name="plus" :size="13" />
                            Add organisation
                        </button>
                    @endif
                @endcan
            </x-empty-state>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Organisation</th>
                            <th>Industry</th>
                            <th>Website</th>
                            <th class="numeric">Contacts</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($organisations as $organisation)
                            <tr wire:key="organisation-{{ $organisation->id }}">
                                <td>
                                    <span class="cell-title">{{ $organisation->name }}</span>
                                    <small>{{ $organisation->domain ?? 'No domain recorded' }}</small>
                                </td>
                                <td>{{ $organisation->industry ?? '—' }}</td>
                                <td>
                                    @if ($organisation->website)
                                        <a href="{{ $organisation->website }}" target="_blank" rel="noopener noreferrer" class="record-link">{{ $organisation->website }}</a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="numeric">
                                    <a href="{{ route('contacts.index', ['organisation' => $organisation->id]) }}" class="record-link">{{ number_format($organisation->contacts_count) }}</a>
                                </td>
                                <td class="row-actions">
                                    <div class="action-group" style="justify-content: flex-end;">
                                        @can('organisations.manage')
                                            <button type="button" class="button button-ghost button-small button-icon" wire:click="openEdit({{ $organisation->id }})" aria-label="Edit {{ $organisation->name }}">
                                                <x-icon name="edit" :size="14" />
                                            </button>
                                            @can('delete', $organisation)
                                                <x-confirm-button
                                                    action="delete"
                                                    :params="$organisation->id"
                                                    title="Delete this organisation?"
                                                    message="Only organisations without contacts can be deleted. Reassign or remove the contacts first."
                                                    confirm-label="Delete organisation"
                                                    icon="trash"
                                                    class="button button-ghost button-small button-icon"
                                                >
                                                    <span class="sr-only">Delete</span>
                                                </x-confirm-button>
                                            @endcan
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pagination-wrapper">
                <span>{{ $organisations->firstItem() }}–{{ $organisations->lastItem() }} of {{ $organisations->total() }}</span>
                {{ $organisations->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal
        :show="$showForm"
        close="closeForm"
        :title="$editing ? 'Edit organisation' : 'New organisation'"
        description="Organisation details are used in merge variables and reporting."
    >
        <div class="form-grid">
            <x-field label="Name" name="name" class="field-full" required>
                <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name" placeholder="e.g. Malawi Telecommunications Limited">
            </x-field>
            <x-field label="Domain" name="domain" optional hint="Email domain, used to help group contacts.">
                <input type="text" class="form-control @error('domain') is-invalid @enderror" wire:model="domain" placeholder="example.com">
            </x-field>
            <x-field label="Industry" name="industry" optional>
                <input type="text" class="form-control @error('industry') is-invalid @enderror" wire:model="industry" placeholder="e.g. Telecommunications">
            </x-field>
            <x-field label="Website" name="website" class="field-full" optional>
                <input type="url" class="form-control @error('website') is-invalid @enderror" wire:model="website" placeholder="https://example.com">
            </x-field>
            <x-field label="Notes" name="notes" class="field-full" optional>
                <textarea rows="3" class="form-textarea" wire:model="notes"></textarea>
            </x-field>
        </div>

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeForm">Cancel</button>
            <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save" class="inline">
                    <x-icon name="check" :size="14" />
                    {{ $editing ? 'Save changes' : 'Create organisation' }}
                </span>
                <span wire:loading wire:target="save" class="inline">
                    <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                    Saving…
                </span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
