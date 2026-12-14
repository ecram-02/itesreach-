<?php

namespace App\Livewire\Auth;

use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.auth')]
#[Title('Choose a new password')]
class ResetPassword extends Component
{
    #[Locked]
    public string $token = '';

    public string $email = '';

    public string $display_name = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $invited = false;

    public bool $invitationMissing = false;

    #[Locked]
    public ?int $invitationId = null;

    public function mount(string $token, ?string $email = null): void
    {
        $this->token = $token;
        $this->email = (string) ($email ?? request('email', ''));
        $this->invited = request()->boolean('invited');

        $invitation = UserInvitation::findByToken($this->token);

        if ($invitation !== null) {
            $this->invited = true;

            if (! $invitation->isPending()) {
                $this->invitationMissing = true;
                $this->addError('email', 'This invitation link has expired or has already been used. Ask an administrator to send a new one.');

                return;
            }

            if ($this->email === '') {
                $this->email = $invitation->user->email;
            } elseif (strcasecmp($invitation->user->email, $this->email) !== 0) {
                $this->invitationMissing = true;
                $this->addError('email', 'This invitation link is not valid for that email address.');

                return;
            }

            $this->invitationId = $invitation->id;
            $this->email = $invitation->user->email;
            $this->display_name = (string) $invitation->user->display_name;
        } elseif ($this->invited) {
            $this->invitationMissing = true;
            $this->addError('email', 'This invitation link is no longer valid. Ask an administrator to send a new one.');
        }
    }

    public function resetPassword(): void
    {
        $rules = [
            'token' => ['required'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(10)->letters()->mixedCase()->numbers()],
        ];

        if ($this->invitationId !== null) {
            $rules['display_name'] = ['required', 'string', 'max:120', 'not_regex:/@/'];
        }

        $this->validate($rules, [
            'display_name.not_regex' => 'Enter your real name. An email address cannot be your sender name.',
        ]);

        if ($this->invitationId !== null) {
            $this->completeInvitationReset();

            return;
        }

        if ($this->invited) {
            $this->invitationMissing = true;
            $this->addError('email', 'This invitation link has expired or has already been used. Ask an administrator to send a new one.');

            return;
        }

        $status = Password::reset(
            [
                'email' => strtolower($this->email),
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                UserInvitation::query()
                    ->where('user_id', $user->id)
                    ->whereNull('accepted_at')
                    ->update(['accepted_at' => now()]);

                app(AuditLogger::class)->log('auth.password_reset', $user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->addError('email', __($status));

            return;
        }

        $this->finish($this->email, 'Your password has been reset. You can now sign in.');
    }

    private function completeInvitationReset(): void
    {
        $invitation = UserInvitation::query()->with('user')->find($this->invitationId);

        if ($invitation === null || ! $invitation->isPending()) {
            $this->invitationMissing = true;
            $this->addError('email', 'This invitation link has expired or has already been used. Ask an administrator to send a new one.');

            return;
        }

        $user = $invitation->user;

        if (strcasecmp($user->email, $this->email) !== 0) {
            $this->invitationMissing = true;
            $this->addError('email', 'This invitation link is not valid for that email address.');

            return;
        }

        $claimed = false;

        DB::transaction(function () use ($invitation, $user, &$claimed): void {
            $claimed = UserInvitation::query()
                ->whereKey($invitation->id)
                ->whereNull('accepted_at')
                ->where('expires_at', '>', now())
                ->update(['accepted_at' => now()]) === 1;

            if (! $claimed) {
                return;
            }

            $user->forceFill([
                'display_name' => trim($this->display_name),
                'password' => Hash::make($this->password),
                'remember_token' => Str::random(60),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            UserInvitation::query()
                ->where('user_id', $user->id)
                ->where('id', '!=', $invitation->id)
                ->whereNull('accepted_at')
                ->update(['expires_at' => now()]);
        });

        if (! $claimed) {
            $this->invitationMissing = true;
            $this->addError('email', 'This invitation link has expired or has already been used. Ask an administrator to send a new one.');

            return;
        }

        app(AuditLogger::class)->log('auth.password_set', $user, metadata: [
            'invitation_id' => $invitation->id,
        ]);

        $needsMailbox = ! $user->emailAccounts()->where('is_active', true)->exists();

        if ($needsMailbox) {
            $user->forceFill(['mailbox_setup_required' => true])->save();
        }

        Auth::login($user);
        session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        app(AuditLogger::class)->log('auth.login', $user, metadata: ['ip' => request()->ip(), 'invitation' => true]);

        session()->flash('status', $needsMailbox
            ? 'Your password is set. Connect your mailbox to finish setting up your account.'
            : 'Your password is set. Welcome to ITES Reach.');

        $this->redirect($needsMailbox
            ? route('email-accounts.index', ['onboarding' => 1])
            : route('dashboard'));
    }

    private function finish(string $email, string $message): void
    {
        session()->flash('status', $message);
        session()->flash('login_email', $email);

        $this->redirect(route('login'));
    }

    public function render()
    {
        return view('livewire.auth.reset-password');
    }
}
