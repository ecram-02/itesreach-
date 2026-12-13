@props([
    'groups' => [],
    'user',
])

<aside class="sidebar" :class="sidebarOpen && 'is-open'" aria-label="Primary navigation">
    <a href="{{ route('dashboard') }}" class="brand" wire:navigate.hover aria-label="ITES Reach dashboard">
        <span class="brand-mark">
            <x-logo variant="mark" />
        </span>
        <span class="brand-copy">
            <strong>ITES <em>Reach</em></strong>
            <small>Intelligent outreach</small>
        </span>
        <button type="button" class="icon-button sidebar-close" x-on:click="sidebarOpen = false" aria-label="Close navigation">
            <x-icon name="x" :size="17" />
        </button>
    </a>

    <nav class="sidebar-nav">
        <a href="{{ route('dashboard') }}" class="nav-dashboard {{ request()->routeIs('dashboard') ? 'active' : '' }}" wire:navigate.hover>
            <span class="nav-icon"><x-icon name="dashboard" :size="16" /></span>
            Dashboard
        </a>

        @foreach ($groups as $group)
            @php
                $groupActive = collect($group['items'])->contains(fn ($item) => request()->routeIs(...($item['active'] ?? [])));
            @endphp
            <details class="nav-group" @if($groupActive) open @endif>
                <summary>
                    <strong>{{ $group['label'] }}</strong>
                    <span class="summary-chevron"><x-icon name="chevron-down" :size="13" /></span>
                </summary>
                <div class="nav-submenu">
                    @foreach ($group['items'] as $item)
                        <a
                            href="{{ route($item['route']) }}"
                            class="nav-item {{ request()->routeIs(...($item['active'] ?? [])) ? 'active' : '' }}"
                            wire:navigate.hover
                            @if(request()->routeIs(...($item['active'] ?? []))) aria-current="page" @endif
                        >
                            <span class="nav-icon"><x-icon :name="$item['icon']" :size="16" /></span>
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </div>
            </details>
        @endforeach
    </nav>

    <div class="sidebar-footer">
        <a href="{{ route('profile.edit') }}" class="sidebar-user" wire:navigate.hover>
            <span class="avatar">{{ $user->initials() }}</span>
            <span class="sidebar-user-copy">
                <strong>{{ $user->displayName() }}</strong>
                <small>{{ $user->roleLabel() }}</small>
            </span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="signout-button">
                <x-icon name="logout" :size="15" />
                Sign out
            </button>
        </form>
    </div>

    <button type="button" class="sidebar-backdrop" x-on:click="sidebarOpen = false" aria-label="Close navigation"></button>
</aside>
