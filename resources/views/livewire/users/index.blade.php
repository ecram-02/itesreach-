<div>
    <x-page-header
        eyebrow="Administration"
        title="Users"
        description="People with access to ITES Reach. Roles determine what each person can see and do; deactivating an account blocks sign-in without deleting its history."
    >
        <x-slot:actions>
            @can('users.manage')
                <button type="button" class="button button-primary" wire:click="openCreate">
                    <x-icon name="plus" :size="14" />
                    New user
                </button>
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
                                <td>
                                    <div class="record-identity">
                                        <span class="avatar avatar-teal">{{ $user->initials() }}</span>
                                        <span class="record-identity-copy">
                                            <span class="cell-title">{{ $user->name }} @if ($user->id === auth()->id())<span class="badge badge-blue">You</span>@endif</span>
                                            <small>{{ $user->email }}{{ $user->job_title ? ' · '.$user->job_title : '' }}</small>
                                        </span>
                                    </div>
                                </td>
                                <td><span class="badge">{{ $user->roleLabel() }}</span></td>
                                <td><x-status-pill tone="{{ $user->is_active ? 'success' : 'muted' }}" :label="$user->is_active ? 'Active' : 'Inactive'" /></td>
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
                <span>{{ $users->firstItem() }}–{{ $users->lastItem() }} of {{ $users->total() }}</span>
                {{ $users->links() }}
            </div>
        @endif
    </x-panel>

    <x-modal :show="$showForm" close="closeForm" :title="$editing ? 'Edit user' : 'New user'" description="Passwords must be at least 12 characters. Users can change their own password from their profile." size="wide">
        <div class="form-grid">
            <x-field label="Full name" name="name" required>
                <input type="text" class="form-control @error('name') is-invalid @enderror" wire:model="name">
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
</div>
