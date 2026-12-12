<div>
    <x-page-header
        eyebrow="Outreach"
        :title="$canManageServer ? 'Sending accounts' : 'Sender identities'"
        :description="$canManageServer
            ? 'Add each colleague’s mailbox, or offer one mailbox as the shared team channel.'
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
                <strong>The central mail server is not connected yet.</strong>
                Ask an administrator to enter the SMTP and IMAP server addresses under <strong>Settings <x-icon name="chevron-right" :size="11" /> Mail server</strong> before adding an identity.
            </div>
        </div>
    @endif

    @if ($accounts->isEmpty())
        <x-panel>
            <x-empty-state
                icon="server"
                :title="$canManageServer ? 'No sending identities configured' : 'No sender identity yet'"
                :description="$canManageServer
                    ? 'Add a mailbox with its own SMTP and IMAP credentials so replies are tracked correctly.'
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
                                        @if ($account->is_central)<span class="badge badge-teal">Central channel</span>@endif
                                        @if ($account->is_default)<span class="badge badge-blue">Default</span>@endif
                                        @if ($account->user_id === null)
                                            <span class="badge">Shared</span>
                                        @else
                                            <span class="badge badge-teal">{{ $account->isOwnedBy(auth()->user()) ? 'Mine' : ($account->user?->name ?? 'Team member') }}</span>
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
                                    @if ($canManageServer && $account->is_active && ($account->user_id === null || $account->is_central))
                                        <button type="button" class="button button-secondary button-small" wire:click="toggleCentralChannel({{ $account->id }})">
                                            <x-icon name="users" :size="12" />
                                            {{ $account->is_central ? 'Switch off team channel' : 'Offer to team' }}
                                        </button>
                                    @endif
                                    <button type="button" class="button button-secondary button-small" wire:click="toggleActive({{ $account->id }})">{{ $account->is_active ? 'Disable' : 'Enable' }}</button>
                                    <button type="button" class="button button-ghost button-small button-icon" wire:click="openEdit({{ $account->id }})" aria-label="Edit {{ $account->name }}"><x-icon name="edit" :size="14" /></button>
                                    @can('delete', $account)
                                        <x-confirm-button action="delete" :params="$account->id" title="Delete this sending account?" message="Accounts with campaigns or messages cannot be deleted. Disable them instead to preserve history." confirm-label="Delete account" icon="trash" class="button button-ghost button-small button-icon"><span class="sr-only">Delete</span></x-confirm-button>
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

    <x-modal
        :show="$showForm"
        close="closeForm"
        :title="$showWebmailGuide && ! $editing
            ? 'Connect your mailbox'
            : ($canManageServer
                ? ($editing ? 'Edit mailbox identity' : 'New mailbox identity')
                : ($editing ? 'Edit sender identity' : 'Add my sender identity'))"
        :description="$showWebmailGuide && ! $editing
            ? 'Create a mailbox app password first, then come back to connect your sender identity.'
            : ($canManageServer
                ? 'Use the colleague’s own mailbox credentials so outgoing email is sent from them and replies are found in their inbox. Passwords are encrypted at rest.'
                : 'Use your own mailbox. Email is sent from this address and replies are read from the same inbox. Your password is encrypted and never shown again.')"
        size="wide"
    >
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
        @endif

        @if (! $showWebmailGuide || $editing)
        <div class="form-section">
            <h3 class="form-section-title">Sender identity</h3>
            <div class="form-grid">
                @if ($canManageServer)
                    <x-field label="Assigned to" name="user_id" optional hint="Choose a colleague so this mailbox appears in their campaign wizard. Leave blank for administrator-only sending or for a central team channel.">
                        <select class="form-select @error('user_id') is-invalid @enderror" wire:model="user_id" @disabled($is_central)>
                            <option value="">Shared · administrators only</option>
                            @foreach ($users as $user)
                                <option value="{{ $user->id }}">{{ $user->name }} · {{ $user->email }}</option>
                            @endforeach
                        </select>
                    </x-field>
                @endif
                <x-field label="Account name" name="name" required hint="Internal label, for example “My outreach mailbox”.">
                    <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name">
                </x-field>
                <x-field label="Sender email" name="email" required hint="{{ $canManageServer ? 'The mailbox address used for SMTP and IMAP.' : 'Your own mailbox address. This is the address recipients will reply to.' }}">
                    <input type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email">
                </x-field>
                <x-field label="Display name" name="from_name" required hint="Shown in the recipient's inbox.">
                    <input type="text" class="form-control @error('from_name') is-invalid @enderror" wire:model="from_name">
                </x-field>
                <x-field label="Reply-to" name="reply_to" optional>
                    <input type="email" class="form-control @error('reply_to') is-invalid @enderror" wire:model="reply_to">
                </x-field>
                @if (! $canManageServer)
                    <x-field label="Mailbox password" name="mailbox_password" :required="$editing === null || $editing->credential_source === 'shared'" hint="Your mailbox password or app password. Your email is the username for both SMTP and IMAP. Leave blank when editing to keep the saved password; re-enter it if you change the sender email.">
                        <input type="password" class="form-control @error('mailbox_password') is-invalid @enderror" wire:model="mailbox_password" autocomplete="new-password">
                    </x-field>
                @endif
            </div>

            @if (! $canManageServer)
                <label class="form-check" style="margin-top: 12px;">
                    <input type="checkbox" wire:model="is_active">
                    <span class="form-check-copy"><strong>Active</strong><small>Inactive identities cannot be selected for new campaigns.</small></span>
                </label>
            @endif
        </div>

        @if (! $canManageServer)
            <div class="form-section">
                <div class="alert {{ $mailServerReady ? 'alert-success' : 'alert-warning' }}" style="margin: 0;">
                    <x-icon :name="$mailServerReady ? 'shield' : 'alert-triangle'" :size="14" />
                    <div>
                        @if ($mailServerReady)
                            <strong>Your own mailbox, centrally connected.</strong>
                            The server address comes from your administrator. Your email address is the username for both SMTP and IMAP, and your app password is the password. You do not need to enter server addresses here. Your password connects only your mailbox, so recipients see your address and replies land in your inbox.
                            @if ($mailDefaults)
                                <div class="account-status-line" style="margin-top: 8px; gap: 6px 16px;">
                                    <span><strong>SMTP</strong> {{ $mailDefaults['smtp_host'] }}:{{ $mailDefaults['smtp_port'] }} · {{ strtoupper($mailDefaults['smtp_encryption']) }}</span>
                                    <span><strong>IMAP</strong> {{ $mailDefaults['imap_host'] }}:{{ $mailDefaults['imap_port'] }} · {{ strtoupper($mailDefaults['imap_encryption']) }} · {{ $mailDefaults['imap_folder'] }}</span>
                                </div>
                            @endif
                        @else
                            <strong>The central server is not configured.</strong>
                            An administrator must enter the SMTP and IMAP server addresses under Settings <x-icon name="chevron-right" :size="11" /> Mail server before this identity can be saved.
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if ($canManageServer)

        <div class="form-section">
            <h3 class="form-section-title">SMTP sending</h3>
            <div class="form-grid">
                <x-field label="SMTP host" name="smtp_host" required>
                    <input type="text" class="form-control @error('smtp_host') is-invalid @enderror" wire:model="smtp_host" placeholder="mail.example.com">
                </x-field>
                <x-field label="Port" name="smtp_port" required>
                    <input type="number" class="form-control @error('smtp_port') is-invalid @enderror" wire:model="smtp_port">
                </x-field>
                <x-field label="Encryption" name="smtp_encryption" required>
                    <select class="form-select" wire:model="smtp_encryption">
                        <option value="tls">STARTTLS (587)</option>
                        <option value="ssl">SSL/TLS (465)</option>
                        <option value="none">None (not recommended)</option>
                    </select>
                </x-field>
                <x-field label="SMTP username" name="smtp_username" required hint="For a personal identity, use the colleague’s mailbox address so email is authenticated as them.">
                    <input type="text" class="form-control @error('smtp_username') is-invalid @enderror" wire:model="smtp_username" autocomplete="off">
                </x-field>
                <x-field label="SMTP password" name="smtp_password" :required="! $editing" hint="{{ $editing ? 'Leave blank to keep the current password.' : 'Stored encrypted.' }}">
                    <input type="password" class="form-control @error('smtp_password') is-invalid @enderror" wire:model="smtp_password" autocomplete="new-password">
                </x-field>
            </div>
        </div>

        <div class="form-section">
            <h3 class="form-section-title">IMAP reply detection</h3>
            <div class="form-grid">
                <x-field label="IMAP host" name="imap_host" required>
                    <input type="text" class="form-control @error('imap_host') is-invalid @enderror" wire:model="imap_host" placeholder="mail.example.com">
                </x-field>
                <x-field label="Port" name="imap_port" required>
                    <input type="number" class="form-control @error('imap_port') is-invalid @enderror" wire:model="imap_port">
                </x-field>
                <x-field label="Encryption" name="imap_encryption" required>
                    <select class="form-select" wire:model="imap_encryption">
                        <option value="ssl">SSL/TLS (993)</option>
                        <option value="tls">STARTTLS (143)</option>
                        <option value="none">None (not recommended)</option>
                    </select>
                </x-field>
                <x-field label="Folder" name="imap_folder" required>
                    <input type="text" class="form-control @error('imap_folder') is-invalid @enderror" wire:model="imap_folder" placeholder="INBOX">
                </x-field>
                <x-field label="IMAP username" name="imap_username" required hint="Must be the same personal mailbox so replies to that colleague are imported.">
                    <input type="text" class="form-control @error('imap_username') is-invalid @enderror" wire:model="imap_username" autocomplete="off">
                </x-field>
                <x-field label="IMAP password" name="imap_password" :required="! $editing" hint="{{ $editing ? 'Leave blank to keep the current password.' : 'Stored encrypted.' }}">
                    <input type="password" class="form-control @error('imap_password') is-invalid @enderror" wire:model="imap_password" autocomplete="new-password">
                </x-field>
            </div>
        </div>

        <div class="form-section">
            <h3 class="form-section-title">Limits and availability</h3>
            <div class="form-grid form-grid-3">
                <x-field label="Daily limit" name="daily_limit" required hint="Global limit also applies.">
                    <input type="number" min="1" class="form-control" wire:model="daily_limit">
                </x-field>
                <x-field label="Per minute" name="per_minute_limit" required>
                    <input type="number" min="1" class="form-control" wire:model="per_minute_limit">
                </x-field>
                <x-field label="Concurrency" name="max_concurrency" required>
                    <input type="number" min="1" max="10" class="form-control" wire:model="max_concurrency">
                </x-field>
            </div>
            <div class="stack" style="gap: 9px; margin-top: 12px;">
                <label class="form-check">
                    <input type="checkbox" wire:model="is_active">
                    <span class="form-check-copy"><strong>Active</strong><small>Inactive accounts cannot launch or receive campaign sends.</small></span>
                </label>
                <label class="form-check">
                    <input type="checkbox" wire:model="is_default">
                    <span class="form-check-copy"><strong>Default account</strong><small>Preselected when creating a campaign.</small></span>
                </label>
                <label class="form-check">
                    <input type="checkbox" wire:model="is_central">
                    <span class="form-check-copy"><strong>Offer as the central team channel</strong><small>Every colleague can choose this mailbox when sending a campaign, but only administrators can edit or test it. Turning this off hides it from the team immediately.</small></span>
                </label>
            </div>
        </div>
        @endif
        @endif

        <x-slot:footer>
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
                <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled" @disabled(! $canManageServer && ! $mailServerReady)>
                    <span wire:loading.remove wire:target="save" class="inline"><x-icon name="check" :size="14" /> {{ $canManageServer ? ($editing ? 'Save account' : 'Create account') : ($editing ? 'Save identity' : 'Create identity') }}</span>
                    <span wire:loading wire:target="save" class="inline"><span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span> Saving…</span>
                </button>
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
