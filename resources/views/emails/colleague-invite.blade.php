<x-emails.layout
    :title="'Set your '.config('app.name').' password'"
    :preheader="'You have been invited to '.config('app.name').'. Set your password using the secure link inside.'"
    :company-name="$companyName"
    :support-email="$supportEmail ?? null"
>
    <p style="margin:0 0 5px;font-size:12px;line-height:1.6;color:#64748b;">
        Hello {{ $user->display_name ?: 'there' }},
    </p>

    <h1 class="email-title" style="margin:0 0 10px;font-size:20px;font-weight:700;letter-spacing:-.3px;line-height:1.3;color:#0b2b44;">
        You're invited to {{ config('app.name') }}
    </h1>

    <p style="margin:0 0 18px;font-size:13px;line-height:1.65;color:#475569;">
        @if ($invitedByName)
            <strong style="color:#172033;">{{ $invitedByName }}</strong> has invited you to the {{ $companyName }} outreach team as <strong style="color:#172033;">{{ $roleName }}</strong>.
        @else
            You have been invited to the {{ $companyName }} outreach team as <strong style="color:#172033;">{{ $roleName }}</strong>.
        @endif
        Set your password to finish setting up your account.
    </p>

    <x-emails.button :url="$url" label="Set my password" />

    <p style="margin:0 0 6px;font-size:11px;line-height:1.6;color:#94a3b8;">
        @if ($expiresAtLabel)
            This link expires in {{ $expiresInMinutes }} minutes ({{ $expiresAtLabel }}) and can only be used once.
        @else
            This link expires in {{ $expiresInMinutes }} minutes and can only be used once.
        @endif
    </p>

    <p style="margin:0;font-size:11px;line-height:1.6;color:#94a3b8;">
        If you weren't expecting this invitation, you can safely ignore this email.
    </p>
</x-emails.layout>
