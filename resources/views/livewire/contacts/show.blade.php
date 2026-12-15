@php
    $isSuppressed = $suppression !== null || $contact->isSuppressed();
@endphp

<div>
    <x-page-header
        eyebrow="Outreach · Contact"
        :title="$contact->full_name"
        :description="collect([$contact->position, $contact->email])->filter()->implode(' · ')"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Contacts', 'url' => route('contacts.index')],
            ['label' => $contact->full_name],
        ]"
    >
        <x-slot:actions>
            @can('update', $contact)
                <a href="{{ route('contacts.edit', $contact) }}" class="button button-secondary">
                    <x-icon name="edit" :size="14" />
                    Edit contact
                </a>
            @endcan
            @can('update', $contact)
                @if ($isSuppressed)
                    <x-confirm-button
                        action="removeSuppression"
                        title="Remove this suppression?"
                        message="This contact will become eligible for future outreach again. Only do this when you have a legitimate basis to contact them."
                        confirm-label="Remove suppression"
                        icon="shield"
                        class="button button-secondary"
                    >
                        Remove suppression
                    </x-confirm-button>
                @else
                    <x-confirm-button
                        action="suppress"
                        title="Suppress this contact?"
                        message="This adds the contact’s address to the global suppression list, cancels pending outreach and prevents any further campaign email. This action is recorded in the audit log."
                        confirm-label="Suppress contact"
                        icon="shield"
                    >
                        Suppress contact
                    </x-confirm-button>
                @endif
            @endcan
            @can('delete', $contact)
                <x-confirm-button
                    action="delete"
                    title="Delete this contact?"
                    message="The contact record will be removed. Historical messages remain for reporting, but this address cannot be emailed through this record."
                    confirm-label="Delete contact"
                    icon="trash"
                >
                    Delete
                </x-confirm-button>
            @endcan
        </x-slot:actions>

        <div class="detail-hero-chips" style="margin-top: 0;">
            <span class="avatar" style="width:36px;height:36px;flex-basis:36px;">{{ $contact->initials() }}</span>
            <x-status-pill :tone="$contact->statusTone()" :label="$contact->statusLabel()" />
            <span class="badge">{{ $contact->email }}</span>
            @if ($contact->category)
                <span class="badge">{{ $contact->category }}</span>
            @endif
            @if ($isSuppressed)
                <span class="badge badge-red">Suppressed</span>
            @endif
        </div>
    </x-page-header>

    @if ($isSuppressed)
        <div class="alert alert-warning">
            <x-icon name="shield" :size="15" />
            <div>
                <strong>This contact is suppressed.</strong>
                They will not receive campaign emails or automated repeat emails. Reason: {{ $suppression?->reasonLabel() ?? 'unsubscribed' }}
                @if ($suppression?->created_at) · since {{ $suppression->created_at->format('j M Y') }}@endif.
            </div>
        </div>
    @endif

    <div class="stat-grid stat-grid-compact">
        <x-stat-card label="Campaigns" :value="number_format($stats['campaigns'])" icon="campaigns" tone="blue" caption="campaigns this contact belongs to" />
        <x-stat-card label="Emails sent" :value="number_format($stats['sent'])" icon="send" tone="teal" caption="successful sends" />
        <x-stat-card label="Replies received" :value="number_format($stats['responses'])" icon="reply" tone="green" caption="matched incoming messages" />
        <x-stat-card label="Owner" :value="$contact->assignedOfficer?->name ?? 'Unassigned'" icon="user" tone="navy" caption="relationship officer" />
    </div>

    <div class="content-grid">
        <div class="stack">
            <x-panel title="Conversation history" description="Messages exchanged with this contact across all campaigns." flush>
                @if ($messages->isEmpty())
                    <x-empty-state compact icon="mail" title="No messages yet" description="Emails and replies will appear here once this contact is included in a campaign." />
                @else
                    <div class="message-thread" style="padding: 14px;">
                        @foreach ($messages as $message)
                            <article class="message-card {{ $message->isIncoming() ? 'is-response' : '' }}" wire:key="contact-message-{{ $message->id }}">
                                <div class="message-head">
                                    <span class="message-direction">
                                        <x-icon :name="$message->isIncoming() ? 'reply' : 'send'" :size="13" />
                                        {{ $message->isIncoming() ? 'Reply received' : ($message->kind === 'follow_up' ? 'Repeat email sent' : 'Email sent') }}
                                        <x-status-pill :tone="$message->statusTone()" :label="str($message->status)->title()" />
                                    </span>
                                    <span class="message-meta">
                                        <strong>{{ $message->campaign?->name ?? 'No campaign' }}</strong>
                                        {{ ($message->sent_at ?? $message->received_at ?? $message->created_at)?->format('j M Y, H:i') }}
                                    </span>
                                </div>
                                <div class="message-body">
                                    <strong style="display:block; margin-bottom:6px;">{{ $message->displaySubject() }}</strong>
                                    @if ($message->isIncoming())
                                        {!! nl2br(e($message->responseText(600) ?: 'No readable reply text was found.')) !!}
                                    @else
                                        {!! \Illuminate\Support\Str::limit(strip_tags((string) ($message->body_html ?: $message->body_text)), 420) !!}
                                    @endif
                                    @if ($message->needs_review)
                                        <p style="margin:8px 0 0;"><x-status-pill tone="warning" label="Needs review" /></p>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            </x-panel>

            <x-panel title="Add a note" description="Notes are visible to the team and kept in the activity history.">
                <form wire:submit="addNote">
                    <x-field label="Note" name="note" required>
                        <textarea rows="3" class="form-textarea @error('note') is-invalid @enderror" wire:model="note" placeholder="What should the team know?"></textarea>
                    </x-field>
                    <div class="form-actions">
                        <button type="submit" class="button button-primary button-small" wire:loading.attr="disabled">
                            <x-icon name="plus" :size="13" />
                            Add note
                        </button>
                    </div>
                </form>
            </x-panel>

            <x-panel title="Activity history" description="Every tracked interaction with this contact." flush>
                @if ($activities->isEmpty())
                    <x-empty-state compact icon="activity" title="No activity recorded" description="Sends, replies, notes and suppression events appear here." />
                @else
                    <div class="activity-list">
                        @foreach ($activities as $activity)
                            <div class="activity-row" wire:key="contact-activity-{{ $activity->id }}">
                                <div class="activity-copy">
                                    <strong>{{ str($activity->type)->replace('_', ' ')->title() }}</strong>
                                    <p>{{ $activity->description }}</p>
                                    <small>{{ $activity->occurred_at?->format('j M Y, H:i') }} · {{ $activity->actor?->name ?? 'Automation' }}</small>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-panel>
        </div>

        <div class="stack">
            <x-panel title="Contact details">
                <dl class="detail-list">
                    <div class="detail-row"><dt>Email</dt><dd><a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a></dd></div>
                    <div class="detail-row"><dt>Company</dt><dd>{{ $contact->company ?? '—' }}</dd></div>
                    <div class="detail-row"><dt>Phone</dt><dd>{{ $contact->phone ?? '—' }}</dd></div>
                    <div class="detail-row"><dt>Position</dt><dd>{{ $contact->position ?? '—' }}</dd></div>
                    <div class="detail-row"><dt>Country</dt><dd>{{ $contact->country ?? '—' }}</dd></div>
                    <div class="detail-row"><dt>Group</dt><dd>{{ $contact->category ?? '—' }}</dd></div>
                    <div class="detail-row"><dt>Timezone</dt><dd>{{ $contact->timezone ?? 'Application default' }}</dd></div>
                    <div class="detail-row"><dt>Source</dt><dd>{{ str($contact->source ?? 'manual')->title() }}</dd></div>
                    <div class="detail-row"><dt>Last contacted</dt><dd>{{ $contact->last_contacted_at?->format('j M Y, H:i') ?? 'Never' }}</dd></div>
                    <div class="detail-row"><dt>Last reply</dt><dd>{{ $contact->last_responded_at?->format('j M Y, H:i') ?? 'None' }}</dd></div>
                    <div class="detail-row"><dt>Added</dt><dd>{{ $contact->created_at?->format('j M Y') }}</dd></div>
                </dl>
            </x-panel>

            <x-panel title="Campaigns" description="Campaigns this contact has been part of." flush>
                @if ($campaigns->isEmpty())
                    <x-empty-state compact icon="campaigns" title="Not in any campaign" description="Add this contact as a recipient from a campaign." />
                @else
                    <div class="activity-list">
                        @foreach ($campaigns as $member)
                            <a href="{{ route('campaigns.show', $member->campaign) }}" class="activity-row" style="text-decoration:none;" wire:key="contact-campaign-{{ $member->id }}">
                                <div class="activity-copy">
                                    <strong>{{ $member->campaign?->name ?? 'Deleted campaign' }}</strong>
                                    <small>{{ $member->statusLabel() }} · {{ $member->campaign?->subject }}</small>
                                </div>
                                <span class="activity-meta">{{ $member->last_contacted_at?->diffForHumans(short: true) }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </x-panel>

            @if ($contact->notes)
                <x-panel title="Notes">
                    <p class="muted-small" style="white-space: pre-line; margin: 0;">{{ $contact->notes }}</p>
                </x-panel>
            @endif
        </div>
    </div>
</div>
