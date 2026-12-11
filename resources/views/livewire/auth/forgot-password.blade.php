<div>
<a href="{{ route('login') }}" class="auth-back" wire:navigate>
    <x-icon name="chevron-left" :size="12" />
    Back to sign in
</a>

<div class="auth-heading">
    <p class="eyebrow" style="color:#7b8ca2;">Account recovery</p>
    <h2>Reset your password</h2>
    <p>Enter your ITES email address. We will send you a secure link to choose a new password.</p>
</div>

@if ($sent)
    <div class="auth-success" role="status">
        <strong style="display:block; margin-bottom:3px;">Check your inbox</strong>
        If <strong>{{ $email }}</strong> belongs to an ITES Reach account, a password reset link has been sent. The link expires shortly, so please use it soon.
    </div>

    <div style="margin-top: 20px;">
        <a href="{{ route('login') }}" class="button button-secondary button-full" wire:navigate>
            <x-icon name="chevron-left" :size="14" />
            Return to sign in
        </a>
    </div>

    <p class="auth-footnote" style="text-align: left; margin-top: 18px;">
        No message after a few minutes? Check your spam folder or contact the outreach administrator.
    </p>
@else
    <form wire:submit="sendResetLink" class="auth-form" novalidate>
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

        <button type="submit" class="button button-primary button-full" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="sendResetLink" class="inline">
                <x-icon name="send" :size="14" />
                Send reset link
            </span>
            <span wire:loading wire:target="sendResetLink" class="inline">
                <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color: #fff;"></span>
                Sending…
            </span>
        </button>

        <p class="auth-footnote" style="text-align: left; margin-top: 2px;">
            Reset links are sent only to registered ITES addresses. For your security, we do not confirm whether an address exists.
        </p>
    </form>
@endif

</div>
