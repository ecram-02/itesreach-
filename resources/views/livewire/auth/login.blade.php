<div>
<div class="auth-heading">
    <p class="eyebrow" style="color:#7b8ca2;">Welcome back</p>
    <h2>Sign in to Reach</h2>
    <p>Use your ITES account to continue to outreach, reports and campaign management.</p>
</div>

<form wire:submit="authenticate" class="auth-form" novalidate>
    @if (session('status'))
        <div class="alert alert-success" role="status">
            <x-icon name="check-circle" :size="15" />
            <div>{{ session('status') }}</div>
        </div>
    @endif

    @if (session('error'))
        <div class="alert alert-danger" role="alert">
            <x-icon name="alert-circle" :size="15" />
            <div>{{ session('error') }}</div>
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom: 0;">
            <x-icon name="alert-circle" :size="15" />
            <div>
                <strong>We could not sign you in.</strong>
                <div>{{ $errors->first() }}</div>
            </div>
        </div>
    @endif

    <x-field label="Email address" name="email">
        <div style="position: relative;">
            <input
                id="email"
                type="email"
                class="form-control @error('email') is-invalid @enderror"
                wire:model="email"
                placeholder="you@ites.mw"
                autocomplete="username"
                inputmode="email"
                autofocus
                style="padding-left: 36px;"
            >
            <span style="position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #94a3b8; display: grid;">
                <x-icon name="mail" :size="15" />
            </span>
        </div>
    </x-field>

    <x-field label="Password" name="password">
        <div style="position: relative;" x-data="{ visible: false }">
            <input
                id="password"
                type="password"
                x-bind:type="visible ? 'text' : 'password'"
                class="form-control @error('password') is-invalid @enderror"
                wire:model="password"
                placeholder="Enter your password"
                autocomplete="current-password"
                style="padding-left: 36px; padding-right: 38px;"
            >
            <span style="position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: #94a3b8; display: grid;">
                <x-icon name="lock" :size="15" />
            </span>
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

    <div class="auth-form-row">
        <label class="form-check">
            <input type="checkbox" wire:model="remember">
            <span>Keep me signed in</span>
        </label>
        <a href="{{ route('password.request') }}" wire:navigate>Forgot password?</a>
    </div>

    <button type="submit" class="button button-primary button-full" wire:loading.attr="disabled">
        <span wire:loading.remove wire:target="authenticate" class="inline">
            <x-icon name="login" :size="15" />
            Sign in
        </span>
        <span wire:loading wire:target="authenticate" class="inline">
            <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color: #fff;"></span>
            Signing in…
        </span>
    </button>

    <div class="form-note" style="margin-top: 2px;">
        <x-icon name="shield" :size="14" />
        <span>For security, repeated failed attempts are temporarily limited. Contact an administrator if your access is locked.</span>
    </div>
</form>

</div>
