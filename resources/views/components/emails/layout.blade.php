@props([
    'title' => null,
    'preheader' => '',
    'companyName' => 'ITES',
    'supportEmail' => null,
])
@php
    $appName = config('app.name', 'ITES Reach');
    $pageTitle = $title ?: $appName;
@endphp
<!DOCTYPE html>
<html lang="en" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $pageTitle }}</title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style>
        body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
        table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
        img { -ms-interpolation-mode: bicubic; border: 0; height: auto; line-height: 100%; outline: none; text-decoration: none; }
        a { color: #2563eb; }
        @media only screen and (max-width: 600px) {
            .email-wrap { padding: 16px 10px !important; }
            .email-header { padding: 14px 20px !important; }
            .email-content { padding: 20px !important; }
            .email-footer { padding: 13px 20px !important; }
            .email-title { font-size: 19px !important; line-height: 1.3 !important; }
            .email-button { width: 100% !important; }
            .email-button-link { display: block !important; width: 100% !important; padding-left: 0 !important; padding-right: 0 !important; box-sizing: border-box !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;width:100%;background:#eef3f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,Helvetica,sans-serif;color:#334155;-webkit-font-smoothing:antialiased;">
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:#eef3f8;">
        {{ $preheader }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eef3f8" style="width:100%;background:#eef3f8;">
        <tr>
            <td class="email-wrap" align="center" style="padding:28px 14px;">
                <table role="presentation" width="520" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:520px;border-collapse:separate;border-spacing:0;background:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
                    <tr aria-hidden="true">
                        <td bgcolor="#14b8a6" style="height:3px;background:#14b8a6;font-size:0;line-height:0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td class="email-header" bgcolor="#ffffff" style="background:#ffffff;padding:16px 24px;border-bottom:1px solid #eef2f7;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td width="30" height="30" bgcolor="#123b5d" style="width:30px;height:30px;background:#123b5d;border-radius:7px;text-align:center;vertical-align:middle;font-size:10px;font-weight:800;letter-spacing:.4px;line-height:30px;color:#ffffff;">IR</td>
                                    <td style="padding-left:9px;">
                                        <div style="font-size:14px;font-weight:800;letter-spacing:-.3px;line-height:1.2;color:#123b5d;">
                                            ITES <span style="color:#2563eb;font-weight:500;">Reach</span>
                                        </div>
                                        <div style="margin-top:2px;font-size:7.5px;font-weight:700;letter-spacing:1.5px;line-height:1.2;text-transform:uppercase;color:#94a3b8;">
                                            Intelligent outreach
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td class="email-content" bgcolor="#ffffff" style="background:#ffffff;padding:22px 24px 24px;">
                            {{ $slot }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-footer" bgcolor="#fcfdff" style="background:#fcfdff;border-top:1px solid #eef2f7;padding:13px 24px;">
                            <p style="margin:0;font-size:10.5px;line-height:1.6;color:#8a98a9;">
                                Sent by <strong style="color:#64748b;font-weight:600;">{{ $companyName }}</strong> through {{ $appName }}. This is an automated message.
                                @if ($supportEmail)
                                    Need help? <a href="mailto:{{ $supportEmail }}" style="color:#2563eb;text-decoration:none;">{{ $supportEmail }}</a>
                                @endif
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
