@props([
    'user',
    'data' => [],
    'automationEnabled' => true,
    'label' => 'Dashboard',
])

<header class="topbar">
    <div class="topbar-left">
        <button type="button" class="icon-button mobile-menu" x-on:click="sidebarOpen = true" aria-label="Open navigation">
            <x-icon name="menu" :size="18" />
        </button>
        <div class="topbar-context">
            <p>ITES Reach</p>
            <div class="topbar-title">
                <strong>{{ $label }}</strong>
                <span class="dot-separator" aria-hidden="true"></span>
                <span class="topbar-date">{{ now()->format('D, j M Y') }}</span>
            </div>
        </div>
    </div>

    <div class="topbar-actions">
        <span class="automation-chip {{ $automationEnabled ? '' : 'is-off' }}" title="{{ $automationEnabled ? 'Mailbox sync and repeat email automation are enabled' : 'Automation is globally paused in settings' }}">
            {{ $automationEnabled ? 'Automation active' : 'Automation paused' }}
        </span>

        @can('responses.view')
            <div class="topbar-dropdown" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
                <button
                    type="button"
                    class="icon-button {{ ($data['review_count'] ?? 0) > 0 ? 'has-indicator' : '' }}"
                    x-on:click="open = ! open"
                    x-bind:aria-expanded="open"
                    aria-label="Replies that need review"
                >
                    <x-icon name="bell" :size="18" />
                </button>
                <div class="dropdown-panel" x-show="open" x-cloak x-transition.opacity.duration.120ms>
                    <div class="dropdown-heading">
                        <strong>Replies needing review</strong>
                        <span class="notification-count">{{ $data['review_count'] ?? 0 }}</span>
                    </div>
                    <div class="dropdown-divider"></div>
                    @if (($data['latest_reviews'] ?? collect())->isEmpty())
                        <div class="empty-state empty-state-compact" style="min-height: 0; padding: 18px 10px;">
                            <strong>No replies waiting</strong>
                            <p>New replies that cannot be matched confidently will appear here.</p>
                        </div>
                    @else
                        <div class="notification-list">
                            @foreach ($data['latest_reviews'] as $message)
                                <a href="{{ route('responses.index') }}" class="notification-link" wire:navigate.hover>
                                    <span class="notification-dot"></span>
                                    <span>
                                        <strong>{{ $message->contact?->full_name ?? $message->from_email }}</strong>
                                        <small>{{ $message->subject }}</small>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                        <div class="dropdown-divider"></div>
                        <a href="{{ route('responses.index') }}" class="dropdown-item" wire:navigate.hover>
                            <x-icon name="chevron-right" :size="14" />
                            Open response review
                        </a>
                    @endif
                </div>
            </div>
        @endcan

        <span class="topbar-divider" aria-hidden="true"></span>

        <div class="topbar-dropdown" x-data="{ open: false }" x-on:keydown.escape.window="open = false">
            <button type="button" class="profile-menu" x-on:click="open = ! open" x-bind:aria-expanded="open">
                <span class="avatar avatar-teal">{{ $user->initials() }}</span>
                <span class="profile-copy">
                    <strong>{{ $user->displayName() }}</strong>
                    <small>{{ $user->roleLabel() }}</small>
                </span>
                <span class="profile-chevron"><x-icon name="chevron-down" :size="13" /></span>
            </button>
            <div class="dropdown-panel profile-dropdown-panel" x-show="open" x-cloak x-transition.opacity.duration.120ms>
                <div class="profile-panel-user">
                    <span class="avatar avatar-teal avatar-large">{{ $user->initials() }}</span>
                    <span>
                        <strong>{{ $user->displayName() }}</strong>
                        <small>{{ $user->email }}</small>
                    </span>
                </div>
                <div class="dropdown-divider"></div>
                <a href="{{ route('profile.edit') }}" class="dropdown-item" wire:navigate.hover>
                    <x-icon name="user" :size="15" />
                    My profile
                </a>
                @can('settings.view')
                    <a href="{{ route('settings.index') }}" class="dropdown-item" wire:navigate.hover>
                        <x-icon name="settings" :size="15" />
                        Application settings
                    </a>
                @endcan
                <div class="dropdown-divider"></div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item">
                        <x-icon name="logout" :size="15" />
                        Sign out
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>
