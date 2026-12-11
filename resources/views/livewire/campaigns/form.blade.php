<div>
    <x-page-header
        eyebrow="Outreach · Campaigns"
        :title="$isEditing ? 'Edit campaign' : 'New campaign'"
        :description="$isEditing ? 'Refine the audience, message and sending rules while the campaign is still in draft.' : 'Set a clear objective, choose who sends and define the follow-up sequence. You can add recipients after saving.'"
        :back="$isEditing ? route('campaigns.show', $campaign) : route('campaigns.index')"
        :back-label="$isEditing ? 'Back to campaign' : 'Back to campaigns'"
    />

    @if ($accounts->isEmpty())
        <div class="alert alert-warning">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>No active sending account is configured.</strong>
                A campaign needs an active sender account before it can be launched.
                @can('email_accounts.manage')
                    <a href="{{ route('email-accounts.index') }}" class="link-button" style="margin-left:3px;">Configure a sending account</a>.
                @endcan
            </div>
        </div>
    @endif

    <form wire:submit="save">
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
                                <small>Template preview</small>
                                <strong>{{ $selectedTemplate->subject }}</strong>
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
                        <x-field label="Sending account" name="email_account_id" required hint="The SOGo mailbox used to send this campaign.">
                            <select class="form-select @error('email_account_id') is-invalid @enderror" wire:model="email_account_id">
                                <option value="">Choose an account</option>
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
                    <button type="submit" class="button button-primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="save" class="inline">
                            <x-icon name="check" :size="14" />
                            {{ $isEditing ? 'Save changes' : 'Create campaign' }}
                        </span>
                        <span wire:loading wire:target="save" class="inline">
                            <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                            Saving…
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
