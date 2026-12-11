<div>
<a href="{{ route('login') }}" class="auth-back" wire:navigate>
    <x-icon name="chevron-left" :size="12" />
    Back to sign in
</a>

<div class="auth-heading">
    <p class="eyebrow" style="color:#7b8ca2;">Account security</p>
    <h2>Choose a new password</h2>
    <p>Set a strong password for <strong>{{ $email }}</strong>. You will use it to sign in from now on.</p>
</div>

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
            Set new password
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

</div>
