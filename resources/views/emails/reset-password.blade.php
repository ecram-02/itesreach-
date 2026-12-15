<x-emails.layout
    :title="'Reset your '.config('app.name').' password'"
    :preheader="'We received a request to reset your '.config('app.name').' password.'"
    :company-name="$companyName"
    :support-email="$supportEmail ?? null"
>
    <p style="margin:0 0 14px;font-size:15px;line-height:1.7;color:#3f5165;">
        Hello {{ $user->display_name ?: 'there' }},
    </p>

    <h1 class="email-title" style="margin:0 0 18px;font-size:27px;font-weight:750;letter-spacing:-.6px;line-height:1.25;color:#123b5d;">
        Reset your password
    </h1>

    <p style="margin:0 0 16px;font-size:15px;line-height:1.75;color:#3f5165;">
        We received a request to reset the password for your
        <strong style="color:#172337;">{{ config('app.name') }}</strong> account.
        Use the button below to choose a new password.
    </p>

    <x-emails.button :url="$url" label="Reset my password" />

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;border-collapse:separate;border-spacing:0;background:#f0f7ff;border:1px solid #dbeafe;border-radius:10px;">
        <tr>
            <td style="padding:14px 16px;font-size:12px;line-height:1.7;color:#3d5f84;">
                <strong style="color:#1d4ed8;">This link expires in {{ $expiresInMinutes }} minutes</strong>
                and can only be used once.
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;border-collapse:separate;border-spacing:0;background:#fbfdff;border:1px solid #e8eef5;border-radius:10px;">
        <tr>
            <td style="padding:14px 16px;font-size:12px;line-height:1.7;color:#5d6e82;">
                <strong style="color:#172337;">Didn't request this?</strong><br>
                You can safely ignore this email. Your password will not change until you choose a new one.
            </td>
        </tr>
    </table>

    <p style="margin:0 0 24px;font-size:12px;line-height:1.75;color:#5d6e82;">
        For your security, never share this link with anyone. If you need help, contact the outreach administrator.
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
