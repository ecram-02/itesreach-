<div>
    <x-page-header
        eyebrow="Outreach · Campaigns"
        :title="$isEditing ? 'Edit campaign' : 'New campaign'"
        :description="$isEditing
            ? 'Refine the audience, message and sending rules while the campaign is still in draft.'
            : 'Write the email, choose recipients and send.'"
        :breadcrumbs="$isEditing
            ? [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Campaigns', 'url' => route('campaigns.index')],
                ['label' => $campaign->name, 'url' => route('campaigns.show', $campaign)],
                ['label' => 'Edit campaign'],
            ]
            : [
                ['label' => 'Dashboard', 'url' => route('dashboard')],
                ['label' => 'Campaigns', 'url' => route('campaigns.index')],
                ['label' => 'New campaign'],
            ]"
    />

    @if ($accounts->isEmpty())
        <div class="alert alert-warning">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>No sending channel is available.</strong>
                Connect your own mailbox, or ask an administrator to switch on the central channel. Once a channel is ready, return here to send.
                <a href="{{ route('email-accounts.index') }}" class="link-button" style="margin-left:3px;">
                    {{ auth()->user()->can('email_accounts.manage') ? 'Configure a sending account' : 'Add my sender identity' }}
                </a>.
            </div>
        </div>
    @endif

    @if (! $isEditing)
        <ol class="wizard-steps" aria-label="Campaign creation steps">
            @foreach ([1 => 'Campaign details', 2 => 'Recipients', 3 => 'Review & create'] as $number => $label)
                <li class="wizard-step {{ $step === $number ? 'is-active' : '' }} {{ $step > $number ? 'is-complete' : '' }}" @if ($step === $number) aria-current="step" @endif>
                    <span class="wizard-step-index">
                        @if ($step > $number)
                            <x-icon name="check" :size="12" />
                        @else
                            {{ $number }}
                        @endif
                    </span>
                    <span class="wizard-step-label">{{ $label }}</span>
                </li>
            @endforeach
        </ol>
    @endif

    <form wire:submit="{{ $isEditing ? 'save' : 'nextStep' }}">
        @if ($isEditing || $step === 1)
            <div class="form-shell">
                <div class="stack">
                    <x-panel title="Campaign" description="Name this campaign for your team." class="form-panel">
                        <div class="form-grid">
                            <x-field label="Campaign name" name="name" class="field-full" required hint="A clear internal name, for example “Q1 manufacturing outreach”.">
                                <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name" placeholder="e.g. Q1 manufacturing outreach">
                            </x-field>

                            <details class="form-details field-full" @if ($errors->hasAny(['objective', 'description'])) open @endif>
                                <summary>Add internal context <span>Optional</span></summary>
                                <div class="form-grid" style="margin-top: 12px;">
                                    <x-field label="Objective" name="objective" class="field-full" optional hint="What should this outreach achieve? This is for internal reporting only.">
                                        <input type="text" class="form-control @error('objective') is-invalid @enderror" wire:model="objective" placeholder="e.g. Book 10 discovery conversations with manufacturing leads">
                                    </x-field>

                                    <x-field label="Internal notes" name="description" class="field-full" optional>
                                        <textarea class="form-textarea @error('description') is-invalid @enderror" wire:model="description" rows="3" placeholder="Audience notes, approvals or context for colleagues…"></textarea>
                                    </x-field>
                                </div>
                            </details>
                        </div>
                    </x-panel>

                    <x-panel title="Email message" description="Paste the email you want to send. Plain text and formatted content are both supported." class="form-panel">
                        <div class="form-grid">
                            <x-field label="Email subject" name="subject" class="field-full" required hint="You can use merge variables such as first_name and category.">
                                <input type="text" class="form-control @error('subject') is-invalid @enderror" wire:model="subject" placeholder="Subject line recipients will see">
                            </x-field>

                            <x-field label="Email body" name="body_html" class="field-full" required hint="Paste from Word, Google Docs, your email client or type here. Basic formatting is kept and merge variables are filled in per recipient.">
                                <textarea class="form-textarea @error('body_html') is-invalid @enderror" wire:model.live.debounce.500ms="body_html" rows="14" placeholder="Dear @{{first_name}},&#10;&#10;Paste or type your message here…"></textarea>
                            </x-field>
                        </div>

                        @if ($previewBody !== '')
                            <div class="email-preview section-spaced">
                                <div class="email-preview-head">
                                    <div>
                                        <small>Message preview</small>
                                        <strong>{{ $subject ?: 'Your subject line will appear here' }}</strong>
                                    </div>
                                    <p>Merge variables appear as written here and are replaced for each recipient when the email is sent.</p>
                                </div>
                                <div class="email-preview-body">
                                    {!! $previewBody !!}
                                </div>
                            </div>
                        @endif
                    </x-panel>
                </div>

                <div class="stack">
                    <x-panel title="Sending setup" class="form-panel">
                        <div class="form-grid" style="grid-template-columns: minmax(0,1fr);">
                            @if ($centralAccount)
                                <div class="field">
                                    <span class="field-label">Sending channel <span class="field-required" aria-hidden="true">*</span></span>
                                    <div class="channel-options">
                                        <label class="channel-option {{ $sender_channel === 'personal' ? 'is-selected' : '' }}">
                                            <input type="radio" wire:model.live="sender_channel" value="personal">
                                            <span class="channel-option-copy">
                                                <strong>{{ auth()->user()->can('email_accounts.manage') ? 'Standard mailbox' : 'My email' }}</strong>
                                                <small>
                                                    @if ($personalAccounts->isNotEmpty())
                                                        Send from {{ $personalAccounts->first()->email }} and read replies from that inbox.
                                                    @else
                                                        No personal mailbox is connected yet.
                                                    @endif
                                                </small>
                                            </span>
                                            <span class="badge">{{ auth()->user()->can('email_accounts.manage') ? 'Standard' : 'Personal' }}</span>
                                        </label>

                                        <label class="channel-option {{ $sender_channel === 'central' ? 'is-selected' : '' }}">
                                            <input type="radio" wire:model.live="sender_channel" value="central">
                                            <span class="channel-option-copy">
                                                <strong>{{ $centralAccount->email }}</strong>
                                                <small>{{ $centralAccount->from_name }} · Shared central channel for the whole team.</small>
                                            </span>
                                            <span class="badge badge-teal">Central</span>
                                        </label>
                                    </div>
                                    @error('sender_channel') <p class="field-error">{{ $message }}</p> @enderror
                                </div>

                                @if ($sender_channel === 'personal')
                                    @if ($personalAccounts->isEmpty())
                                        <div class="alert alert-warning" style="margin: 0;">
                                            <x-icon name="alert-triangle" :size="14" />
                                            <div>
                                                <strong>No personal mailbox connected.</strong>
                                                <a href="{{ route('email-accounts.index') }}" class="record-link">Add your sender identity</a> to send from your own address, or choose the central channel above.
                                            </div>
                                        </div>
                                    @elseif ($personalAccounts->count() > 1)
                                        <x-field label="Which mailbox" name="email_account_id" required hint="Replies are tracked from the mailbox you choose.">
                                            <select class="form-select @error('email_account_id') is-invalid @enderror" wire:model="email_account_id">
                                                @foreach ($personalAccounts as $emailAccount)
                                                    <option value="{{ $emailAccount->id }}">{{ $emailAccount->from_name }} · {{ $emailAccount->email }}</option>
                                                @endforeach
                                            </select>
                                        </x-field>
                                    @else
                                        @error('email_account_id') <p class="field-error">{{ $message }}</p> @enderror
                                    @endif
                                @endif
                            @elseif ($accounts->isEmpty())
                                <p class="muted-small" style="margin: 0;">No mailbox is connected yet. Add your sender identity to choose where this campaign is sent from.</p>
                            @else
                                <x-field label="Sender identity" name="email_account_id" required hint="Campaign email is sent from this mailbox, and replies are read from the same inbox.">
                                    <select class="form-select @error('email_account_id') is-invalid @enderror" wire:model="email_account_id">
                                        <option value="">Choose a sender</option>
                                        @foreach ($accounts as $emailAccount)
                                            <option value="{{ $emailAccount->id }}">{{ $emailAccount->from_name }} · {{ $emailAccount->email }}</option>
                                        @endforeach
                                    </select>
                                </x-field>
                            @endif

                            <x-field label="Campaign owner" name="owner_id" required>
                                <select class="form-select @error('owner_id') is-invalid @enderror" wire:model="owner_id" @disabled($owners->count() === 1)>
                                    @foreach ($owners as $owner)
                                        <option value="{{ $owner->id }}">{{ $owner->displayName() }}</option>
                                    @endforeach
                                </select>
                            </x-field>

                            <details class="form-details field-full" @if ($errors->hasAny(['start_date', 'daily_limit_override', 'sending_window_start', 'sending_window_end', 'timezone'])) open @endif>
                                <summary>Sending schedule &amp; tracking <span>Optional</span></summary>
                                <div class="form-grid" style="margin-top: 12px; grid-template-columns: minmax(0,1fr);">
                                    <div class="field-group">
                                        <x-field label="Start date" name="start_date" optional>
                                            <input type="date" class="form-control @error('start_date') is-invalid @enderror" wire:model="start_date">
                                        </x-field>
                                        <x-field label="Daily limit" name="daily_limit_override" optional hint="Account limit applies if blank.">
                                            <input type="number" min="1" max="100000" class="form-control @error('daily_limit_override') is-invalid @enderror" wire:model="daily_limit_override" placeholder="Account default">
                                        </x-field>
                                    </div>

                                    <div class="field-group">
                                        <x-field label="Window starts" name="sending_window_start" required>
                                            <input type="time" class="form-control @error('sending_window_start') is-invalid @enderror" wire:model="sending_window_start">
                                        </x-field>
                                        <x-field label="Window ends" name="sending_window_end" required>
                                            <input type="time" class="form-control @error('sending_window_end') is-invalid @enderror" wire:model="sending_window_end">
                                        </x-field>
                                    </div>

                                    <x-field label="Timezone" name="timezone" required>
                                        <select class="form-select @error('timezone') is-invalid @enderror" wire:model="timezone">
                                            @foreach (timezone_identifiers_list() as $zone)
                                                <option value="{{ $zone }}">{{ $zone }}</option>
                                            @endforeach
                                        </select>
                                    </x-field>

                                    <div class="form-section">
                                        <h3 class="form-section-title">Engagement tracking</h3>
                                        <p class="form-section-description">Optional. Opens and clicks are only recorded when tracking is enabled.</p>
                                        <div class="stack" style="gap: 9px;">
                                            <label class="form-check">
                                                <input type="checkbox" wire:model="tracking_opens">
                                                <span class="form-check-copy">
                                                    <strong>Track opens</strong>
                                                    <small>Adds a small invisible image to outgoing HTML email.</small>
                                                </span>
                                            </label>
                                            <label class="form-check">
                                                <input type="checkbox" wire:model="tracking_clicks">
                                                <span class="form-check-copy">
                                                    <strong>Track link clicks</strong>
                                                    <small>Links are routed through a tracked redirect.</small>
                                                </span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </details>
                        </div>
                    </x-panel>

                    <x-panel title="Repeat emails" class="form-panel">
                        <div class="form-grid" style="grid-template-columns: minmax(0,1fr);">
                            <label class="form-check">
                                <input type="checkbox" wire:model.live="follow_up_enabled">
                                <span class="form-check-copy">
                                    <strong>Send automated repeat emails</strong>
                                    <small>Sends a similar email until the contact replies.</small>
                                </span>
                            </label>

                            @if ($follow_up_enabled)
                                <x-field label="Repeat email rule" name="follow_up_rule_id" required>
                                    <select class="form-select @error('follow_up_rule_id') is-invalid @enderror" wire:model="follow_up_rule_id">
                                        <option value="">Choose a rule</option>
                                        @foreach ($rules as $rule)
                                            <option value="{{ $rule->id }}">{{ $rule->name }} · {{ $rule->steps->count() }} {{ Str::plural('step', $rule->steps->count()) }}</option>
                                        @endforeach
                                    </select>
                                </x-field>

                                <x-field label="Maximum repeat emails" name="max_follow_ups" hint="Cannot exceed the global maximum of {{ $globalMax }}.">
                                    <input type="number" min="0" max="{{ $globalMax }}" class="form-control @error('max_follow_ups') is-invalid @enderror" wire:model="max_follow_ups">
                                </x-field>
                            @endif
                        </div>
                    </x-panel>

                    <div class="action-group" style="justify-content: flex-end;">
                        <a href="{{ $isEditing ? route('campaigns.show', $campaign) : route('campaigns.index') }}" class="button button-secondary">Cancel</a>

                        @if ($isEditing)
                            <button type="submit" class="button button-primary" wire:loading.attr="disabled">
                                <span wire:loading.remove wire:target="save" class="inline">
                                    <x-icon name="check" :size="14" />
                                    Save changes
                                </span>
                                <span wire:loading wire:target="save" class="inline">
                                    <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                                    Saving…
                                </span>
                            </button>
                        @else
                            <button type="submit" class="button button-primary">
                                Continue to recipients
                                <x-icon name="chevron-right" :size="14" />
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if (! $isEditing && $step === 2)
            <div class="wizard-recipients">
                <x-panel title="Choose recipients" description="Select the contacts who should receive this campaign. Suppressed, bounced and unsubscribed contacts are excluded automatically.">
                    <div class="table-toolbar" style="padding: 0 0 12px;">
                        <div class="table-toolbar-left">
                            <label class="table-search" style="min-width: 220px; flex: 1;">
                                <x-icon name="search" :size="14" />
                                <input type="search" wire:model.live.debounce.300ms="contactSearch" placeholder="Search by name or email…" aria-label="Search contacts to add">
                            </label>
                            <select class="filter-select" wire:model.live="recipientCategory" aria-label="Filter contacts by category">
                                <option value="">All categories</option>
                                @foreach ($recipientCategories as $item)
                                    <option value="{{ $item }}">{{ $item }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="table-toolbar-right">
                            <button type="button" class="button button-secondary button-small" wire:click="selectCurrentPage">Select page</button>
                            <button type="button" class="button button-secondary button-small" wire:click="selectAllMatching" @disabled($availableContacts->total() === 0)>Select all matching ({{ $availableContacts->total() }})</button>
                            <button type="button" class="button button-ghost button-small" wire:click="clearSelection" @disabled(count($selectedContacts) === 0)>Clear</button>
                        </div>
                    </div>

                    @error('selectedContacts')
                        <p class="field-error" style="margin: 0 0 10px;">{{ $message }}</p>
                    @enderror

                    @if ($availableContacts->isEmpty())
                        <x-empty-state
                            compact
                            icon="users"
                            :title="$contactSearch !== '' ? 'No matching contacts available' : 'No eligible contacts yet'"
                            :description="$contactSearch !== '' ? 'Try another search, or create the contact first.' : 'Add contacts to the directory before building a campaign audience.'"
                        />
                    @else
                        <div class="recipient-picker">
                            @foreach ($availableContacts as $contact)
                                <label class="recipient-option" wire:key="wizard-contact-{{ $contact->id }}">
                                    <input type="checkbox" class="table-checkbox" wire:model.live="selectedContacts" value="{{ $contact->id }}">
                                    <span class="avatar">{{ $contact->initials() }}</span>
                                    <span class="record-identity-copy" style="flex:1; min-width:0;">
                                        <strong>{{ $contact->full_name }}</strong>
                                        <small>{{ $contact->email }}{{ $contact->category ? ' · '.$contact->category : '' }}</small>
                                    </span>
                                    <x-status-pill :tone="$contact->statusTone()" :label="$contact->statusLabel()" />
                                </label>
                            @endforeach
                        </div>

                        <div class="pagination-wrapper">
                            <span>{{ $availableContacts->firstItem() }}–{{ $availableContacts->lastItem() }} of {{ $availableContacts->total() }} eligible contacts</span>
                            {{ $availableContacts->links() }}
                        </div>
                    @endif
                </x-panel>

                <div class="wizard-summary panel">
                    <div>
                        <small class="muted-small">Selected recipients</small>
                        <strong class="wizard-count">{{ count($selectedContacts) }}</strong>
                        <p class="muted-small">Choose at least one contact to continue. “Select all matching” includes every contact that matches the current search and category, not only this page.</p>
                    </div>
                    <div class="action-group">
                        <button type="button" class="button button-secondary" wire:click="previousStep">
                            <x-icon name="chevron-left" :size="14" />
                            Back
                        </button>
                        <button type="submit" class="button button-primary">
                            Review campaign
                            <x-icon name="chevron-right" :size="14" />
                        </button>
                    </div>
                </div>
            </div>
        @endif

        @if (! $isEditing && $step === 3)
            <div class="wizard-review">
                <x-panel title="Review campaign" description="Check the brief and audience. Send now to create the campaign and queue every selected email, or save it as a draft for later.">
                    <dl class="review-grid">
                        <div><dt>Campaign</dt><dd>{{ $name }}</dd></div>
                        <div><dt>Subject</dt><dd>{{ $subject }}</dd></div>
                        <div><dt>Sender</dt><dd>{{ $accounts->firstWhere('id', $email_account_id)?->from_name ?? '—' }}<small>{{ $accounts->firstWhere('id', $email_account_id)?->email }}</small></dd></div>
                        <div><dt>Owner</dt><dd>{{ $owners->firstWhere('id', $owner_id)?->displayName() ?? '—' }}</dd></div>
                        <div><dt>Sending window</dt><dd>{{ $sending_window_start }}–{{ $sending_window_end }} · {{ $timezone }}</dd></div>
                        <div><dt>Repeat emails</dt><dd>{{ $follow_up_enabled ? ($rules->firstWhere('id', $follow_up_rule_id)?->name ?? 'Rule not selected') : 'Off' }}</dd></div>
                        <div><dt>Tracking</dt><dd>{{ $tracking_opens || $tracking_clicks ? collect([$tracking_opens ? 'Opens' : null, $tracking_clicks ? 'Clicks' : null])->filter()->join(' and ') : 'Off' }}</dd></div>
                        <div><dt>Recipients</dt><dd>{{ $reviewContacts->count() }} selected</dd></div>
                    </dl>

                    <div class="email-preview" style="margin-top: 16px;">
                        <div class="email-preview-head">
                            <div>
                                <small>Message preview</small>
                                <strong>{{ $subject }}</strong>
                            </div>
                            <p>This is the email recipients will receive.</p>
                        </div>
                        <div class="email-preview-body">{!! $previewBody !!}</div>
                    </div>
                </x-panel>

                <x-panel title="Audience" :description="$reviewContacts->count().' '.Str::plural('contact', $reviewContacts->count()).' will be added to the campaign.'" flush>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Contact</th>
                                    <th>Category</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($reviewContacts as $contact)
                                    <tr wire:key="review-contact-{{ $contact->id }}">
                                        <td>
                                            <div class="record-identity">
                                                <span class="avatar">{{ $contact->initials() }}</span>
                                                <span class="record-identity-copy">
                                                    <strong>{{ $contact->full_name }}</strong>
                                                    <small>{{ $contact->email }}</small>
                                                </span>
                                            </div>
                                        </td>
                                        <td>{{ $contact->category ?? '—' }}</td>
                                        <td><x-status-pill :tone="$contact->statusTone()" :label="$contact->statusLabel()" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-panel>

                <div class="action-group" style="justify-content: flex-end;">
                    <button type="button" class="button button-secondary" wire:click="previousStep">
                        <x-icon name="chevron-left" :size="14" />
                        Back to recipients
                    </button>
                    <button type="button" class="button button-secondary" wire:click="createCampaign" wire:loading.attr="disabled" wire:target="createCampaign" @disabled($reviewContacts->isEmpty())>
                        <span wire:loading.remove wire:target="createCampaign" class="inline">
                            Save draft
                        </span>
                        <span wire:loading wire:target="createCampaign" class="inline">
                            <span class="spinner" style="border-color: rgba(37,99,235,.45); border-top-color:var(--blue);"></span>
                            Saving…
                        </span>
                    </button>
                    <button type="button" class="button button-primary" wire:click="createAndSend" wire:loading.attr="disabled" wire:target="createAndSend" @disabled($reviewContacts->isEmpty())>
                        <span wire:loading.remove wire:target="createAndSend" class="inline">
                            <x-icon name="send" :size="14" />
                            Create &amp; send now
                        </span>
                        <span wire:loading wire:target="createAndSend" class="inline">
                            <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                            Creating and queuing…
                        </span>
                    </button>
                </div>
            </div>
        @endif
    </form>
</div>
