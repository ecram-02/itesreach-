<x-emails.layout
    :title="'Set your '.config('app.name').' password'"
    :preheader="'You have been invited to '.config('app.name').'. Set your password using the secure link inside.'"
    :company-name="$companyName"
    :support-email="$supportEmail ?? null"
>
    <p style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#3f5165;">
        Hello {{ $user->display_name ?: 'there' }},
    </p>

    <h1 class="email-title" style="margin:0 0 18px;font-size:27px;font-weight:750;letter-spacing:-.6px;line-height:1.25;color:#123b5d;">
        You're invited to {{ config('app.name') }}
    </h1>

    <p style="margin:0 0 16px;font-size:15px;line-height:1.75;color:#3f5165;">
        @if ($invitedByName)
            <strong style="color:#172337;">{{ $invitedByName }}</strong> has invited you to
        @else
            You have been invited to
        @endif
        <strong style="color:#172337;">{{ config('app.name') }}</strong>, the outreach platform used by the {{ $companyName }} team.
    </p>

    <p style="margin:0 0 24px;font-size:15px;line-height:1.75;color:#3f5165;">
        You have been invited as <strong style="color:#172337;">{{ $roleName }}</strong>. Set your password to finish setting up your account.
    </p>

    <x-emails.button :url="$url" label="Set my password" />

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;border-collapse:separate;border-spacing:0;background:#f0f7ff;border:1px solid #dbeafe;border-radius:10px;">
        <tr>
            <td style="padding:14px 16px;font-size:12px;line-height:1.7;color:#3d5f84;">
                <strong style="color:#1d4ed8;">This link expires in {{ $expiresInMinutes }} minutes</strong>
                @if ($expiresAtLabel)
                    <span style="color:#5d6e82;">({{ $expiresAtLabel }})</span>
                @endif
                and can only be used once.
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;border-collapse:separate;border-spacing:0;background:#fbfdff;border:1px solid #e8eef5;border-radius:10px;">
        <tr>
            <td style="padding:14px 16px;font-size:12px;line-height:1.7;color:#5d6e82;">
                <strong style="color:#172337;">Choose a strong password</strong><br>
                At least 10 characters, including upper and lower case letters and a number.
            </td>
        </tr>
    </table>

    <p style="margin:0 0 24px;font-size:12px;line-height:1.75;color:#5d6e82;">
        If you were not expecting this invitation, you can safely ignore this email.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0;border-collapse:separate;border-spacing:0;background:#f8fafc;border:1px solid #e8eef5;border-radius:10px;">
        <tr>
            <td style="padding:14px 16px;font-size:11px;line-height:1.7;color:#8a98a9;">
                Button not working? Copy this address into your browser:<br>
                <a href="{{ $url }}" style="color:#2563eb;text-decoration:none;word-break:break-all;">{{ $url }}</a>
            </td>
        </tr>
    </table>
</x-emails.layout>
