<div>
    <x-page-header
        eyebrow="Outreach"
        title="Campaigns"
        description="Plan, launch and monitor structured email outreach. Every campaign keeps its own audience, sending window and repeat email sequence."
    >
        <x-slot:actions>
            @can('campaigns.create')
                <a href="{{ route('campaigns.create') }}" class="button button-primary">
                    <x-icon name="plus" :size="14" />
                    New campaign
                </a>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search campaigns…" aria-label="Search campaigns">
                </label>
                <select class="filter-select" wire:model.live="status" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <select class="filter-select" wire:model.live="account" aria-label="Filter by sending account">
                    <option value="">All accounts</option>
                    @foreach ($accounts as $emailAccount)
                        <option value="{{ $emailAccount->id }}">{{ $emailAccount->name }}</option>
                    @endforeach
                </select>
                @if ($search !== '' || $status !== '' || $account !== '')
                    <button type="button" class="button button-ghost button-small" wire:click="clearFilters">
                        <x-icon name="x" :size="12" />
                        Clear
                    </button>
                @endif
            </div>
            <div class="table-toolbar-right">
                <span class="counter">Showing <strong>{{ $campaigns->total() }}</strong> {{ Str::plural('campaign', $campaigns->total()) }}</span>
            </div>
        </div>

        @if ($campaigns->isEmpty())
            <x-empty-state
                icon="campaigns"
                title="{{ $search !== '' || $status !== '' || $account !== '' ? 'No campaigns match those filters' : 'No campaigns yet' }}"
                description="{{ $search !== '' || $status !== '' || $account !== '' ? 'Try a different search term or clear the filters to see all campaigns.' : 'Start with a single, well-defined audience and message. You can add recipients and launch when the details are ready.' }}"
            >
                @can('campaigns.create')
                    <a href="{{ route('campaigns.create') }}" class="button button-primary button-small">
                        <x-icon name="plus" :size="13" />
                        Create a campaign
                    </a>
                @endcan
            </x-empty-state>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="row-number-header">#</th>
                            <th>Campaign</th>
                            <th>Status</th>
                            <th>Sending account</th>
                            <th class="numeric">Audience</th>
                            <th>Progress</th>
                            <th class="numeric">Replies</th>
                            <th>Updated</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($campaigns as $campaign)
                            <tr wire:key="campaign-{{ $campaign->id }}">
                                <td class="row-number-cell">{{ $loop->iteration }}</td>
                                <td>
                                    <a href="{{ route('campaigns.show', $campaign) }}" class="cell-title record-link">{{ $campaign->name }}</a>
                                    <small class="cell-truncate" style="max-width: 260px;">{{ $campaign->subject }}</small>
                                </td>
                                <td><x-status-pill :tone="$campaign->statusTone()" :label="$campaign->statusLabel()" /></td>
                                <td>
                                    <span class="cell-title">{{ $campaign->emailAccount?->name ?? 'Not set' }}</span>
                                    <small>{{ $campaign->emailAccount?->email }}</small>
                                </td>
                                <td class="numeric">
                                    <span class="text-strong">{{ number_format($campaign->recipients_count) }}</span>
                                    @if ($campaign->pending_count > 0)
                                        <small>{{ number_format($campaign->pending_count) }} pending</small>
                                    @endif
                                </td>
                                <td>
                                    <span class="mobile-label">Progress</span>
                                    <div class="progress"><span style="width: {{ $campaign->progressPercentage() }}%"></span></div>
                                    <small>{{ number_format($campaign->sent_count) }} sent · {{ $campaign->progressPercentage() }}%</small>
                                </td>
                                <td class="numeric">
                                    <span class="mobile-label">Replies</span>
                                    <span class="text-strong">{{ number_format($campaign->responded_count) }}</span>
                                    <small>{{ $campaign->responseRate() }}% rate</small>
                                </td>
                                <td class="numeric">{{ $campaign->updated_at?->diffForHumans(short: true) }}</td>
                                <td class="row-actions">
                                    <div class="action-group" style="justify-content: flex-end;">
                                        <a href="{{ route('campaigns.show', $campaign) }}" class="button button-ghost button-small button-icon" aria-label="View {{ $campaign->name }}">
                                            <x-icon name="eye" :size="14" />
                                        </a>
                                        @can('update', $campaign)
                                            <a href="{{ route('campaigns.edit', $campaign) }}" class="button button-ghost button-small button-icon" aria-label="Edit {{ $campaign->name }}">
                                                <x-icon name="edit" :size="14" />
                                            </a>
                                        @endcan
                                        @can('delete', $campaign)
                                            <x-confirm-button
                                                action="delete"
                                                :params="$campaign->id"
                                                title="Delete this campaign?"
                                                message="The campaign, its recipient list and any pending repeat emails will be permanently deleted. Sent messages and contact history are kept."
                                                confirm-label="Delete campaign"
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
                {{ $campaigns->links() }}
            </div>
        @endif
    </x-panel>
</div>
