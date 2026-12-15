Hello {{ $user->display_name ?: 'there' }},

Reset your {{ config('app.name') }} password
============================================

We received a request to reset the password for your {{ config('app.name') }} account. Use the link below to choose a new password:

{{ $url }}

This link expires in {{ $expiresInMinutes }} minutes and can only be used once.

Didn't request this?
You can safely ignore this email. Your password will not change until you choose a new one.

For your security, never share this link with anyone. If you need help, contact the outreach administrator.

Sent by {{ $companyName }} through {{ config('app.name') }}. This is an automated message; please do not reply.
@if ($supportEmail ?? null)
Need help? {{ $supportEmail }}
@endif
