<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Throwable;

class UserInviter
{
    public function __construct(
        private InvitationMailer $mailer,
        private AuditLogger $audit,
        private ApplicationSettingsService $settings,
    ) {}

    /**
     * @param  array<int, string>  $emails
     * @return array{
     *     sent: array<int, array{email: string, existing: bool}>,
     *     failed: array<int, array{email: string, reason: string}>
     * }
     */
    public function invite(array $emails, string $roleName, int $expiresInMinutes, ?User $invitedBy = null): array
    {
        $expiresInMinutes = max(15, min(10080, $expiresInMinutes));
        $role = Role::findByName($roleName, 'web');

        $sent = [];
        $failed = [];

        foreach (array_unique($emails) as $email) {
            $email = strtolower(trim($email));

            if ($email === '') {
                continue;
            }

            $existing = User::query()->where('email', $email)->first();

            if ($existing !== null && ! $existing->is_active) {
                $failed[] = [
                    'email' => $email,
                    'reason' => 'The account is inactive. Activate it first.',
                ];

                continue;
            }

            $user = $existing;
            $created = false;
            $invitation = null;

            try {
                if ($user === null) {
                    // Do not guess a person's real name from their email address.
                    // The invitation flow asks them to confirm the name recipients
                    // will see before the account can send anything.
                    $user = User::query()->create([
                        'name' => $email,
                        'display_name' => null,
                        'email' => $email,
                        'password' => Str::password(40),
                        'is_active' => true,
                        'timezone' => $this->settings->timezone(),
                    ]);

                    $user->assignRole($role);
                    $created = true;
                }

                $plainToken = Str::random(64);

                $invitation = UserInvitation::query()->create([
                    'user_id' => $user->id,
                    'invited_by_id' => $invitedBy?->id,
                    'token_hash' => UserInvitation::hashToken($plainToken),
                    'expires_at' => now()->addMinutes($expiresInMinutes),
                ]);

                $this->mailer->send(
                    $user,
                    route('password.reset', [
                        'token' => $plainToken,
                        'email' => $user->email,
                        'invited' => 1,
                    ]),
                    $expiresInMinutes,
                    $existing !== null ? $user->roleLabel() : $roleName,
                    $invitedBy,
                );
            } catch (Throwable $exception) {
                report($exception);

                $invitation?->delete();

                if ($created) {
                    $user?->delete();
                }

                $failed[] = [
                    'email' => $email,
                    'reason' => $this->failureReason($exception),
                ];

                continue;
            }

            $user->forceFill([
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            UserInvitation::query()
                ->where('user_id', $user->id)
                ->where('id', '!=', $invitation->id)
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now()]);

            $this->audit->log('user.invited', $user, newValues: [
                'email' => $user->email,
                'role' => $existing !== null ? $user->roleLabel() : $roleName,
                'expires_in_minutes' => $expiresInMinutes,
                'existing_account' => $existing !== null,
            ]);

            $sent[] = [
                'email' => $email,
                'existing' => $existing !== null,
            ];
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
        ];
    }

    private function failureReason(Throwable $exception): string
    {
        $detail = trim(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');

        if ($detail === '') {
            return 'The invitation email could not be sent. Check Settings > System email and the application log.';
        }

        return 'The invitation email could not be sent: '.Str::limit($detail, 200);
    }
}
