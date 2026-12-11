@php
    $canManageRecipients = auth()->user()->can('manageRecipients', $campaign);
    $launchable = in_array($campaign->status, [\App\Models\Campaign::STATUS_DRAFT, \App\Models\Campaign::STATUS_READY], true);
    $running = in_array($campaign->status, [\App\Models\Campaign::STATUS_ACTIVE, \App\Models\Campaign::STATUS_SENDING], true);
    $paused = $campaign->status === \App\Models\Campaign::STATUS_PAUSED;
@endphp

<div>
    <x-page-header
        eyebrow="Outreach · Campaign"
        :title="$campaign->name"
        :description="$campaign->subject"
        :back="route('campaigns.index')"
        back-label="Back to campaigns"
    >
        <x-slot:actions>
            @can('update', $campaign)
                <a href="{{ route('campaigns.edit', $campaign) }}" class="button button-secondary">
                    <x-icon name="edit" :size="14" />
                    Edit
                </a>
            @endcan

            @if ($launchable)
                @can('update', $campaign)
                    @if ($campaign->status === \App\Models\Campaign::STATUS_DRAFT)
                        <button type="button" class="button button-secondary" wire:click="markReady" wire:loading.attr="disabled">
                            <x-icon name="check" :size="14" />
                            Mark ready
                        </button>
                    @endif
                @endcan

                @can('launch', $campaign)
                    @if ($stats['recipients'] > 0)
                        <x-confirm-button
                            action="launch"
                            title="Launch this campaign?"
                            message="The campaign will become active. Initial emails will be queued within the campaign sending window and follow-ups will run automatically unless the contact replies."
                            confirm-label="Launch campaign"
                            variant="teal"
                            icon="play"
                            class="button button-teal"
                        >
                            Launch campaign
                        </x-confirm-button>
                    @else
                        <button type="button" class="button button-teal" disabled title="Add at least one recipient before launching">
                            <x-icon name="play" :size="14" />
                            Launch campaign
                        </button>
                    @endif
                @endcan
            @endif

            @if ($running)
                @can('pause', $campaign)
                    <x-confirm-button
                        action="pause"
                        title="Pause this campaign?"
                        message="Queued emails will stop sending and pending follow-ups will not be dispatched until the campaign is resumed."
                        confirm-label="Pause campaign"
                        variant="warning"
                        icon="pause"
                        class="button button-secondary"
                    >
                        Pause
                    </x-confirm-button>
                @endcan
            @endif

            @if ($paused)
                @can('pause', $campaign)
                    <button type="button" class="button button-primary" wire:click="resume" wire:loading.attr="disabled">
                        <x-icon name="play" :size="14" />
                        Resume
                    </button>
                @endcan
            @endif

            @if ($running || $paused)
                @can('pause', $campaign)
                    <x-confirm-button
                        action="cancelCampaign"
                        title="Cancel this campaign?"
                        message="Sending stops immediately and all pending follow-ups for this campaign are cancelled. Sent messages and history are kept."
                        confirm-label="Cancel campaign"
                        variant="danger"
                        icon="stop"
                    >
                        Cancel
                    </x-confirm-button>
                @endcan
            @endif

            @can('delete', $campaign)
                <x-confirm-button
                    action="deleteCampaign"
                    title="Delete this draft?"
                    message="The campaign and its recipient list will be permanently deleted. This cannot be undone."
                    confirm-label="Delete campaign"
                    icon="trash"
                >
                    Delete
                </x-confirm-button>
            @endcan
        </x-slot:actions>

        <div class="detail-hero-chips" style="margin-top: 0;">
            <x-status-pill :tone="$campaign->statusTone()" :label="$campaign->statusLabel()" />
            <span class="badge">{{ $campaign->emailAccount?->name ?? 'No sending account' }}</span>
            <span class="badge">Owner · {{ $campaign->owner?->name ?? 'Unassigned' }}</span>
            @if ($campaign->start_date)
                <span class="badge">Starts {{ $campaign->start_date->format('j M Y') }}</span>
            @endif
            @if ($campaign->launched_at)
                <span class="badge badge-teal">Launched {{ $campaign->launched_at->format('j M Y') }}</span>
            @endif
        </div>
    </x-page-header>

    @if ($campaign->status === \App\Models\Campaign::STATUS_DRAFT && $stats['recipients'] === 0)
        <div class="alert alert-info">
            <x-icon name="info" :size="15" />
            <div>
                <strong>This campaign has no recipients yet.</strong>
                Add contacts to the audience, then mark it ready and launch when the message is approved.
            </div>
        </div>
    @endif

    <div class="stat-grid stat-grid-compact">
        <x-stat-card label="Audience" :value="number_format($stats['recipients'])" icon="users" tone="blue" caption="contacts in this campaign" />
        <x-stat-card label="Emails sent" :value="number_format($stats['sent'])" icon="send" tone="teal" :caption="'of '.number_format($stats['recipients']).' planned recipients'" />
        <x-stat-card label="Replies received" :value="number_format($stats['responses'])" icon="reply" tone="green" :caption="$stats['sent'] > 0 ? round(($stats['responses'] / max($stats['sent'], 1)) * 100, 1).'% response rate' : 'No sends yet'" />
        <x-stat-card label="Needs attention" :value="number_format($stats['failed'])" icon="alert-triangle" tone="red" :caption="$stats['pending_follow_ups'].' follow-ups scheduled'" />
    </div>

    <div class="content-grid">
        <div class="stack">
            <x-panel title="Audience" description="Contacts receiving this campaign. Recipients with sent email cannot be removed." flush>
                <x-slot:actions>
                    @if ($canManageRecipients)
                        <button type="button" class="button button-primary button-small" wire:click="openRecipients">
                            <x-icon name="plus" :size="13" />
                            Add recipients
                        </button>
                    @endif
                </x-slot:actions>

                <div class="table-toolbar">
                    <div class="table-toolbar-left">
                        <label class="table-search">
                            <x-icon name="search" :size="14" />
                            <input type="search" wire:model.live.debounce.300ms="recipientSearch" placeholder="Search the audience…" aria-label="Search campaign recipients">
                        </label>
                    </div>
                    <div class="table-toolbar-right">
                        <span class="counter"><strong>{{ $stats['recipients'] }}</strong> recipients</span>
                    </div>
                </div>

                @if ($recipients->isEmpty())
                    <x-empty-state
                        icon="users"
                        :title="$recipientSearch !== '' ? 'No recipients match your search' : 'No recipients added'"
                        :description="$recipientSearch !== '' ? 'Try a different name or email address.' : 'Add contacts from your database to build this campaign audience.'"
                    >
                        @if ($canManageRecipients && $recipientSearch === '')
                            <button type="button" class="button button-primary button-small" wire:click="openRecipients">
                                <x-icon name="plus" :size="13" />
                                Add recipients
                            </button>
                        @endif
                    </x-empty-state>
                @else
                    <div class="table-wrap">
                        <table class="data-table" style="min-width: 680px;">
                            <thead>
                                <tr>
                                    <th>Contact</th>
                                    <th>Organisation</th>
                                    <th>Status</th>
                                    <th>Last contact</th>
                                    <th class="row-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recipients as $member)
                                    <tr wire:key="recipient-{{ $member->id }}">
                                        <td>
                                            <div class="record-identity">
                                                <span class="avatar">{{ $member->contact?->initials() ?? 'C' }}</span>
                                                <span class="record-identity-copy">
                                                    <strong>{{ $member->contact?->full_name ?? 'Deleted contact' }}</strong>
                                                    <small>{{ $member->contact?->email }}</small>
                                                </span>
                                            </div>
                                        </td>
                                        <td>{{ $member->contact?->organisation?->name ?? '—' }}</td>
                                        <td><x-status-pill :tone="$member->statusTone()" :label="$member->statusLabel()" /></td>
                                        <td class="numeric">{{ $member->last_contacted_at?->diffForHumans(short: true) ?? 'Not contacted' }}</td>
                                        <td class="row-actions">
                                            @if ($canManageRecipients && $member->initial_sent_at === null)
                                                <x-confirm-button
                                                    action="removeRecipient"
                                                    :params="$member->id"
                                                    title="Remove recipient?"
                                                    message="This contact will be removed from the campaign audience. You can add them again later."
                                                    confirm-label="Remove"
                                                    icon="x"
                                                    class="button button-ghost button-small button-icon"
                                                >
                                                    <span class="sr-only">Remove</span>
                                                </x-confirm-button>
                                            @else
                                                <span class="muted-small">{{ $member->initial_sent_at ? 'Sent' : '—' }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="pagination-wrapper">
                        <span>{{ $recipients->firstItem() }}–{{ $recipients->lastItem() }} of {{ $recipients->total() }}</span>
                        {{ $recipients->links() }}
                    </div>
                @endif
            </x-panel>

            <x-panel title="Recent email activity" description="Messages generated by this campaign, newest first." flush>
                @if ($recentMessages->isEmpty())
                    <x-empty-state compact icon="mail" title="No email activity" description="Messages appear here after the campaign is launched." />
                @else
                    <div class="table-wrap">
                        <table class="data-table" style="min-width: 640px;">
                            <thead>
                                <tr>
                                    <th>Direction</th>
                                    <th>Contact</th>
                                    <th>Subject</th>
                                    <th>Status</th>
                                    <th>When</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recentMessages as $message)
                                    <tr wire:key="campaign-message-{{ $message->id }}">
                                        <td>
                                            <span class="inline">
                                                <x-icon :name="$message->isIncoming() ? 'reply' : 'send'" :size="13" style="color: {{ $message->isIncoming() ? '#0f8f83' : '#2563eb' }};" />
                                                {{ $message->isIncoming() ? 'Reply' : 'Sent' }}
                                            </span>
                                        </td>
                                        <td>{{ $message->contact?->full_name ?? 'Unknown' }}</td>
                                        <td class="cell-truncate" style="max-width: 230px;">{{ $message->subject }}</td>
                                        <td><x-status-pill :tone="$message->statusTone()" :label="str($message->status)->title()" /></td>
                                        <td class="numeric">{{ ($message->sent_at ?? $message->received_at ?? $message->created_at)?->diffForHumans(short: true) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>

            <x-panel title="Follow-up schedule" description="Automated steps waiting to be sent. Replies to this campaign cancel remaining steps." flush>
                @if ($followUps->isEmpty())
                    <x-empty-state compact icon="repeat" title="No follow-ups scheduled" description="Follow-ups are scheduled after the initial email is sent successfully." />
                @else
                    <div class="table-wrap">
                        <table class="data-table" style="min-width: 560px;">
                            <thead>
                                <tr>
                                    <th>Contact</th>
                                    <th>Step</th>
                                    <th>Scheduled for</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($followUps as $followUp)
                                    <tr wire:key="campaign-follow-up-{{ $followUp->id }}">
                                        <td>{{ $followUp->contact?->full_name ?? 'Deleted contact' }}</td>
                                        <td>
                                            <span class="cell-title">Step {{ $followUp->sequence }}</span>
                                            <small>{{ $followUp->step?->template?->name ?? 'No template' }}</small>
                                        </td>
                                        <td class="numeric">{{ $followUp->scheduled_for?->format('j M Y, H:i') }}</td>
                                        <td><x-status-pill tone="{{ $followUp->status === 'pending' ? 'info' : 'muted' }}" :label="str($followUp->status)->title()" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-panel>
        </div>

        <div class="stack">
            <x-panel title="Campaign settings">
                <dl class="detail-list">
                    <div class="detail-row">
                        <dt>Sending account</dt>
                        <dd>{{ $campaign->emailAccount?->name ?? 'Not set' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>From address</dt>
                        <dd>{{ $campaign->emailAccount?->email ?? '—' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Initial template</dt>
                        <dd>{{ $campaign->template?->name ?? 'Not set' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Follow-up rule</dt>
                        <dd>{{ $campaign->followUpRule?->name ?? 'Disabled' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Follow-up limit</dt>
                        <dd>{{ $campaign->follow_up_enabled ? ($campaign->max_follow_ups ?? $campaign->followUpRule?->max_follow_ups ?? 0).' steps' : 'Off' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Sending window</dt>
                        <dd>{{ $campaign->sending_window_start }}–{{ $campaign->sending_window_end }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Timezone</dt>
                        <dd>{{ $campaign->timezone }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Daily limit</dt>
                        <dd>{{ $campaign->daily_limit_override ? number_format($campaign->daily_limit_override) : 'Account default' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Tracking</dt>
                        <dd>
                            {{ $campaign->tracking_opens ? 'Opens' : 'No opens' }}
                            ·
                            {{ $campaign->tracking_clicks ? 'Clicks' : 'No clicks' }}
                        </dd>
                    </div>
                </dl>
            </x-panel>

            @if ($campaign->objective || $campaign->description)
                <x-panel title="Campaign brief">
                    @if ($campaign->objective)
                        <div class="meta-card" style="margin-bottom: 10px;">
                            <small>Objective</small>
                            <strong>{{ $campaign->objective }}</strong>
                        </div>
                    @endif
                    @if ($campaign->description)
                        <p class="muted-small" style="margin: 0; white-space: pre-line;">{{ $campaign->description }}</p>
                    @endif
                </x-panel>
            @endif
        </div>
    </div>

    <x-modal
        :show="$showRecipientsModal"
        close="closeRecipients"
        title="Add recipients"
        description="Choose contacts who should receive this campaign. Suppressed, bounced and unsubscribed contacts are excluded automatically."
        size="wide"
    >
        <label class="table-search" style="width: 100%; margin-bottom: 12px;">
            <x-icon name="search" :size="14" />
            <input type="search" wire:model.live.debounce.300ms="contactSearch" placeholder="Search by name, email or organisation…" aria-label="Search contacts to add">
        </label>

        @error('selectedContacts')
            <p class="field-error" style="margin: 0 0 8px;">{{ $message }}</p>
        @enderror

        @if ($availableContacts->isEmpty())
            <x-empty-state
                compact
                icon="users"
                title="No matching contacts available"
                :description="$contactSearch !== '' ? 'Try another search, or create the contact first.' : 'Every eligible contact is already in this campaign, or none exist yet.'"
            />
        @else
            <div style="display: grid; gap: 6px;">
                @foreach ($availableContacts as $contact)
                    <label
                        wire:key="available-contact-{{ $contact->id }}"
                        style="display:flex; align-items:center; gap:10px; padding:9px 10px; border:1px solid #eef2f7; border-radius:8px; cursor:pointer;"
                    >
                        <input type="checkbox" class="table-checkbox" wire:model="selectedContacts" value="{{ $contact->id }}">
                        <span class="avatar" style="width:30px;height:30px;flex-basis:30px;font-size:9px;">{{ $contact->initials() }}</span>
                        <span style="flex:1; min-width:0;">
                            <span class="cell-title" style="display:block;">{{ $contact->full_name }}</span>
                            <small class="cell-subtitle">{{ $contact->email }}{{ $contact->organisation ? ' · '.$contact->organisation->name : '' }}</small>
                        </span>
                        <x-status-pill :tone="$contact->statusTone()" :label="$contact->statusLabel()" />
                    </label>
                @endforeach
            </div>
            <p class="muted-small" style="margin: 10px 0 0;">
                Showing {{ $availableContacts->count() }} of {{ number_format($availableCount) }} available contacts.
                @if ($contactSearch === '' && $availableCount > $availableContacts->count())
                    Use search to find a specific contact.
                @endif
                Up to 100 can be added at once.
            </p>
        @endif

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeRecipients">Cancel</button>
            <button type="button" class="button button-primary" wire:click="addSelected" wire:loading.attr="disabled" @disabled($availableContacts->isEmpty())>
                <x-icon name="plus" :size="14" />
                Add selected
                @if (count($selectedContacts) > 0)
                    ({{ count($selectedContacts) }})
                @endif
            </button>
        </x-slot:footer>
    </x-modal>
</div>
