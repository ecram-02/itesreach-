<div>
<a href="{{ route('login') }}" class="auth-back" wire:navigate>
    <x-icon name="chevron-left" :size="12" />
    Back to sign in
</a>

<div class="auth-heading">
    @if ($invitationMissing)
        <p class="eyebrow" style="color:#7b8ca2;">Colleague invitation</p>
        <h2>This link is no longer valid</h2>
        <p>The invitation may have expired or already been used. Ask an administrator to send a new invitation, or request a password reset below.</p>
    @else
        <p class="eyebrow" style="color:#7b8ca2;">{{ $invited ? 'Welcome to ITES Reach' : 'Account security' }}</p>
        <h2>{{ $invited ? 'Set up your account' : 'Choose a new password' }}</h2>
        <p>
            @if ($invited)
                Welcome. Choose a password for <strong>{{ $email }}</strong> and confirm the display name recipients will see when you send campaigns.
            @else
                Set a strong password for <strong>{{ $email }}</strong>. You will use it to sign in from now on.
            @endif
        </p>
    @endif
</div>

@if ($invitationMissing)
    <div class="alert alert-warning" role="alert" style="margin-bottom: 16px;">
        <x-icon name="alert-circle" :size="15" />
        <div>
            <strong>Invitation link unavailable.</strong>
            <div>{{ $errors->first('email') ?: 'The link may have expired or already been used.' }}</div>
        </div>
    </div>

    <a href="{{ route('password.request') }}" class="button button-primary button-full" wire:navigate>
        <x-icon name="mail" :size="14" />
        Request a new reset link
    </a>
@else
<form wire:submit="resetPassword" class="auth-form" novalidate>
    <input type="hidden" wire:model="token">

    <x-field label="Email address" name="email">
        <input
            id="email"
            type="email"
            class="form-control @error('email') is-invalid @enderror"
            wire:model="email"
            autocomplete="username"
            inputmode="email"
        >
    </x-field>

    @if ($invited)
        <x-field label="Display name" name="display_name" required hint="This is the name recipients see when you send campaigns. You can change it later from My profile.">
            <input
                id="display_name"
                type="text"
                class="form-control @error('display_name') is-invalid @enderror"
                wire:model="display_name"
                autocomplete="name"
            >
        </x-field>
    @endif

    <x-field label="New password" name="password" hint="At least 10 characters with upper and lower case letters and a number.">
        <div x-data="{ visible: false }" style="position: relative;">
            <input
                id="password"
                type="password"
                x-bind:type="visible ? 'text' : 'password'"
                class="form-control @error('password') is-invalid @enderror"
                wire:model="password"
                autocomplete="new-password"
                style="padding-right: 38px;"
            >
            <button
                type="button"
                class="icon-button"
                x-on:click="visible = ! visible"
                style="position: absolute; right: 3px; top: 50%; transform: translateY(-50%); width: 32px; height: 32px;"
                aria-label="Show or hide password"
            >
                <x-icon name="eye" :size="15" x-show="! visible" />
                <x-icon name="eye-off" :size="15" x-show="visible" x-cloak />
            </button>
        </div>
    </x-field>

    <x-field label="Confirm new password" name="password_confirmation">
        <input
            id="password_confirmation"
            type="password"
            class="form-control"
            wire:model="password_confirmation"
            autocomplete="new-password"
        >
    </x-field>

    <button type="submit" class="button button-primary button-full" wire:loading.attr="disabled">
        <span wire:loading.remove wire:target="resetPassword" class="inline">
            <x-icon name="lock" :size="14" />
            {{ $invited ? 'Finish setup' : 'Set new password' }}
        </span>
        <span wire:loading wire:target="resetPassword" class="inline">
            <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color: #fff;"></span>
            Updating…
        </span>
    </button>

    <p class="auth-footnote" style="text-align: left; margin-top: 2px;">
        Choosing a new password signs you out of any other active sessions.
    </p>
</form>
@endif

</div>
