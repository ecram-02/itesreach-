<x-emails.layout
    :title="'Reset your '.config('app.name').' password'"
    :preheader="'We received a request to reset your '.config('app.name').' password.'"
    :company-name="$companyName"
    :support-email="$supportEmail ?? null"
>
    <p style="margin:0 0 5px;font-size:12px;line-height:1.6;color:#64748b;">
        Hello {{ $user->display_name ?: 'there' }},
    </p>

    <h1 class="email-title" style="margin:0 0 10px;font-size:20px;font-weight:700;letter-spacing:-.3px;line-height:1.3;color:#0b2b44;">
        Reset your password
    </h1>

    <p style="margin:0 0 18px;font-size:13px;line-height:1.65;color:#475569;">
        We received a request to reset the password for your
        <strong style="color:#172033;">{{ config('app.name') }}</strong> account.
        Use the button below to choose a new password.
    </p>

    <x-emails.button :url="$url" label="Reset my password" />

    <p style="margin:0 0 6px;font-size:11px;line-height:1.6;color:#94a3b8;">
        This link expires in {{ $expiresInMinutes }} minutes and can only be used once.
    </p>

    <p style="margin:0;font-size:11px;line-height:1.6;color:#94a3b8;">
        If you didn't request this, you can safely ignore this email. Your password will not change until you choose a new one.
    </p>
</x-emails.layout>
