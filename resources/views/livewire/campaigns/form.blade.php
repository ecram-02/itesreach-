<div>
    <x-page-header
        eyebrow="Outreach · Campaigns"
        :title="$isEditing ? 'Edit campaign' : 'New campaign'"
        :description="$isEditing
            ? 'Refine the audience, message and sending rules while the campaign is still in draft.'
            : 'Set the brief, choose recipients and review. You can send immediately or save the campaign as a draft.'"
        :back="$isEditing ? route('campaigns.show', $campaign) : route('campaigns.index')"
        :back-label="$isEditing ? 'Back to campaign' : 'Back to campaigns'"
    />

    @if ($accounts->isEmpty())
        <div class="alert alert-warning">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>No active sender identity is available.</strong>
                A campaign needs an active sender before it can be launched.
                <a href="{{ route('email-accounts.index') }}" class="link-button" style="margin-left:3px;">
                    {{ auth()->user()->can('email_accounts.manage') ? 'Configure a sending account' : 'Add your sender identity' }}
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
                    <x-panel title="Campaign brief" description="Internal context for the team. Only the name and subject are used in the email." class="form-panel">
                        <div class="form-grid">
                            <x-field label="Campaign name" name="name" class="field-full" required hint="A clear internal name, for example “Q1 manufacturing outreach”.">
                                <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name" placeholder="e.g. Q1 manufacturing outreach">
                            </x-field>

                            <x-field label="Objective" name="objective" class="field-full" optional hint="What should this outreach achieve? This is for internal reporting only.">
                                <input type="text" class="form-control @error('objective') is-invalid @enderror" wire:model="objective" placeholder="e.g. Book 10 discovery conversations with manufacturing leads">
                            </x-field>

                            <x-field label="Internal notes" name="description" class="field-full" optional>
                                <textarea class="form-textarea @error('description') is-invalid @enderror" wire:model="description" rows="3" placeholder="Audience notes, approvals or context for colleagues…"></textarea>
                            </x-field>
                        </div>
                    </x-panel>

                    <x-panel title="Message" description="The initial email. Follow-up messages come from the selected follow-up rule." class="form-panel">
                        <div class="form-grid">
                            <x-field label="Email subject" name="subject" class="field-full" required hint="You can use merge variables such as @{{first_name}} and @{{organisation}}.">
                                <input type="text" class="form-control @error('subject') is-invalid @enderror" wire:model="subject" placeholder="Subject line recipients will see">
                            </x-field>

                            <x-field label="Initial template" name="email_template_id" class="field-full" hint="The template supplies the initial email body and signature.">
                                <select class="form-select @error('email_template_id') is-invalid @enderror" wire:model.live="email_template_id">
                                    <option value="">No template selected</option>
                                    @foreach ($templates as $template)
                                        <option value="{{ $template->id }}">{{ $template->name }} · {{ $template->typeLabel() }}</option>
                                    @endforeach
                                </select>
                            </x-field>
                        </div>

                        @if ($selectedTemplate)
                            <div class="email-preview section-spaced">
                                <div class="email-preview-head">
                                    <div class="inline" style="justify-content: space-between; align-items: flex-start; gap: 12px; width: 100%;">
                                        <div>
                                            <small>Template preview</small>
                                            <strong>{{ $selectedTemplate->subject }}</strong>
                                        </div>
                                        @can('update', $selectedTemplate)
                                            <a href="{{ route('templates.index', ['edit' => $selectedTemplate->id]) }}" target="_blank" rel="noopener" class="button button-secondary button-small">
                                                <x-icon name="edit" :size="12" />
                                                Edit template
                                            </a>
                                        @endcan
                                    </div>
                                    <p>Merge variables are replaced with each recipient's details when the email is sent.</p>
                                </div>
                                <div class="email-preview-body">
                                    {!! $selectedTemplate->body_html !!}
                                    @if ($selectedTemplate->signature_html)
                                        {!! $selectedTemplate->signature_html !!}
                                    @endif
                                </div>
                            </div>
                        @endif
                    </x-panel>
                </div>

                <div class="stack">
                    <x-panel title="Sending setup" class="form-panel">
                        <div class="form-grid" style="grid-template-columns: minmax(0,1fr);">
                            <x-field label="Sender identity" name="email_account_id" required hint="The sender email and mailbox used for this campaign.">
                                <select class="form-select @error('email_account_id') is-invalid @enderror" wire:model="email_account_id">
                                    <option value="">Choose a sender</option>
                                    @foreach ($accounts as $emailAccount)
                                        <option value="{{ $emailAccount->id }}">{{ $emailAccount->name }} · {{ $emailAccount->email }}</option>
                                    @endforeach
                                </select>
                            </x-field>

                            <x-field label="Campaign owner" name="owner_id" required>
                                <select class="form-select @error('owner_id') is-invalid @enderror" wire:model="owner_id" @disabled($owners->count() === 1)>
                                    @foreach ($owners as $owner)
                                        <option value="{{ $owner->id }}">{{ $owner->name }}</option>
                                    @endforeach
                                </select>
                            </x-field>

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
                        </div>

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
                    </x-panel>

                    <x-panel title="Follow-up automation" class="form-panel">
                        <div class="form-grid" style="grid-template-columns: minmax(0,1fr);">
                            <label class="form-check">
                                <input type="checkbox" wire:model.live="follow_up_enabled">
                                <span class="form-check-copy">
                                    <strong>Send automated follow-ups</strong>
                                    <small>Stops as soon as the contact replies to this campaign.</small>
                                </span>
                            </label>

                            @if ($follow_up_enabled)
                                <x-field label="Follow-up rule" name="follow_up_rule_id" required>
                                    <select class="form-select @error('follow_up_rule_id') is-invalid @enderror" wire:model="follow_up_rule_id">
                                        <option value="">Choose a rule</option>
                                        @foreach ($rules as $rule)
                                            <option value="{{ $rule->id }}">{{ $rule->name }} · {{ $rule->steps->count() }} {{ Str::plural('step', $rule->steps->count()) }}</option>
                                        @endforeach
                                    </select>
                                </x-field>

                                <x-field label="Maximum follow-ups" name="max_follow_ups" hint="Cannot exceed the global maximum of {{ $globalMax }}.">
                                    <input type="number" min="0" max="{{ $globalMax }}" class="form-control @error('max_follow_ups') is-invalid @enderror" wire:model="max_follow_ups">
                                </x-field>
                            @endif
                        </div>

                        <div class="form-note section-spaced">
                            <x-icon name="info" :size="14" />
                            <span>Follow-ups only go to recipients whose initial email was sent successfully and who have not replied, bounced or unsubscribed.</span>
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
                                <x-icon name="arrow-right" :size="14" />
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
                                <input type="search" wire:model.live.debounce.300ms="contactSearch" placeholder="Search by name, email or organisation…" aria-label="Search contacts to add">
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
                                        <small>{{ $contact->email }}{{ $contact->category ? ' · '.$contact->category : '' }}{{ $contact->organisation ? ' · '.$contact->organisation->name : '' }}</small>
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
                            <x-icon name="arrow-left" :size="14" />
                            Back
                        </button>
                        <button type="submit" class="button button-primary">
                            Review campaign
                            <x-icon name="arrow-right" :size="14" />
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
                        <div><dt>Sender</dt><dd>{{ $accounts->firstWhere('id', $email_account_id)?->name ?? '—' }}<small>{{ $accounts->firstWhere('id', $email_account_id)?->email }}</small></dd></div>
                        <div><dt>Owner</dt><dd>{{ $owners->firstWhere('id', $owner_id)?->name ?? '—' }}</dd></div>
                        <div><dt>Sending window</dt><dd>{{ $sending_window_start }}–{{ $sending_window_end }} · {{ $timezone }}</dd></div>
                        <div><dt>Follow-ups</dt><dd>{{ $follow_up_enabled ? ($rules->firstWhere('id', $follow_up_rule_id)?->name ?? 'Rule not selected') : 'Off' }}</dd></div>
                        <div><dt>Tracking</dt><dd>{{ $tracking_opens || $tracking_clicks ? collect([$tracking_opens ? 'Opens' : null, $tracking_clicks ? 'Clicks' : null])->filter()->join(' and ') : 'Off' }}</dd></div>
                        <div><dt>Recipients</dt><dd>{{ $reviewContacts->count() }} selected</dd></div>
                    </dl>

                    @if ($selectedTemplate)
                        <div class="form-note" style="margin-top: 14px; align-items: center; justify-content: space-between; gap: 12px;">
                            <span class="inline" style="gap: 8px;">
                                <x-icon name="template" :size="14" />
                                <span>Initial template: <strong>{{ $selectedTemplate->name }}</strong></span>
                            </span>
                            @can('update', $selectedTemplate)
                                <a href="{{ route('templates.index', ['edit' => $selectedTemplate->id]) }}" target="_blank" rel="noopener" class="button button-secondary button-small">
                                    <x-icon name="edit" :size="12" />
                                    Edit template
                                </a>
                            @endcan
                        </div>
                    @endif
                </x-panel>

                <x-panel title="Audience" :description="$reviewContacts->count().' '.Str::plural('contact', $reviewContacts->count()).' will be added to the campaign.'" flush>
                    <div class="table-wrap">
                        <table class="data-table" style="min-width: 560px;">
                            <thead>
                                <tr>
                                    <th>Contact</th>
                                    <th>Category</th>
                                    <th>Organisation</th>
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
                                        <td>{{ $contact->organisation?->name ?? '—' }}</td>
                                        <td><x-status-pill :tone="$contact->statusTone()" :label="$contact->statusLabel()" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-panel>

                <div class="action-group" style="justify-content: flex-end;">
                    <button type="button" class="button button-secondary" wire:click="previousStep">
                        <x-icon name="arrow-left" :size="14" />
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
                    <button type="button" class="button button-primary" wire:click="createAndSend" wire:loading.attr="disabled" wire:target="createAndSend" @disabled($reviewContacts->isEmpty() || ! $selectedTemplate)>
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
                @if (! $selectedTemplate)
                    <p class="field-hint" style="text-align: right;">Choose an initial template in step one to enable sending.</p>
                @endif
            </div>
        @endif
    </form>
</div>
