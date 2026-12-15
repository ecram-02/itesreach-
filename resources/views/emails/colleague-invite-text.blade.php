Hello {{ $user->display_name ?: 'there' }},

You're invited to {{ config('app.name') }}

@if ($invitedByName)
{{ $invitedByName }} has invited you to the {{ $companyName }} outreach team as {{ $roleName }}.
@else
You have been invited to the {{ $companyName }} outreach team as {{ $roleName }}.
@endif
Set your password to finish setting up your account:

{{ $url }}

@if ($expiresAtLabel)
This link expires in {{ $expiresInMinutes }} minutes ({{ $expiresAtLabel }}) and can only be used once.
@else
This link expires in {{ $expiresInMinutes }} minutes and can only be used once.
@endif

If you weren't expecting this invitation, you can safely ignore this email.

Sent by {{ $companyName }} through {{ config('app.name') }}. This is an automated message.
@if ($supportEmail ?? null)
Need help? {{ $supportEmail }}
@endif
