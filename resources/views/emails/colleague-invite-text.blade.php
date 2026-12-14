Hello {{ $user->display_name ?: 'there' }},

@if ($invitedByName)
{{ $invitedByName }} has invited you to {{ config('app.name') }}, the outreach platform used by {{ $companyName }}.
@else
You have been invited to {{ config('app.name') }}, the outreach platform used by {{ $companyName }}.
@endif

You have been invited as {{ $roleName }}. Set your password to finish setting up your account:

{{ $url }}

This link expires in {{ $expiresInMinutes }} minutes ({{ $expiresAtLabel }}) and can only be used once.

Your password must be at least 10 characters and include upper and lower case letters and a number.

If you were not expecting this invitation, you can safely ignore this email.

Sent by {{ $companyName }} through {{ config('app.name') }}. This is an automated message; please do not reply to it.
