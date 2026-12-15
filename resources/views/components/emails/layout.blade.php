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
        @media only screen and (max-width: 620px) {
            .email-wrap { padding: 18px 10px !important; }
            .email-header { padding: 22px 22px !important; }
            .email-content { padding: 28px 22px 26px !important; }
            .email-footer { padding: 18px 22px !important; }
            .email-title { font-size: 24px !important; line-height: 1.25 !important; letter-spacing: -.4px !important; }
            .email-button { width: 100% !important; }
            .email-button-link { display: block !important; width: 100% !important; padding-left: 0 !important; padding-right: 0 !important; box-sizing: border-box !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;width:100%;background:#eef3f8;font-family:'Inter',-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,Helvetica,sans-serif;color:#172337;-webkit-font-smoothing:antialiased;">
    <div style="display:none;font-size:1px;line-height:1px;max-height:0;max-width:0;opacity:0;overflow:hidden;mso-hide:all;color:#eef3f8;">
        {{ $preheader }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#eef3f8" style="width:100%;background:#eef3f8;">
        <tr>
            <td class="email-wrap" align="center" style="padding:32px 16px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;border-collapse:separate;border-spacing:0;background:#ffffff;border:1px solid #dce6f0;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td class="email-header" bgcolor="#0b2b44" style="background:#0b2b44;padding:26px 34px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td style="width:4px;background:#14b8a6;border-radius:2px;font-size:0;line-height:0;">&nbsp;</td>
                                    <td style="padding-left:12px;">
                                        <div style="font-size:22px;font-weight:800;letter-spacing:-.6px;line-height:1.1;color:#ffffff;">
                                            ITES <span style="color:#7dd3c7;font-weight:500;">Reach</span>
                                        </div>
                                        <div style="margin-top:5px;font-size:9px;font-weight:700;letter-spacing:1.8px;line-height:1.3;text-transform:uppercase;color:#8cabc3;">
                                            Intelligent outreach
                                        </div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr aria-hidden="true">
                        <td bgcolor="#14b8a6" style="height:4px;background:#14b8a6;font-size:0;line-height:0;">&nbsp;</td>
                    </tr>
                    <tr>
                        <td class="email-content" bgcolor="#ffffff" style="background:#ffffff;padding:36px 34px 30px;">
                            {{ $slot }}
                        </td>
                    </tr>
                    <tr>
                        <td class="email-footer" bgcolor="#f8fafc" style="background:#f8fafc;border-top:1px solid #e8eef5;padding:20px 34px;">
                            <p style="margin:0 0 6px;font-size:11px;line-height:1.7;color:#8a98a9;">
                                Sent by <strong style="color:#5d6e82;font-weight:600;">{{ $companyName }}</strong> through {{ $appName }}. This is an automated message; please do not reply.
                            </p>
                            @if ($supportEmail)
                                <p style="margin:0;font-size:11px;line-height:1.7;color:#8a98a9;">
                                    Need help? <a href="mailto:{{ $supportEmail }}" style="color:#2563eb;text-decoration:none;">{{ $supportEmail }}</a>
                                </p>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
