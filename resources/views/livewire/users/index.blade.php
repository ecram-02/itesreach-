<div>
    <x-page-header
        eyebrow="Administration"
        title="Users"
        description="People with access to ITES Reach. Roles determine what each person can see and do; deactivating an account blocks sign-in without deleting its history."
    >
        <x-slot:actions>
            @can('users.manage')
                <div class="action-group">
                    <button type="button" class="button button-primary" wire:click="openInvite">
                        <x-icon name="mail" :size="14" />
                        Invite colleagues
                    </button>
                    <button type="button" class="button button-secondary" wire:click="openCreate">
                        <x-icon name="plus" :size="14" />
                        New user
                    </button>
                </div>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-panel flush>
        <div class="table-toolbar">
            <div class="table-toolbar-left">
                <label class="table-search">
                    <x-icon name="search" :size="14" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name, email or job title…" aria-label="Search users">
                </label>
                <select class="filter-select" wire:model.live="role" aria-label="Filter by role">
                    <option value="">All roles</option>
                    @foreach ($roles as $roleName)
                        <option value="{{ $roleName }}">{{ $roleName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="table-toolbar-right">
                <span class="counter"><strong>{{ $users->total() }}</strong> {{ Str::plural('user', $users->total()) }}</span>
            </div>
        </div>

        @if ($users->isEmpty())
            <x-empty-state icon="user" title="No users match" description="Try a different search or role filter." />
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="row-number-header">#</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last sign-in</th>
                            <th>Added</th>
                            <th class="row-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr wire:key="user-{{ $user->id }}">
                                <td class="row-number-cell">{{ $loop->iteration }}</td>
                                <td>
                                    <div class="record-identity">
                                        <span class="avatar avatar-teal">{{ $user->initials() }}</span>
                                        <span class="record-identity-copy">
                                            <span class="cell-title">{{ $user->displayName() }} @if ($user->id === auth()->id())<span class="badge badge-blue">You</span>@endif</span>
                                            <small>{{ $user->email }}{{ $user->job_title ? ' · '.$user->job_title : '' }}</small>
                                        </span>
                                    </div>
                                </td>
                                <td><span class="badge">{{ $user->roleLabel() }}</span></td>
                                <td>
                                    @php($invitation = $user->latestInvitation)
                                    @if (! $user->is_active)
                                        <x-status-pill tone="muted" label="Inactive" />
                                    @elseif ($user->last_login_at)
                                        <x-status-pill tone="success" label="Active" />
                                    @elseif ($invitation?->isPending())
                                        <x-status-pill tone="warning" label="Invite pending" />
                                    @elseif ($invitation && ! $invitation->isAccepted() && $invitation->isExpired())
                                        <x-status-pill tone="muted" label="Invite expired" />
                                    @else
                                        <x-status-pill tone="success" label="Active" />
                                    @endif
                                </td>
                                <td class="numeric">{{ $user->last_login_at?->diffForHumans(short: true) ?? 'Never' }}</td>
                                <td class="numeric">{{ $user->created_at?->format('j M Y') }}</td>
                                <td class="row-actions">
                                    <div class="action-group" style="justify-content: flex-end;">
                                        @can('users.manage')
                                            <button type="button" class="button button-ghost button-small" wire:click="toggleActive({{ $user->id }})">{{ $user->is_active ? 'Deactivate' : 'Activate' }}</button>
                                            <button type="button" class="button button-ghost button-small button-icon" wire:click="openEdit({{ $user->id }})" aria-label="Edit {{ $user->name }}"><x-icon name="edit" :size="14" /></button>
                                            @can('delete', $user)
                                                <x-confirm-button action="delete" :params="$user->id" title="Delete this user?" message="The account will be removed. Campaign and message history remains attributed to the user where possible." confirm-label="Delete user" icon="trash" class="button button-ghost button-small button-icon"><span class="sr-only">Delete</span></x-confirm-button>
                                            @endcan
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="pagination-wrapper">
                {{ $users->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showForm" close="closeForm" :title="$editing ? 'Edit user' : 'New user'" description="Passwords must be at least 12 characters. Users can change their own password from their profile." size="wide">
        <div class="form-grid">
            <x-field label="Full name" name="name" required>
                <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name">
            </x-field>
            <x-field label="Display name" name="display_name" required hint="Shown to recipients and across outreach. The colleague can change it from My profile.">
                <input type="text" class="form-control @error('display_name') is-invalid @enderror" wire:model="display_name">
            </x-field>
            <x-field label="Email address" name="email" required>
                <input type="email" class="form-control @error('email') is-invalid @enderror" wire:model="email">
            </x-field>
            <x-field label="Job title" name="job_title" optional>
                <input type="text" class="form-control" wire:model="job_title">
            </x-field>
            <x-field label="Phone" name="phone" optional>
                <input type="text" class="form-control" wire:model="phone">
            </x-field>
            <x-field label="Role" name="userRole" required hint="Controls navigation and actions.">
                <select class="form-select" wire:model="userRole">
                    @foreach ($roles as $roleName)
                        <option value="{{ $roleName }}">{{ $roleName }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Timezone" name="timezone" required>
                <select class="form-select" wire:model="timezone">
                    @foreach (timezone_identifiers_list() as $zone)
                        <option value="{{ $zone }}">{{ $zone }}</option>
                    @endforeach
                </select>
            </x-field>
            <x-field label="Password" name="password" :required="! $editing" hint="{{ $editing ? 'Leave blank to keep the current password.' : 'At least 12 characters.' }}">
                <input type="password" class="form-control @error('password') is-invalid @enderror" wire:model="password" autocomplete="new-password">
            </x-field>
            <x-field label="Confirm password" name="password_confirmation" :required="! $editing">
                <input type="password" class="form-control" wire:model="password_confirmation" autocomplete="new-password">
            </x-field>
            <label class="form-check field-full">
                <input type="checkbox" wire:model="is_active">
                <span class="form-check-copy"><strong>Active account</strong><small>Inactive users cannot sign in.</small></span>
            </label>
        </div>

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeForm">Cancel</button>
            <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save" class="inline"><x-icon name="check" :size="14" /> {{ $editing ? 'Save user' : 'Create user' }}</span>
                <span wire:loading wire:target="save" class="inline"><span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span> Saving…</span>
            </button>
        </x-slot:footer>
    </x-modal>

    <x-modal :show="$showInvite" close="closeInvite" title="Invite colleagues" description="Paste one or more email addresses. Each colleague receives a secure, single-use link to set their own password." size="wide">
        <div class="alert alert-info" style="margin-bottom: 16px;">
            <x-icon name="mail" :size="15" />
            <div>
                <strong>Each colleague gets their own account.</strong>
                New accounts use the role you choose. Each colleague confirms their display name when they set their password.
            </div>
        </div>

        @if (! $systemMailReady)
            <div class="alert alert-warning" style="margin-bottom: 16px;">
                <x-icon name="alert-triangle" :size="15" />
                <div>
                    <strong>The system sender is not configured.</strong>
                    Add the system email under <a href="{{ route('settings.index') }}" class="record-link"><strong>Settings <x-icon name="chevron-right" :size="11" /> System email</strong></a> before inviting colleagues.
                </div>
            </div>
        @endif

        @if (! empty($inviteResults['failed']))
            <div class="alert alert-warning" role="alert" style="margin-bottom: 16px;">
                <x-icon name="alert-circle" :size="15" />
                <div>
                    <strong>{{ count($inviteResults['sent'] ?? []) }} sent, {{ count($inviteResults['failed']) }} not sent.</strong>
                    <ul style="margin: 7px 0 0; padding-left: 16px; font-size: 10px; line-height: 1.8;">
                        @foreach ($inviteResults['failed'] as $failure)
                            <li><strong>{{ $failure['email'] }}</strong> — {{ $failure['reason'] }}</li>
                        @endforeach
                    </ul>
                    <p class="muted-small" style="margin: 8px 0 0;">
                        Mail server problems can be fixed under
                        <a href="{{ route('settings.index') }}" class="record-link"><strong>Settings <x-icon name="chevron-right" :size="11" /> System email</strong></a>.
                        The full error is also recorded in the application log.
                    </p>
                </div>
            </div>
        @endif

        <div class="form-grid">
            <x-field label="Email addresses" name="inviteEmails" required class="field-full" hint="Separate addresses with commas, spaces or new lines. Up to 25 at a time.">
                <textarea
                    rows="5"
                    class="form-textarea @error('inviteEmails') is-invalid @enderror"
                    wire:model="inviteEmails"
                    placeholder="jane@itesmw.com&#10;john@itesmw.com"
                ></textarea>
            </x-field>

            <x-field label="Role" name="inviteRole" required hint="Applies to new accounts only. Existing accounts keep their current role.">
                <select class="form-select" wire:model="inviteRole">
                    @foreach ($roles as $roleName)
                        <option value="{{ $roleName }}">{{ $roleName }}</option>
                    @endforeach
                </select>
            </x-field>

            <x-field label="Link expires after" name="inviteExpiry" required hint="Minutes, between 15 and 10080. The application default is 120 and can be changed in Application settings.">
                <div class="inline" style="gap: 8px;">
                    <input
                        type="number"
                        min="15"
                        max="10080"
                        step="1"
                        class="form-control @error('inviteExpiry') is-invalid @enderror"
                        wire:model="inviteExpiry"
                        style="max-width: 140px;"
                    >
                    <span class="muted-small">minutes</span>
                </div>
            </x-field>
        </div>

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeInvite">Cancel</button>
            <button type="button" class="button button-primary" wire:click="sendInvites" wire:loading.attr="disabled" wire:target="sendInvites" @disabled(! $systemMailReady)>
                <span wire:loading.remove wire:target="sendInvites" class="inline">
                    <x-icon name="send" :size="14" />
                    Send invitations
                </span>
                <span wire:loading wire:target="sendInvites" class="inline">
                    <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color: #fff;"></span>
                    Sending…
                </span>
            </button>
        </x-slot:footer>
    </x-modal>
</div>
