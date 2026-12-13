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
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Campaigns', 'url' => route('campaigns.index')],
            ['label' => $campaign->name],
        ]"
    >
        <x-slot:actions>
            <a href="{{ route('reports.campaign.pdf', $campaign) }}" class="button button-secondary">
                <x-icon name="download" :size="14" />
                Download report
            </a>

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
                            message="The campaign will become active. Initial emails will be queued within the campaign sending window and repeat emails will run automatically unless the contact replies."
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
                        message="Queued emails will stop sending and pending repeat emails will not be dispatched until the campaign is resumed."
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
                        message="Sending stops immediately and all pending repeat emails for this campaign are cancelled. Sent messages and history are kept."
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
                    title="Delete this campaign?"
                    message="The campaign, its recipient list and any pending emails will be permanently deleted. Sent messages and contact history are kept."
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
        <x-stat-card label="Audience" :value="number_format($stats['recipients'])" icon="users" tone="blue" :caption="$stats['unsubscribed'] > 0 ? number_format($stats['unsubscribed']).' unsubscribed' : 'contacts in this campaign'" />
        <x-stat-card label="Delivered" :value="number_format($stats['delivered'])" icon="send" tone="teal" :caption="$stats['recipients'] > 0 ? round(($stats['delivered'] / max($stats['recipients'], 1)) * 100, 1).'% of audience · SMTP accepted' : 'No sends yet'" />
        <x-stat-card label="Replied" :value="number_format($stats['responded'])" icon="reply" tone="green" :caption="$stats['sent'] > 0 ? round(($stats['responded'] / max($stats['sent'], 1)) * 100, 1).'% of sent emails · '.$stats['responses'].' '.Str::plural('reply', $stats['responses']).' stored' : 'No sends yet'" />
        <x-stat-card label="No response" :value="number_format($stats['no_response'])" icon="clock" tone="orange" :caption="$stats['no_response'] > 0 ? ($nextSend ? 'Next email '.$nextSend->scheduled_for->timezone($campaign->timezone ?: app(\App\Services\ApplicationSettingsService::class)->timezone())->format('j M, H:i') : 'No repeat email scheduled') : ($stats['responded'] > 0 ? 'Everyone who received the first email has replied' : 'No one is waiting for a first reply')" />
    </div>

    <x-panel
        title="Tracking"
        description="Live delivery and engagement for every message in this campaign."
        class="section-spaced"
    >
        <div class="tracking-grid">
            <div class="tracking-tile">
                <span class="tracking-label">Opened</span>
                <strong>{{ number_format($stats['opened']) }}</strong>
                <small>
                    @if ($stats['sent'] > 0)
                        {{ number_format($stats['open_count']) }} total {{ Str::plural('open', $stats['open_count']) }} · {{ round(($stats['opened'] / max($stats['sent'], 1)) * 100, 1) }}% of sent
                    @else
                        No emails sent yet
                    @endif
                </small>
            </div>
            <div class="tracking-tile">
                <span class="tracking-label">Clicked</span>
                <strong>{{ number_format($stats['clicked']) }}</strong>
                <small>
                    @if ($stats['delivered'] > 0)
                        {{ number_format($stats['click_count']) }} total {{ Str::plural('click', $stats['click_count']) }} · {{ round(($stats['clicked'] / max($stats['delivered'], 1)) * 100, 1) }}% of delivered
                    @else
                        No delivered emails yet
                    @endif
                </small>
            </div>
            <div class="tracking-tile">
                <span class="tracking-label">Bounced</span>
                <strong>{{ number_format($stats['bounced']) }}</strong>
                <small>{{ number_format($stats['failed']) }} failed {{ Str::plural('send', $stats['failed']) }} kept for review</small>
            </div>
            <div class="tracking-tile">
                <span class="tracking-label">Repeat emails</span>
                <strong>{{ number_format($stats['repeat_sent']) }}</strong>
                <small>{{ number_format($stats['repeat_pending']) }} pending · {{ number_format($stats['repeat_completed']) }} completed</small>
            </div>
            <div class="tracking-tile">
                <span class="tracking-label">Awaiting reply</span>
                <strong>{{ number_format($stats['awaiting']) }}</strong>
                <small>contacts with at least one email sent</small>
            </div>
            <div class="tracking-tile">
                <span class="tracking-label">Unsubscribed</span>
                <strong>{{ number_format($stats['unsubscribed']) }}</strong>
                <small>excluded from future campaign emails</small>
            </div>
        </div>
    </x-panel>

    @if ($stats['sent'] > 0 || $recentResponses->isNotEmpty())
        <x-panel title="Recent responses" description="Who replied and what they said." flush class="section-spaced">
        <x-slot:actions>
            <a href="{{ route('responses.index') }}" class="button button-secondary button-small">
                <x-icon name="reply" :size="13" />
                All responses
            </a>
        </x-slot:actions>

        @if ($recentResponses->isEmpty())
            <x-empty-state
                compact
                icon="reply"
                title="No responses yet"
                description="Replies detected in the sending mailbox will appear here with the responder and their message."
            />
        @else
            <div
                class="campaign-response-carousel"
                x-data="campaignResponseCarousel({{ $recentResponses->count() }})"
                x-cloak
                x-on:mouseenter="paused = true"
                x-on:mouseleave="paused = false"
                x-on:focusin="paused = true"
                x-on:focusout="paused = false"
                aria-roledescription="carousel"
                aria-label="Recent responses"
            >
                <div class="campaign-response-track">
                    @foreach ($recentResponses as $reply)
                        <article
                            class="response-card campaign-response-slide"
                            wire:key="campaign-response-{{ $reply->id }}"
                            x-bind:class="active === {{ $loop->index }} ? 'is-active' : ''"
                            x-bind:inert="active !== {{ $loop->index }} ? '' : null"
                            x-bind:aria-hidden="active !== {{ $loop->index }} ? 'true' : 'false'"
                            aria-roledescription="slide"
                            aria-label="Response {{ $loop->iteration }} of {{ $recentResponses->count() }}"
                        >
                            <div class="response-card-head">
                                <div class="response-person">
                                    <span class="avatar">{{ $reply->contact?->initials() ?? 'R' }}</span>
                                    <div class="response-person-copy">
                                        <strong>{{ $reply->contact?->full_name ?? $reply->from_name ?? $reply->from_email }}</strong>
                                        <small>{{ $reply->from_email }}</small>
                                        <div class="response-context">
                                            <x-status-pill tone="success" label="Responded" />
                                            <span class="muted-small">{{ $reply->displaySubject() }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="response-when">
                                    {{ ($reply->received_at ?? $reply->created_at)?->format('j M Y') }}<br>
                                    {{ ($reply->received_at ?? $reply->created_at)?->format('H:i') }}
                                </div>
                            </div>
                            <blockquote class="response-quote">{{ $reply->responseText(420) ?: 'No readable text was found in this reply.' }}</blockquote>
                        </article>
                    @endforeach
                </div>

                @if ($recentResponses->count() > 1)
                    <div class="campaign-response-controls">
                        <span class="campaign-response-count"><strong x-text="active + 1"></strong> of {{ $recentResponses->count() }}</span>

                        <div class="response-carousel-dots" role="tablist" aria-label="Choose response">
                            @foreach ($recentResponses as $reply)
                                <button
                                    type="button"
                                    class="response-carousel-dot"
                                    x-bind:class="active === {{ $loop->index }} ? 'is-active' : ''"
                                    x-on:click="go({{ $loop->index }})"
                                    aria-label="Show response {{ $loop->iteration }}"
                                ></button>
                            @endforeach
                        </div>

                        <div class="campaign-response-nav">
                            <button type="button" class="response-carousel-nav" x-on:click="previous()" aria-label="Previous response">
                                <x-icon name="chevron-left" :size="14" />
                            </button>
                            <button type="button" class="response-carousel-nav" x-on:click="next()" aria-label="Next response">
                                <x-icon name="chevron-right" :size="14" />
                            </button>
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </x-panel>
    @endif

    <div class="content-grid campaign-detail-grid section-spaced">
        <div class="stack">
            <x-panel title="Audience" description="Contacts receiving this campaign. Recipients with sent email cannot be removed." flush class="campaign-audience-panel">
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
                        <table class="data-table campaign-audience-table">
                            <thead>
                                <tr>
                                    <th class="row-number-header">#</th>
                                    <th>Contact</th>
                                    <th>Status</th>
                                    <th>Engagement</th>
                                    <th class="numeric">Emails</th>
                                    <th>Next email</th>
                                    <th class="row-actions">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recipients as $member)
                                    <tr wire:key="recipient-{{ $member->id }}">
                                        <td class="row-number-cell">{{ $loop->iteration }}</td>
                                        <td>
                                            <div class="record-identity">
                                                <span class="avatar">{{ $member->contact?->initials() ?? 'C' }}</span>
                                                <span class="record-identity-copy">
                                                    <strong>{{ $member->contact?->full_name ?? 'Deleted contact' }}</strong>
                                                    <small>{{ $member->contact?->email }}</small>
                                                </span>
                                            </div>
                                        </td>
                                        <td><x-status-pill :tone="$member->statusTone()" :label="$member->statusLabel()" /></td>
                                        <td>
                                            <span class="tracking-flags">
                                                @if ($member->opened_messages_count > 0)
                                                    <span class="badge badge-blue" title="{{ number_format($member->opened_messages_count) }} {{ Str::plural('email', $member->opened_messages_count) }} opened">Opened</span>
                                                @endif
                                                @if ($member->clicked_messages_count > 0)
                                                    <span class="badge badge-teal" title="{{ number_format($member->clicked_messages_count) }} {{ Str::plural('email', $member->clicked_messages_count) }} clicked">Clicked</span>
                                                @endif
                                                @if ($member->reply_messages_count > 0)
                                                    <span class="badge badge-amber">{{ number_format($member->reply_messages_count) }} {{ Str::plural('reply', $member->reply_messages_count) }}</span>
                                                @endif
                                                @if ($member->opened_messages_count === 0 && $member->clicked_messages_count === 0 && $member->reply_messages_count === 0)
                                                    <span class="muted-small">—</span>
                                                @endif
                                            </span>
                                        </td>
                                        <td class="numeric">
                                            {{ number_format($member->sent_messages_count) }}
                                            <small>{{ $member->follow_up_count > 0 ? $member->follow_up_count.' '.Str::plural('repeat', $member->follow_up_count) : 'initial only' }}</small>
                                        </td>
                                        <td class="numeric mobile-show">
                                            <span class="mobile-label">Next email</span>
                                            @if ($member->responded_at)
                                                <span class="muted-small">Stopped after reply</span>
                                            @elseif ($member->next_follow_up_at)
                                                {{ $member->next_follow_up_at->timezone($campaign->timezone ?: app(\App\Services\ApplicationSettingsService::class)->timezone())->format('j M, H:i') }}
                                            @elseif ($member->initial_sent_at === null)
                                                <span class="muted-small">After first email</span>
                                            @else
                                                <span class="muted-small">Not scheduled</span>
                                            @endif
                                        </td>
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
                        {{ $recipients->links() }}
                    </div>
                @endif
            </x-panel>
        </div>

        <div class="stack">
            <x-panel title="Next scheduled email" description="The next repeat email due for this campaign.">
                @if ($nextSend)
                    <div class="meta-card" style="margin-bottom: 10px;">
                        <small>Due {{ $nextSend->scheduled_for->timezone($campaign->timezone ?: app(\App\Services\ApplicationSettingsService::class)->timezone())->format('l, j M Y \a\t H:i') }}</small>
                        <strong>{{ $nextSend->contact?->full_name ?? 'Deleted contact' }}</strong>
                        <span class="muted-small">
                            Step {{ $nextSend->sequence }}
                            @if ($nextSend->step?->template)
                                · {{ $nextSend->step->template->name }}
                            @else
                                · Same as campaign
                            @endif
                        </span>
                    </div>
                    <a href="{{ route('follow-ups.index') }}" class="button button-secondary button-small">View repeat email schedule</a>
                @elseif ($running && $unsentRecipients > 0)
                    <div class="meta-card" style="margin-bottom: 10px;">
                        <small>Waiting for the sending window</small>
                        <strong>{{ number_format($unsentRecipients) }} {{ Str::plural('recipient', $unsentRecipients) }} still to receive the initial email</strong>
                        <span class="muted-small">
                            @if ($nextWindowAt)
                                Next window opens {{ $nextWindowAt->format('D, j M \a\t H:i') }}.
                            @else
                                The campaign is inside its sending window ({{ $campaign->sending_window_start }}–{{ $campaign->sending_window_end }}), so queued email can send now.
                            @endif
                        </span>
                    </div>
                @else
                    <p class="muted-small" style="margin: 0;">
                        {{ $campaign->status === \App\Models\Campaign::STATUS_CANCELLED
                            ? 'This campaign was cancelled, so no emails remain queued.'
                            : 'No further emails are due for this campaign.' }}
                    </p>
                    <a href="{{ route('follow-ups.index') }}" class="button button-ghost button-small" style="margin-top: 10px;">
                        <x-icon name="repeat" :size="13" />
                        View repeat emails
                    </a>
                @endif
            </x-panel>

            <x-panel title="Campaign settings">
                <dl class="detail-list">
                    <div class="detail-row">
                        <dt>Creator</dt>
                        <dd>
                            Created by {{ $campaign->creator?->name ?? 'Unknown' }}
                            <small>{{ $campaign->created_at?->format('j M Y') }}</small>
                        </dd>
                    </div>
                    @if ($campaign->owner && $campaign->creator && $campaign->owner->id !== $campaign->creator->id)
                        <div class="detail-row">
                            <dt>Owner</dt>
                            <dd>{{ $campaign->owner->name }}</dd>
                        </div>
                    @endif
                    <div class="detail-row">
                        <dt>Sending account</dt>
                        <dd>
                            {{ $campaign->emailAccount?->name ?? 'Not set' }}
                            <small>{{ $campaign->emailAccount?->email }}</small>
                        </dd>
                    </div>
                    <div class="detail-row">
                        <dt>Repeat emails</dt>
                        <dd>{{ $campaign->follow_up_enabled ? ($campaign->followUpRule?->name ?? 'Enabled') : 'Off' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Sending window</dt>
                        <dd>{{ $campaign->sending_window_start }}–{{ $campaign->sending_window_end }} · {{ $campaign->timezone }}</dd>
                    </div>
                </dl>
            </x-panel>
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
            <input type="search" wire:model.live.debounce.300ms="contactSearch" placeholder="Search by name or email…" aria-label="Search contacts to add">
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
                            <small class="cell-subtitle">{{ $contact->email }}</small>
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
