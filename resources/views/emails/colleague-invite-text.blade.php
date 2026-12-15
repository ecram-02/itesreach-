Hello {{ $user->display_name ?: 'there' }},

You're invited to {{ config('app.name') }}
==========================================

@if ($invitedByName)
{{ $invitedByName }} has invited you to {{ config('app.name') }}, the outreach platform used by the {{ $companyName }} team.
@else
You have been invited to {{ config('app.name') }}, the outreach platform used by the {{ $companyName }} team.
@endif

You have been invited as {{ $roleName }}. Set your password to finish setting up your account:

{{ $url }}

@if ($expiresAtLabel)
This link expires in {{ $expiresInMinutes }} minutes ({{ $expiresAtLabel }}) and can only be used once.
@else
This link expires in {{ $expiresInMinutes }} minutes and can only be used once.
@endif

Choose a strong password
At least 10 characters, including upper and lower case letters and a number.

If you were not expecting this invitation, you can safely ignore this email.

Sent by {{ $companyName }} through {{ config('app.name') }}. This is an automated message; please do not reply.
@if ($supportEmail ?? null)
Need help? {{ $supportEmail }}
@endif
