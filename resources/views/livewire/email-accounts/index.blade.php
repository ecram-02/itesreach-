<div>
    <x-page-header
        eyebrow="Outreach"
        :title="$canManageServer ? 'Sending accounts' : 'Sender identities'"
        :description="$canManageServer
            ? 'SOGo SMTP and IMAP mailboxes used for outreach and reply detection. Test both connections after configuring an account; production sending is never assumed to work without a successful test.'
            : 'Use the shared mail server configured by your administrator. Add your own sender email and display name, then test the connection before using it in a campaign.'"
    >
        <x-slot:actions>
            @can('create', App\Models\EmailAccount::class)
                <button type="button" class="button button-primary" wire:click="openCreate">
                    <x-icon name="plus" :size="14" />
                    {{ $canManageServer ? 'New sending account' : 'Add my sender identity' }}
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    @if (! $canManageServer && ! $mailServerReady)
        <div class="alert alert-warning" style="margin-bottom: 18px;">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>The shared mail server is not configured yet.</strong>
                Ask an administrator to set the SMTP and IMAP host under <strong>Settings → Mail server</strong> before adding your sender identity.
            </div>
        </div>
    @else
        <div class="alert alert-warning" style="margin-bottom: 18px;">
            <x-icon name="alert-triangle" :size="15" />
            <div>
                <strong>Credentials are stored encrypted.</strong>
                SMTP is used to send campaigns; IMAP is used to detect replies. Live connection status is only shown after an actual test from this page. Do not launch campaigns until both tests succeed.
            </div>
        </div>
    @endif

    @if ($accounts->isEmpty())
        <x-panel>
            <x-empty-state
                icon="server"
                :title="$canManageServer ? 'No sending accounts configured' : 'No sender identity yet'"
                :description="$canManageServer
                    ? 'Add the SOGo mailbox that campaigns will send from. SMTP and IMAP credentials are required for full outreach and reply tracking.'
                    : 'Add your sender email and display name. The server details and limits come from the shared configuration.'"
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
                        <div class="inline" style="width:100%; justify-content: space-between; align-items:flex-start; gap:12px;">
                            <div class="record-identity">
                                <span class="stat-icon stat-icon-blue" style="width:38px;height:38px;flex-basis:38px;border-radius:9px;"><x-icon name="server" :size="17" /></span>
                                <span class="record-identity-copy">
                                    <strong style="font-size:12.5px;">
                                        {{ $account->name }}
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
                                    <button type="button" class="button button-secondary button-small" wire:click="toggleActive({{ $account->id }})">{{ $account->is_active ? 'Disable' : 'Enable' }}</button>
                                    <button type="button" class="button button-ghost button-small button-icon" wire:click="openEdit({{ $account->id }})" aria-label="Edit {{ $account->name }}"><x-icon name="edit" :size="14" /></button>
                                    @can('delete', $account)
                                        <x-confirm-button action="delete" :params="$account->id" title="Delete this sending account?" message="Accounts with campaigns or messages cannot be deleted. Disable them instead to preserve history." confirm-label="Delete account" icon="trash" class="button button-ghost button-small button-icon"><span class="sr-only">Delete</span></x-confirm-button>
                                    @endcan
                                @endcan
                            </div>
                        </div>

                        <div class="meta-grid" style="margin-top: 13px;">
                            <div class="meta-card">
                                <small>Status</small>
                                <strong>{{ $account->is_active ? 'Active' : 'Disabled' }}</strong>
                            </div>
                            <div class="meta-card">
                                <small>SMTP</small>
                                @if ($account->smtp_status === 'connected')
                                    <strong style="color: var(--green);">Connected</strong>
                                @elseif ($account->smtp_status === 'failed')
                                    <strong style="color: var(--red);">Failed</strong>
                                @else
                                    <strong>Not tested</strong>
                                @endif
                                <span>{{ $account->smtp_host }}:{{ $account->smtp_port }} · {{ strtoupper($account->smtp_encryption) }}</span>
                            </div>
                            <div class="meta-card">
                                <small>IMAP</small>
                                @if ($account->imap_status === 'connected')
                                    <strong style="color: var(--green);">Connected</strong>
                                @elseif ($account->imap_status === 'failed')
                                    <strong style="color: var(--red);">Failed</strong>
                                @else
                                    <strong>Not tested</strong>
                                @endif
                                <span>{{ $account->imap_host }}:{{ $account->imap_port }} · {{ $account->imap_folder }}</span>
                            </div>
                            <div class="meta-card">
                                <small>Daily limit</small>
                                <strong>{{ number_format($account->daily_limit) }} / day</strong>
                                <span>{{ $account->per_minute_limit }} per minute</span>
                            </div>
                            <div class="meta-card">
                                <small>Last activity</small>
                                <strong>{{ $account->last_smtp_tested_at?->diffForHumans(short: true) ?? 'Never tested' }}</strong>
                                <span>SMTP test</span>
                            </div>
                            <div class="meta-card">
                                <small>Mailbox sync</small>
                                <strong>{{ $account->last_imap_synced_at?->diffForHumans(short: true) ?? 'Never synced' }}</strong>
                                <span>IMAP</span>
                            </div>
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
        :title="$canManageServer
            ? ($editing ? 'Edit sending account' : 'New sending account')
            : ($editing ? 'Edit sender identity' : 'New sender identity')"
        :description="$canManageServer
            ? 'The mailbox must support SMTP submission and IMAP access. Passwords are encrypted at rest.'
            : ($useSharedCredentials
                ? 'Choose the sender email and display name your contacts will see. The administrator-managed mailbox credentials are applied automatically.'
                : 'Choose the sender email and display name your contacts will see, then enter your mailbox password. The SMTP and IMAP server details are applied automatically.')"
        size="wide"
    >
        <div class="form-section">
            <h3 class="form-section-title">Sender identity</h3>
            <div class="form-grid">
                <x-field label="Account name" name="name" required hint="Internal label, for example “My outreach mailbox”.">
                    <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name">
                </x-field>
                <x-field label="Sender email" name="email" required hint="{{ $canManageServer ? '' : ($useSharedCredentials ? 'The address recipients will see. The authenticated sending mailbox is managed centrally.' : 'Use your ITES mailbox address. It becomes the SMTP and IMAP username.') }}">
                    <input type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email">
                </x-field>
                <x-field label="Display name" name="from_name" required hint="Shown in the recipient's inbox.">
                    <input type="text" class="form-control @error('from_name') is-invalid @enderror" wire:model="from_name">
                </x-field>
                <x-field label="Reply-to" name="reply_to" optional>
                    <input type="email" class="form-control @error('reply_to') is-invalid @enderror" wire:model="reply_to">
                </x-field>
            </div>

            @if (! $canManageServer)
                <label class="form-check" style="margin-top: 12px;">
                    <input type="checkbox" wire:model="is_active">
                    <span class="form-check-copy"><strong>Active</strong><small>Inactive identities cannot be selected for new campaigns.</small></span>
                </label>
            @endif
        </div>

        @if (! $canManageServer && $useSharedCredentials)
            <div class="form-section">
                <div class="alert alert-success" style="margin: 0;">
                    <x-icon name="shield" :size="14" />
                    <div>
                        <strong>Central mailbox configured.</strong>
                        Your administrator manages the authenticated SMTP and IMAP mailbox. You only need to choose the sender email and display name; no password is required here. If sending from this address is rejected, contact the mail administrator to confirm that it is an authorised sender.
                    </div>
                </div>
            </div>
        @endif

        @if (! $canManageServer && ! $useSharedCredentials)
            <div class="form-section">
                <h3 class="form-section-title">Mailbox password</h3>
                <div class="alert alert-info" style="margin-bottom: 12px;">
                    <x-icon name="info" :size="14" />
                    <div>The server host, ports and encryption are managed by your administrator. Enter the password for your own mailbox.</div>
                </div>
                <div class="form-grid">
                    <x-field label="SMTP password" name="smtp_password" :required="! $editing" hint="{{ $editing ? 'Leave blank to keep the current password.' : 'Stored encrypted.' }}">
                        <input type="password" class="form-control @error('smtp_password') is-invalid @enderror" wire:model="smtp_password" autocomplete="new-password">
                    </x-field>
                    <x-field label="IMAP password" name="imap_password" :required="! $editing" hint="{{ $editing ? 'Leave blank to keep the current password.' : 'Usually the same mailbox password.' }}">
                        <input type="password" class="form-control @error('imap_password') is-invalid @enderror" wire:model="imap_password" autocomplete="new-password">
                    </x-field>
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
                <x-field label="SMTP username" name="smtp_username" required>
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
                <x-field label="IMAP username" name="imap_username" required>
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
            </div>
        </div>
        @endif

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeForm">Cancel</button>
            <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save" class="inline"><x-icon name="check" :size="14" /> {{ $canManageServer ? ($editing ? 'Save account' : 'Create account') : ($editing ? 'Save identity' : 'Create identity') }}</span>
                <span wire:loading wire:target="save" class="inline"><span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span> Saving…</span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
