Hello {{ $user->display_name ?: 'there' }},

Reset your {{ config('app.name') }} password

We received a request to reset the password for your {{ config('app.name') }} account. Use the link below to choose a new password:

{{ $url }}

This link expires in {{ $expiresInMinutes }} minutes and can only be used once.

If you didn't request this, you can safely ignore this email. Your password will not change until you choose a new one.

Sent by {{ $companyName }} through {{ config('app.name') }}. This is an automated message.
@if ($supportEmail ?? null)
Need help? {{ $supportEmail }}
@endif
