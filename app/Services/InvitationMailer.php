<?php

namespace App\Services;

use App\Mail\ColleagueInvite;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class InvitationMailer
{
    public function __construct(
        private SystemMailConfigurator $systemMail,
        private ApplicationSettingsService $settings,
    ) {}

    public function send(User $user, string $url, int $expiresInMinutes, string $roleName): void
    {
        $expiresInMinutes = max(1, $expiresInMinutes);
        $timezone = $this->settings->timezone();
        $expiresAt = now($timezone)->addMinutes($expiresInMinutes);
        $companyName = trim((string) $this->settings->get('app.company_name', 'ITES')) ?: 'ITES';
        $supportEmail = trim((string) $this->settings->get('app.support_email', '')) ?: null;
        $expiresAtLabel = $expiresAt->format('j M Y \a\t H:i').' '.$expiresAt->format('T');

        if (! $this->systemMail->apply()) {
            throw new RuntimeException('The system sender is not configured under Settings > System email.');
        }

        Mail::to($user->email)->send(new ColleagueInvite(
            url: $url,
            expiresInMinutes: $expiresInMinutes,
            roleName: $roleName,
            expiresAtLabel: $expiresAtLabel,
            companyName: $companyName,
            supportEmail: $supportEmail,
        ));
    }
}
