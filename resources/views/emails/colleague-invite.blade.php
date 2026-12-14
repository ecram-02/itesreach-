<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>Set your password</title>
</head>
<body style="margin:0;padding:0;background:#eef3f8;font-family:'Inter',Arial,Helvetica,sans-serif;color:#172337;-webkit-text-size-adjust:100%;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent;">
        You have been invited to {{ config('app.name') }}. Set your password using the secure link inside.
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef3f8;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #dce6f0;border-radius:14px;overflow:hidden;">
                    <tr>
                        <td style="background:#123B5D;padding:28px 34px;">
                            <div style="font-size:22px;font-weight:700;letter-spacing:-.6px;color:#ffffff;">
                                ITES <span style="color:#F5C400;">Reach</span>
                            </div>
                            <div style="margin-top:4px;font-size:10px;font-weight:600;letter-spacing:1.4px;text-transform:uppercase;color:#a9bfd4;">
                                Intelligent outreach
                            </div>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:36px 34px 30px;">
                            <p style="margin:0 0 18px;font-size:15px;line-height:1.7;">Hello {{ $user->display_name ?: 'there' }},</p>

                            <p style="margin:0 0 16px;font-size:14px;line-height:1.75;color:#3f5165;">
                                @if ($invitedByName)
                                    <strong style="color:#172337;">{{ $invitedByName }}</strong> has invited you to
                                @else
                                    You have been invited to
                                @endif
                                <strong style="color:#172337;">{{ config('app.name') }}</strong>, the outreach platform used by {{ $companyName }}.
                            </p>

                            <p style="margin:0 0 26px;font-size:14px;line-height:1.75;color:#3f5165;">
                                You have been invited as <strong style="color:#172337;">{{ $roleName }}</strong>. Set your password to finish setting up your account.
                            </p>

                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
                                <tr>
                                    <td style="border-radius:8px;background:#F5C400;">
                                        <a href="{{ $url }}" style="display:inline-block;padding:13px 24px;font-size:13px;font-weight:700;line-height:1.2;color:#172337;text-decoration:none;">
                                            Set my password
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;background:#f8fbff;border:1px solid #dbeafe;border-radius:8px;">
                                <tr>
                                    <td style="padding:14px 16px;font-size:12px;line-height:1.7;color:#3d5f84;">
                                        <strong style="color:#1d4ed8;">This link expires in {{ $expiresInMinutes }} minutes</strong>
                                        ({{ $expiresAtLabel }}) and can only be used once.
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 12px;font-size:12px;line-height:1.75;color:#5d6e82;">
                                Your password must be at least 10 characters and include upper and lower case letters and a number.
                            </p>

                            <p style="margin:0 0 24px;font-size:12px;line-height:1.75;color:#5d6e82;">
                                If you were not expecting this invitation, you can safely ignore this email.
                            </p>

                            <p style="margin:0;padding-top:20px;border-top:1px solid #e8eef5;font-size:11px;line-height:1.7;color:#8a98a9;">
                                If the button does not work, copy this address into your browser:<br>
                                <a href="{{ $url }}" style="color:#2563eb;word-break:break-all;">{{ $url }}</a>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="background:#f8fafc;border-top:1px solid #e8eef5;padding:20px 34px;font-size:10px;line-height:1.7;color:#8a98a9;">
                            Sent by {{ $companyName }} through {{ config('app.name') }}. This is an automated message; please do not reply to it.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
