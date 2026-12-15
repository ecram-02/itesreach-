<div>
    <x-page-header
        eyebrow="Outreach"
        :title="$canManageServer ? 'Sending accounts' : 'Sender identities'"
        :description="$canManageServer
            ? 'Connect each colleague’s mailbox using the server configured in Settings. Everyone sends from their own address.'
            : 'Connect your mailbox so campaigns send from you and replies return here.'"
    >
        <x-slot:actions>
            @if ($webmailUrl)
                <a href="{{ $webmailUrl }}" target="_blank" rel="noopener noreferrer" class="button button-secondary"
                    @if (! $canManageServer) x-on:click="setTimeout(() => $wire.openWebmailSetup(), 800)" @endif>
                    <x-icon name="external-link" :size="14" />
                    Open webmail
                </a>
            @endif

            @if ($canManageGuides)
                <button type="button" class="button button-secondary" wire:click="openGuideImages">
                    <x-icon name="upload" :size="14" />
                    Guide images
                </button>
            @endif

            @can('create', App\Models\EmailAccount::class)
                <button type="button" class="button button-primary" wire:click="openCreate">
                    <x-icon name="plus" :size="14" />
                    {{ $canManageServer ? 'New sending account' : 'Add my sender identity' }}
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (auth()->user()->mailbox_setup_required)
        <div class="alert alert-info" style="margin-bottom: 18px;">
            <x-icon name="mail" :size="15" />
            <div>
                <strong>Finish setting up your mailbox.</strong>
                Connect your sender identity so campaigns send from your address and replies return to you.
            </div>
        </div>
    @endif

    @if (! $mailServerReady)
        <div class="alert alert-warning" style="margin-bottom: 18px;">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>The mail server is not connected yet.</strong>
                @if ($canManageServer)
                    Enter the SMTP and IMAP server addresses under <a href="{{ route('settings.index') }}" class="record-link"><strong>Settings <x-icon name="chevron-right" :size="11" /> Mail server</strong></a> before adding an identity.
                @else
                    Ask an administrator to enter the SMTP and IMAP server addresses under <strong>Settings <x-icon name="chevron-right" :size="11" /> Mail server</strong> before adding an identity.
                @endif
            </div>
        </div>
    @endif

    @if ($accounts->isEmpty())
        <x-panel>
            <x-empty-state
                icon="server"
                :title="$canManageServer ? 'No sending identities configured' : 'No sender identity yet'"
                :description="$canManageServer
                    ? 'Add a colleague’s mailbox so they can send campaigns from their own address.'
                    : 'Add your own mailbox email and password. Campaigns will be sent from you.'"
            >
                @can('create', App\Models\EmailAccount::class)
                    <button type="button" class="button button-primary button-small" wire:click="openCreate">
                        {{ $canManageServer ? 'Add sending account' : 'Add my sender identity' }}
                    </button>
                @endcan
            </x-empty-state>
        </x-panel>
    @else
        <div class="stack">
            @foreach ($accounts as $account)
                <x-panel wire:key="account-{{ $account->id }}" flush>
                    <div style="padding: 16px 18px 13px;">
                        <div class="inline account-card-head">
                            <div class="record-identity">
                                <span class="stat-icon stat-icon-blue" style="width:38px;height:38px;flex-basis:38px;border-radius:9px;"><x-icon name="server" :size="17" /></span>
                                <span class="record-identity-copy">
                                    <strong style="font-size:12.5px;">
                                        {{ $account->name }}
                                        @if ($account->is_default)<span class="badge badge-blue">Default</span>@endif
                                        @if ($account->user_id === null)
                                            <span class="badge">Unassigned</span>
                                        @else
                                            <span class="badge badge-teal">{{ $account->isOwnedBy(auth()->user()) ? 'Mine' : ($account->user?->displayName() ?? 'Team member') }}</span>
                                        @endif
                                    </strong>
                                    <small>{{ $account->email }} · {{ $account->from_name }}</small>
                                </span>
                            </div>
                            <div class="action-group">
                                @can('test', $account)
                                    <button type="button" class="button button-secondary button-small" wire:click="testSmtp({{ $account->id }})" wire:loading.attr="disabled" wire:target="testSmtp({{ $account->id }})">
                                        <x-icon name="send" :size="12" />
                                        Test SMTP
                                    </button>
                                    <button type="button" class="button button-secondary button-small" wire:click="testImap({{ $account->id }})" wire:loading.attr="disabled" wire:target="testImap({{ $account->id }})">
                                        <x-icon name="inbox" :size="12" />
                                        Test IMAP
                                    </button>
                                    <button type="button" class="button button-secondary button-small" wire:click="syncNow({{ $account->id }})" wire:loading.attr="disabled" wire:target="syncNow({{ $account->id }})">
                                        <x-icon name="refresh" :size="12" />
                                        Sync now
                                    </button>
                                @endcan
                                @can('update', $account)
                                    <button type="button" class="button button-secondary button-small" wire:click="toggleActive({{ $account->id }})">{{ $account->is_active ? 'Disable' : 'Enable' }}</button>
                                    <button type="button" class="button button-ghost button-small button-icon" wire:click="openEdit({{ $account->id }})" aria-label="Edit {{ $account->name }}"><x-icon name="edit" :size="14" /></button>
                                    @can('delete', $account)
                                        <x-confirm-button action="delete" :params="$account->id" title="Delete this sending account?" message="Accounts with campaigns or messages cannot be deleted. Disable them instead to preserve history." confirm-label="Delete account" icon="trash" class="button button-ghost button-small button-icon"><span class="sr-only">Delete</span></x-confirm-button>
                                    @else
                                        @php
                                            $deleteBlockedReason = $account->campaigns_count > 0
                                                ? 'This account is used by '.$account->campaigns_count.' campaign'.($account->campaigns_count === 1 ? '' : 's').'. Disable it instead to preserve campaign history.'
                                                : ($account->messages_count > 0
                                                    ? 'This account has synced messages. Disable it instead to preserve conversation history.'
                                                    : 'You do not have permission to delete this account.');
                                        @endphp
                                        <span title="{{ $deleteBlockedReason }}" style="display: inline-flex;">
                                            <button type="button" class="button button-ghost button-small button-icon" disabled aria-label="{{ $deleteBlockedReason }}">
                                                <x-icon name="trash" :size="14" />
                                            </button>
                                        </span>
                                    @endcan
                                @endcan
                            </div>
                        </div>

                        <div class="account-status-line">
                            <span>{{ $account->is_active ? 'Active' : 'Disabled' }}</span>
                            <span class="{{ $account->smtp_status === 'connected' ? 'is-ok' : ($account->smtp_status === 'failed' ? 'is-bad' : '') }}">
                                SMTP {{ $account->smtp_status === 'connected' ? 'connected' : ($account->smtp_status === 'failed' ? 'failed' : 'not tested') }}
                            </span>
                            <span class="{{ $account->imap_status === 'connected' ? 'is-ok' : ($account->imap_status === 'failed' ? 'is-bad' : '') }}">
                                IMAP {{ $account->imap_status === 'connected' ? 'connected' : ($account->imap_status === 'failed' ? 'failed' : 'not tested') }}
                            </span>
                            <span>{{ number_format($account->daily_limit) }} / day</span>
                            @if ($account->last_imap_synced_at)
                                <span>Synced {{ $account->last_imap_synced_at->diffForHumans(short: true) }}</span>
                            @endif
                        </div>

                        @if ($account->smtp_error)
                            <p class="field-error" style="margin: 10px 0 0;">SMTP: {{ $account->smtp_error }}</p>
                        @endif
                        @if ($account->imap_error)
                            <p class="field-error" style="margin: 4px 0 0;">IMAP: {{ $account->imap_error }}</p>
                        @endif
                    </div>
                </x-panel>
            @endforeach
        </div>
    @endif

    @php
        $setupTitles = [
            1 => 'Connect your mailbox',
            2 => 'Create an app password',
            3 => 'Add your app password',
        ];
        $setupDescriptions = [
            1 => 'Step 1 of 3. Confirm the mailbox campaigns will send from.',
            2 => 'Step 2 of 3. Sign in to webmail and create an app password for ITES Reach.',
            3 => 'Step 3 of 3. Paste your app password, add an optional signature, then finish.',
        ];
        $formTitles = [
            1 => 'Mailbox',
            2 => 'Email signature',
            3 => 'Review',
        ];
        $formDescriptions = [
            1 => 'Step 1 of 3. Choose the mailbox owner and enter the mailbox address and app password.',
            2 => 'Step 2 of 3. Add a signature that is included automatically in every email you send.',
            3 => 'Step 3 of 3. Review this sender identity before saving.',
        ];
        $wizardStepLabels = $onboardingWizard
            ? [1 => 'Mailbox', 2 => 'Webmail', 3 => 'App password']
            : $formTitles;
        $activeStep = $onboardingWizard ? $setupStep : $formStep;
    @endphp

    <x-modal
        :show="$showForm"
        :close="$onboardingWizard ? null : 'closeForm'"
        :size="$onboardingWizard || ! $showWebmailGuide ? 'wide' : null"
        :title="$onboardingWizard
            ? ($setupTitles[$setupStep] ?? 'Set up your mailbox')
            : ($showWebmailGuide && ! $editing
                ? 'Connect your mailbox'
                : ($canManageServer
                    ? ($editing ? 'Edit sending account' : 'Add sending account')
                    : ($editing ? 'Edit sender identity' : 'Add my sender identity')))"
        :description="$onboardingWizard
            ? ($setupDescriptions[$setupStep] ?? 'Connect your own mailbox so campaigns send from you.')
            : ($showWebmailGuide && ! $editing
                ? 'Create a mailbox app password first, then come back to connect your sender identity.'
                : ($formDescriptions[$formStep] ?? ''))"
    >
        @if ($onboardingWizard || ! $showWebmailGuide || $editing)
            <ol class="wizard-steps" aria-label="{{ $onboardingWizard ? 'Mailbox setup steps' : 'Sending account steps' }}">
                @foreach ($wizardStepLabels as $number => $label)
                    <li class="wizard-step {{ $activeStep === $number ? 'is-active' : '' }} {{ $activeStep > $number ? 'is-complete' : '' }}" @if ($activeStep === $number) aria-current="step" @endif>
                        <span class="wizard-step-index">
                            @if ($activeStep > $number)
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

        @if ($onboardingWizard)
            @if ($setupStep === 1)
                <div class="form-section" style="margin-top: 0; padding-top: 0; border-top: 0;">
                    <h3 class="form-section-title">Mailbox</h3>
                    <p class="form-section-description">Confirm the mailbox campaigns will send from. This is usually the address your invitation was sent to.</p>

                    <x-field label="Mailbox email" name="email" required hint="Campaigns send from this address, and replies return here.">
                        <input id="email" type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email" autocomplete="email" autofocus>
                    </x-field>

                    @error('from_name')
                        <div class="alert alert-warning" style="margin: 14px 0 0;">
                            <x-icon name="alert-triangle" :size="14" />
                            <div>
                                {{ $message }}
                                Update your name in <a href="{{ route('profile.edit') }}" class="record-link">My profile</a>, then return here.
                            </div>
                        </div>
                    @enderror
                </div>

                @if (! $mailServerReady)
                    <div class="form-section">
                        <div class="alert alert-warning" style="margin: 0;">
                            <x-icon name="alert-triangle" :size="14" />
                            <div>
                                <strong>The mail server is not configured.</strong>
                                An administrator must complete Settings <x-icon name="chevron-right" :size="11" /> Mail server before this mailbox can be saved.
                            </div>
                        </div>
                    </div>
                @endif
            @elseif ($setupStep === 2)
                <div class="form-section" style="margin-top: 0; padding-top: 0; border-top: 0;">
                    <h3 class="form-section-title">Create an app password</h3>
                    <p class="form-section-description">
                        Sign in to webmail with <strong>{{ $email }}</strong> and your usual password, then create an app password named “ITES Reach”.
                    </p>

                    <ol class="onboarding-steps">
                        <li>
                            <span class="onboarding-step-index">1</span>
                            <div>
                                <strong>Open webmail</strong>
                                <p>Sign in with your ITES email address and your usual password.</p>
                                @if ($image = $guideImages->get('webmail'))
                                    <a href="{{ $image->url() }}" target="_blank" rel="noopener noreferrer" style="display: block; margin-top: 8px;">
                                        <img src="{{ $image->url() }}" alt="{{ $image->label() }}" style="width: 100%; max-height: 240px; object-fit: contain; border: 1px solid var(--border); border-radius: 8px; background: #fff;">
                                    </a>
                                @endif
                            </div>
                        </li>
                        <li>
                            <span class="onboarding-step-index">2</span>
                            <div>
                                <strong>Create an app password</strong>
                                <p>Open your account or security settings and create a new app password named “ITES Reach”. Copy it somewhere safe.</p>
                                @if ($image = $guideImages->get('app_password'))
                                    <a href="{{ $image->url() }}" target="_blank" rel="noopener noreferrer" style="display: block; margin-top: 8px;">
                                        <img src="{{ $image->url() }}" alt="{{ $image->label() }}" style="width: 100%; max-height: 240px; object-fit: contain; border: 1px solid var(--border); border-radius: 8px; background: #fff;">
                                    </a>
                                @endif
                            </div>
                        </li>
                        <li>
                            <span class="onboarding-step-index">3</span>
                            <div>
                                <strong>Paste it here</strong>
                                <p>Return to this page and paste the app password on the next step. The server details are filled in automatically.</p>
                            </div>
                        </li>
                    </ol>

                    <div class="alert alert-info" style="margin: 16px 0 0;">
                        <x-icon name="info" :size="14" />
                        <div>If your mail provider does not offer app passwords, use your normal mailbox password instead.</div>
                    </div>
                </div>
            @else
                <div class="form-section" style="margin-top: 0; padding-top: 0; border-top: 0;">
                    <h3 class="form-section-title">App password</h3>
                    <p class="form-section-description">Paste the app password you created in webmail. ITES Reach uses it to send campaigns from your mailbox and read replies.</p>

                    <dl class="review-grid" style="margin: 10px 0 18px;">
                        <div>
                            <dt>Sender name</dt>
                            <dd>{{ $from_name }}</dd>
                        </div>
                        <div>
                            <dt>Mailbox</dt>
                            <dd>{{ $email }}</dd>
                        </div>
                    </dl>

                    <x-field label="Mailbox app password" name="mailbox_password" required hint="Created in webmail. It is encrypted and never shown again.">
                        <input id="mailbox_password" type="password" class="form-control @error('mailbox_password') is-invalid @enderror" wire:model="mailbox_password" autocomplete="new-password" autofocus>
                    </x-field>

                    @if ($webmailUrl)
                        <p class="muted-small" style="margin: 12px 0 0;">
                            Need a new app password?
                            <a href="{{ $webmailUrl }}" target="_blank" rel="noopener noreferrer" class="record-link" x-on:click="setTimeout(() => $wire.openWebmailSetup(), 400)">Open webmail</a>
                        </p>
                    @endif
                </div>

                <div class="form-section">
                    <details class="form-details">
                        <summary>Add an email signature <span>Optional</span></summary>
                        <div style="margin-top: 14px;">
                            <p class="form-section-description" style="margin: 0 0 10px;">Added automatically to every campaign and repeat email you send, before the unsubscribe footer.</p>
                            @include('livewire.email-accounts.partials.signature-field')
                        </div>
                    </details>
                </div>

                @if (! $mailServerReady)
                    <div class="form-section">
                        <div class="alert alert-warning" style="margin: 0;">
                            <x-icon name="alert-triangle" :size="14" />
                            <div>
                                <strong>The mail server is not configured yet.</strong>
                                Ask an administrator to complete Settings <x-icon name="chevron-right" :size="11" /> Mail server, then come back to finish.
                            </div>
                        </div>
                    </div>
                @endif
            @endif
        @else
            @if ($showWebmailGuide && ! $editing)
                <div class="webmail-guide">
                <div class="webmail-guide-head">
                    <span class="stat-icon stat-icon-teal"><x-icon name="lock" :size="18" /></span>
                    <div>
                        <strong>Use an app password, not your normal login password</strong>
                        <p>An app password lets ITES Reach send from your mailbox and read replies without exposing your main password.</p>
                    </div>
                </div>

                <ol class="onboarding-steps">
                    <li>
                        <span class="onboarding-step-index">1</span>
                        <div>
                            <strong>Open webmail</strong>
                            <p>Sign in with your ITES email address and your usual password.</p>
                            @if ($image = $guideImages->get('webmail'))
                                <a href="{{ $image->url() }}" target="_blank" rel="noopener noreferrer" style="display: block; margin-top: 8px;">
                                    <img src="{{ $image->url() }}" alt="{{ $image->label() }}" style="width: 100%; max-height: 240px; object-fit: contain; border: 1px solid var(--border); border-radius: 8px; background: #fff;">
                                </a>
                            @endif
                        </div>
                    </li>
                    <li>
                        <span class="onboarding-step-index">2</span>
                        <div>
                            <strong>Create an app password</strong>
                            <p>Open your account or security settings and create a new app password named “ITES Reach”. Copy it somewhere safe.</p>
                            @if ($image = $guideImages->get('app_password'))
                                <a href="{{ $image->url() }}" target="_blank" rel="noopener noreferrer" style="display: block; margin-top: 8px;">
                                    <img src="{{ $image->url() }}" alt="{{ $image->label() }}" style="width: 100%; max-height: 240px; object-fit: contain; border: 1px solid var(--border); border-radius: 8px; background: #fff;">
                                </a>
                            @endif
                        </div>
                    </li>
                    <li>
                        <span class="onboarding-step-index">3</span>
                        <div>
                            <strong>Connect your identity</strong>
                            <p>Return to this page and paste your mailbox email and the app password. The server addresses are filled in automatically; after saving, test SMTP and IMAP on your sender card.</p>
                            @if ($image = $guideImages->get('connect'))
                                <a href="{{ $image->url() }}" target="_blank" rel="noopener noreferrer" style="display: block; margin-top: 8px;">
                                    <img src="{{ $image->url() }}" alt="{{ $image->label() }}" style="width: 100%; max-height: 240px; object-fit: contain; border: 1px solid var(--border); border-radius: 8px; background: #fff;">
                                </a>
                            @endif
                        </div>
                    </li>
                </ol>

                <p class="muted-small" style="margin: 0 0 2px;">
                    Opening webmail keeps this page ready. When you return with your app password, the setup form will already be open for you to paste it.
                </p>

                <div class="alert alert-info" style="margin: 0;">
                    <x-icon name="info" :size="14" />
                    <div>If your mail provider does not offer app passwords, use your normal mailbox password. It is encrypted and never shown again.</div>
                </div>
            </div>
            @elseif ($formStep === 1)
                <div class="form-section" style="margin-top: 0; padding-top: 0; border-top: 0;">
                    <h3 class="form-section-title">Mailbox</h3>
                    <p class="form-section-description">Enter the mailbox that will send campaigns and read replies.</p>

                    <div class="form-grid">
                        @if ($canManageServer)
                            <x-field label="Mailbox owner" name="user_id" required hint="The colleague who will send campaigns from this mailbox.">
                                <select class="form-select @error('user_id') is-invalid @enderror" wire:model.live="user_id">
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}">{{ $user->displayName() }} · {{ $user->email }}</option>
                                    @endforeach
                                </select>
                            </x-field>
                        @endif
                        <x-field label="Sender email" name="email" required hint="{{ $canManageServer ? 'The colleague’s mailbox address. It is also the SMTP and IMAP username.' : 'Your own mailbox address. This is the address recipients will reply to.' }}">
                            <input type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email">
                        </x-field>
                        <x-field label="Display name" name="from_name" hint="Taken automatically from the mailbox owner’s profile. Administrators can update it under Users; colleagues can change it in My profile.">
                            <input id="from_name" type="text" class="form-control" value="{{ $from_name }}" readonly aria-readonly="true">
                        </x-field>
                        <x-field label="Mailbox password" name="mailbox_password" :required="$editing === null" hint="{{ $editing ? 'Leave blank to keep the saved password. Re-enter it if you change the sender email.' : 'The mailbox password or app password. It is encrypted and never shown again.' }}">
                            <input type="password" class="form-control @error('mailbox_password') is-invalid @enderror" wire:model="mailbox_password" autocomplete="new-password">
                        </x-field>
                    </div>

                    <div class="stack" style="gap: 9px; margin-top: 12px;">
                        <label class="form-check">
                            <input type="checkbox" wire:model="is_active">
                            <span class="form-check-copy"><strong>Active</strong><small>Inactive mailboxes cannot be selected for new campaigns.</small></span>
                        </label>
                    </div>
                </div>

                @if (! $mailServerReady)
                    <div class="form-section">
                        <div class="alert alert-warning" style="margin: 0;">
                            <x-icon name="alert-triangle" :size="14" />
                            <div>
                                <strong>The mail server is not configured.</strong>
                                An administrator must enter the SMTP and IMAP server addresses under Settings <x-icon name="chevron-right" :size="11" /> Mail server before this mailbox can be saved.
                            </div>
                        </div>
                    </div>
                @endif
            @elseif ($formStep === 2)
                <div class="form-section" style="margin-top: 0; padding-top: 0; border-top: 0;">
                    <h3 class="form-section-title">Email signature</h3>
                    <p class="form-section-description">Added automatically to every campaign and repeat email sent from this mailbox, before the unsubscribe footer. Paste HTML or plain text, or load an HTML file.</p>

                    @include('livewire.email-accounts.partials.signature-field')
                </div>
            @else
                <div class="form-section" style="margin-top: 0; padding-top: 0; border-top: 0;">
                    <h3 class="form-section-title">Review</h3>
                    <p class="form-section-description">Check the details below, then save. You can test SMTP and IMAP from the sender card afterwards.</p>

                    <dl class="review-grid" style="margin-top: 10px;">
                        @if ($canManageServer)
                            <div>
                                <dt>Mailbox owner</dt>
                                <dd>{{ $from_name }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt>Sender email</dt>
                            <dd>{{ $email }}</dd>
                        </div>
                        <div>
                            <dt>Sender name</dt>
                            <dd>{{ $from_name }}</dd>
                        </div>
                        <div>
                            <dt>Password</dt>
                            <dd>{{ $mailbox_password !== '' ? 'New password will be saved' : ($editing ? 'Saved password kept' : 'Not entered') }}</dd>
                        </div>
                        <div>
                            <dt>Status</dt>
                            <dd>{{ $is_active ? 'Active' : 'Inactive' }}</dd>
                        </div>
                    </dl>

                    <div class="signature-preview">
                        <div class="signature-preview-head">
                            <span class="signature-preview-label">Signature preview</span>
                            @if (trim($signature) !== '')
                                <span class="badge">{{ \App\Support\EmailBody::looksLikeHtml($signature) ? 'HTML' : 'Plain text' }}</span>
                            @endif
                        </div>

                        @if (trim($signature) !== '')
                            <div class="signature-preview-body">{!! $signaturePreview !!}</div>
                        @else
                            <p class="muted-small" style="margin: 0;">No signature yet. You can add one now by going back, or later by editing this account.</p>
                        @endif
                    </div>

                    <div class="alert {{ $mailServerReady ? 'alert-success' : 'alert-warning' }}" style="margin: 14px 0 0;">
                        <x-icon :name="$mailServerReady ? 'check' : 'alert-triangle'" :size="14" />
                        <div>
                            @if ($mailServerReady)
                                <strong>Server settings are ready.</strong>
                                @if ($mailDefaults)
                                    SMTP {{ $mailDefaults['smtp_host'] }}:{{ $mailDefaults['smtp_port'] }} · IMAP {{ $mailDefaults['imap_host'] }}:{{ $mailDefaults['imap_port'] }}
                                @endif
                            @else
                                <strong>The mail server is not configured yet.</strong>
                                An administrator must complete Settings <x-icon name="chevron-right" :size="11" /> Mail server before this mailbox can be saved.
                            @endif
                        </div>
                    </div>
                </div>
            @endif
        @endif

        <x-slot:footer>
            @if ($onboardingWizard)
                @if ($setupStep > 1)
                    <button type="button" class="button button-secondary" wire:click="previousSetupStep">
                        <x-icon name="chevron-left" :size="14" />
                        Back
                    </button>
                @endif

                @if ($setupStep === 1)
                    <button type="button" class="button button-primary" wire:click="nextSetupStep" wire:loading.attr="disabled" wire:target="nextSetupStep">
                        <span wire:loading.remove wire:target="nextSetupStep" class="inline">
                            Continue
                            <x-icon name="chevron-right" :size="14" />
                        </span>
                        <span wire:loading wire:target="nextSetupStep" class="inline">
                            <span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span>
                            Checking…
                        </span>
                    </button>
                @elseif ($setupStep === 2)
                    <button type="button" class="button button-secondary" wire:click="nextSetupStep">
                        <x-icon name="check" :size="14" />
                        I have my app password
                    </button>

                    @if ($webmailUrl)
                        <a href="{{ $webmailUrl }}" target="_blank" rel="noopener noreferrer" class="button button-primary"
                            x-on:click="setTimeout(() => $wire.openWebmailSetup(), 400)">
                            <x-icon name="external-link" :size="14" />
                            Open webmail
                        </a>
                    @else
                        <button type="button" class="button button-primary" wire:click="nextSetupStep">
                            Continue
                            <x-icon name="chevron-right" :size="14" />
                        </button>
                    @endif
                @else
                    <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save" @disabled(! $mailServerReady)>
                        <span wire:loading.remove wire:target="save" class="inline">
                            <x-icon name="check" :size="14" />
                            Finish setup
                        </span>
                        <span wire:loading wire:target="save" class="inline">
                            <span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span>
                            Saving…
                        </span>
                    </button>
                @endif
            @else
                <button type="button" class="button button-secondary" wire:click="closeForm">Cancel</button>

                @if ($showWebmailGuide && ! $editing)
                    @if ($webmailUrl)
                        <a href="{{ $webmailUrl }}" target="_blank" rel="noopener noreferrer" class="button button-primary"
                            x-on:click="setTimeout(() => $wire.openWebmailSetup(), 800)">
                            <x-icon name="external-link" :size="14" />
                            Open webmail
                        </a>
                    @endif
                    <button type="button" class="button button-secondary" wire:click="continueToIdentityForm">
                        <x-icon name="check" :size="14" />
                        I have my app password
                    </button>
                @else
                    @if ($formStep > 1)
                        <button type="button" class="button button-secondary" wire:click="previousFormStep">
                            <x-icon name="chevron-left" :size="14" />
                            Back
                        </button>
                    @endif

                    @if ($formStep < 3)
                        <button type="button" class="button button-primary" wire:click="nextFormStep" wire:loading.attr="disabled" wire:target="nextFormStep">
                            <span wire:loading.remove wire:target="nextFormStep" class="inline">
                                Continue
                                <x-icon name="chevron-right" :size="14" />
                            </span>
                            <span wire:loading wire:target="nextFormStep" class="inline">
                                <span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span>
                                Checking…
                            </span>
                        </button>
                    @else
                        <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save" @disabled(! $mailServerReady)>
                            <span wire:loading.remove wire:target="save" class="inline"><x-icon name="check" :size="14" /> {{ $editing ? 'Save changes' : ($canManageServer ? 'Add account' : 'Create identity') }}</span>
                            <span wire:loading wire:target="save" class="inline"><span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span> Saving…</span>
                        </button>
                    @endif
                @endif
            @endif
        </x-slot:footer>
    </x-modal>

    @if ($canManageGuides)
        <x-modal
            :show="$showGuideImages"
            close="closeGuideImages"
            title="Mailbox setup guide images"
            description="Upload the screenshots colleagues see while connecting their mailbox. PNG, JPG or WebP, up to 4 MB each. Hide any real passwords or private email content before uploading."
            size="wide"
        >
            <div class="stack" style="gap: 14px;">
                @foreach (\App\Models\MailboxGuideImage::SLOTS as $slot => $label)
                    <div class="form-section" style="margin: 0;">
                        <div class="inline" style="justify-content: space-between; width: 100%;">
                            <strong style="font-size: 11.5px; color: var(--ink);">{{ $loop->iteration }}. {{ $label }}</strong>
                            @if ($guideImages->has($slot))
                                <button type="button" class="link-button" wire:click="removeGuide('{{ $slot }}')" wire:confirm="Remove this guide image?">Remove</button>
                            @endif
                        </div>

                        @if ($image = $guideImages->get($slot))
                            <img src="{{ $image->url() }}" alt="{{ $label }}" style="width: 100%; max-height: 220px; object-fit: contain; border: 1px solid var(--border); border-radius: 8px; background: #fff; margin-top: 8px;">
                            <p class="muted-small" style="margin: 6px 0 0;">{{ $image->original_name }}</p>
                        @else
                            <p class="muted-small" style="margin: 6px 0 0;">No image uploaded yet. Add a screenshot so colleagues can follow the exact steps.</p>
                        @endif

                        <div class="inline" style="gap: 8px; margin-top: 9px; align-items: flex-start;">
                            <div style="flex: 1; min-width: 0;">
                                <input type="file" class="form-control" wire:model="guideUploads.{{ $slot }}" accept="image/png,image/jpeg,image/webp">
                                @error('guideUploads.'.$slot) <p class="field-error">{{ $message }}</p> @enderror
                            </div>
                            <button type="button" class="button button-secondary button-small" wire:click="uploadGuide('{{ $slot }}')" wire:loading.attr="disabled" wire:target="uploadGuide('{{ $slot }}')">
                                <x-icon name="upload" :size="13" />
                                Upload
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <x-slot:footer>
                <button type="button" class="button button-primary" wire:click="closeGuideImages">Done</button>
            </x-slot:footer>
        </x-modal>
    @endif
</div>
