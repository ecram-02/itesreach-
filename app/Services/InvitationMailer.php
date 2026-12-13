<?php

namespace App\Services;

use App\Mail\ColleagueInvite;
use App\Models\EmailAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class InvitationMailer
{
    public function __construct(
        private SmtpMailer $smtp,
        private ApplicationSettingsService $settings,
    ) {}

    public function send(User $user, string $url, int $expiresInMinutes, string $roleName, ?User $invitedBy = null): void
    {
        $expiresInMinutes = max(1, $expiresInMinutes);
        $timezone = $this->settings->timezone();
        $expiresAt = now($timezone)->addMinutes($expiresInMinutes);
        $companyName = trim((string) $this->settings->get('app.company_name', 'ITES')) ?: 'ITES';
        $expiresAtLabel = $expiresAt->format('j M Y \a\t H:i').' '.$expiresAt->format('T');

        $account = $this->systemAccount();

        if ($account === null) {
            Mail::to($user->email, $user->displayName())->send(new ColleagueInvite(
                user: $user,
                url: $url,
                expiresInMinutes: $expiresInMinutes,
                roleName: $roleName,
                invitedByName: $invitedBy?->displayName(),
                expiresAtLabel: $expiresAtLabel,
                companyName: $companyName,
            ));

            return;
        }

        $data = [
            'user' => $user,
            'url' => $url,
            'expiresInMinutes' => $expiresInMinutes,
            'roleName' => $roleName,
            'invitedByName' => $invitedBy?->displayName(),
            'expiresAtLabel' => $expiresAtLabel,
            'companyName' => $companyName,
        ];

        $this->smtp->deliver(
            $account,
            $user->email,
            $user->displayName(),
            'Set your '.config('app.name').' password',
            view('emails.colleague-invite', $data)->render(),
            view('emails.colleague-invite-text', $data)->render(),
            $this->smtp->messageId($account),
        );
    }

    /**
     * Prefer the central channel, then any unassigned mailbox. Personal
     * mailboxes are never used to send account invitations.
     */
    private function systemAccount(): ?EmailAccount
    {
        return EmailAccount::query()
            ->where('is_active', true)
            ->whereNotNull('smtp_host')
            ->whereNotNull('smtp_username')
            ->whereNotNull('smtp_password')
            ->where(function (Builder $query): void {
                $query->where('is_central', true)->orWhereNull('user_id');
            })
            ->orderByDesc('is_central')
            ->orderByDesc('is_default')
            ->orderByDesc('last_smtp_tested_at')
            ->orderBy('id')
            ->first();
    }
}
