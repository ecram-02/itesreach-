<div>
    <x-page-header
        eyebrow="Your account"
        title="My profile"
        description="Manage the name recipients see, your account details and the credentials used to access ITES Reach."
    />

    <div class="form-shell">
        <div class="stack">
            <x-panel title="Personal details" description="These details appear on campaigns you own and in the activity timeline.">
                <form wire:submit="updateProfile">
                    <div class="form-grid">
                        <x-field label="Full name" name="name" required hint="Used for your account and team records.">
                            <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name" autocomplete="name">
                        </x-field>

                        <x-field label="Display name" name="display_name" required hint="Shown to recipients when you send campaigns. Your sending identity updates automatically.">
                            <input type="text" class="form-control @error('display_name') is-invalid @enderror" wire:model="display_name" autocomplete="nickname">
                        </x-field>

                        <x-field label="Email address" name="email" required hint="Used to sign in and receive account notices.">
                            <input type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email" autocomplete="email" inputmode="email">
                        </x-field>

                        <x-field label="Job title" name="job_title" optional>
                            <input type="text" class="form-control @error('job_title') is-invalid @enderror" wire:model="job_title" placeholder="e.g. Outreach Officer">
                        </x-field>

                        <x-field label="Phone number" name="phone" optional>
                            <input type="tel" class="form-control @error('phone') is-invalid @enderror" wire:model="phone" autocomplete="tel">
                        </x-field>

                        <x-field label="Timezone" name="timezone" class="field-full" hint="Sending windows and reporting periods use your local time.">
                            <select class="form-select @error('timezone') is-invalid @enderror" wire:model="timezone">
                                @foreach ($timezones as $timezone)
                                    <option value="{{ $timezone }}">{{ $timezone }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="button button-primary" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="updateProfile" class="inline">
                                <x-icon name="check" :size="14" />
                                Save profile
                            </span>
                            <span wire:loading wire:target="updateProfile" class="inline">
                                <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                                Saving…
                            </span>
                        </button>
                    </div>
                </form>
            </x-panel>

            <x-panel title="Password" description="Choose a strong, unique password of at least 10 characters.">
                <form wire:submit="updatePassword">
                    <div class="form-grid">
                        <x-field label="Current password" name="current_password" class="field-full" required>
                            <input type="password" class="form-control @error('current_password') is-invalid @enderror" wire:model="current_password" autocomplete="current-password">
                        </x-field>

                        <x-field label="New password" name="password" required hint="Upper and lower case letters and at least one number.">
                            <input type="password" class="form-control @error('password') is-invalid @enderror" wire:model="password" autocomplete="new-password">
                        </x-field>

                        <x-field label="Confirm new password" name="password_confirmation" required>
                            <input type="password" class="form-control" wire:model="password_confirmation" autocomplete="new-password">
                        </x-field>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="button button-secondary" wire:loading.attr="disabled">
                            <x-icon name="lock" :size="14" />
                            Change password
                        </button>
                    </div>
                </form>
            </x-panel>
        </div>

        <div class="stack">
            <x-panel title="Account">
                <div style="display:flex; align-items:center; gap:13px; margin-bottom:14px;">
                    <span class="avatar avatar-teal avatar-large" style="width:48px; height:48px; flex-basis:48px; font-size:13px;">{{ auth()->user()->initials() }}</span>
                    <div style="min-width:0;">
                        <div class="text-strong" style="font-size:12px;">{{ auth()->user()->displayName() }}</div>
                        <div class="muted-small">{{ auth()->user()->roleLabel() }}</div>
                    </div>
                </div>
                <dl class="detail-list">
                    <div class="detail-row">
                        <dt>Member since</dt>
                        <dd>{{ auth()->user()->created_at?->format('j M Y') }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Last sign in</dt>
                        <dd>{{ auth()->user()->last_login_at?->diffForHumans() ?? 'First session' }}</dd>
                    </div>
                    <div class="detail-row">
                        <dt>Status</dt>
                        <dd><x-status-pill tone="success" label="Active" /></dd>
                    </div>
                </dl>
            </x-panel>

            <x-panel title="Access & security">
                <ul class="two-column-list" style="grid-template-columns: minmax(0,1fr);">
                    <li><span>Dashboard</span><strong>Enabled</strong></li>
                    <li><span>Outreach modules</span><strong>{{ auth()->user()->getAllPermissions()->count() }} permissions</strong></li>
                    <li><span>Audit trail</span><strong>Recorded</strong></li>
                </ul>
                <p class="muted-small" style="margin: 12px 0 0;">
                    Access is governed by your assigned role. Contact an administrator if you need additional permissions.
                </p>
            </x-panel>
        </div>
    </div>
</div>
