<?php

namespace Tests\Feature;

use App\Livewire\Auth\ResetPassword;
use App\Livewire\Users\Index as UsersIndex;
use App\Mail\ColleagueInvite;
use App\Models\EmailAccount;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\ApplicationSettingsService;
use App\Services\InvitationMailer;
use App\Services\UserInviter;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();

        $this->configureSystemMail();
    }

    public function test_administrator_can_invite_colleagues_by_pasting_email_addresses(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->assertSet('showInvite', true)
            ->assertSet('inviteExpiry', 120)
            ->set('inviteEmails', "jane.doe@example.test\njohn.smith@example.test, jane.doe@example.test")
            ->set('inviteRole', RoleCatalogue::OUTREACH_OFFICER)
            ->set('inviteExpiry', 90)
            ->call('sendInvites')
            ->assertHasNoErrors()
            ->assertSet('showInvite', false);

        $jane = User::query()->where('email', 'jane.doe@example.test')->firstOrFail();
        $john = User::query()->where('email', 'john.smith@example.test')->firstOrFail();

        $this->assertSame('jane.doe@example.test', $jane->name);
        $this->assertNull($jane->display_name);
        $this->assertSame('john.smith@example.test', $john->name);
        $this->assertNull($john->display_name);
        $this->assertTrue($jane->is_active);
        $this->assertTrue($jane->hasRole(RoleCatalogue::OUTREACH_OFFICER));
        $this->assertTrue($john->hasRole(RoleCatalogue::OUTREACH_OFFICER));
        $this->assertNull($jane->last_login_at);
        $this->assertNotNull($jane->email_verified_at);
        $this->assertTrue($jane->latestInvitation->isPending());
        $this->assertDatabaseCount('user_invitations', 2);
        $this->assertEqualsWithDelta(now()->addMinutes(90)->timestamp, $jane->latestInvitation->expires_at->timestamp, 3);

        Mail::assertSent(ColleagueInvite::class, function (ColleagueInvite $mail) use ($jane): bool {
            return $mail->hasTo($jane->email)
                && $mail->expiresInMinutes === 90
                && str_contains($mail->url, '/reset-password/')
                && str_contains($mail->url, 'invited=1');
        });

        Mail::assertSentTimes(ColleagueInvite::class, 2);
    }

    public function test_invitation_email_does_not_invent_a_name_from_the_email_address(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'guess.me@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        $sent = null;

        Mail::assertSent(ColleagueInvite::class, function (ColleagueInvite $mail) use (&$sent): bool {
            $sent = $mail;

            return true;
        });

        $this->assertNotNull($sent);

        $html = $sent->render();

        $this->assertStringContainsString('Hello,', $html);
        $this->assertStringNotContainsString('Hello there', $html);
        $this->assertStringNotContainsString('Guess Me', $html);
    }

    public function test_default_expiry_comes_from_application_settings(): void
    {
        Mail::fake();

        app(ApplicationSettingsService::class)->update([
            'users.invite_expiry_minutes' => 45,
        ]);

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->assertSet('inviteExpiry', 45)
            ->set('inviteEmails', 'expiry@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        $invitation = UserInvitation::query()->firstOrFail();

        $this->assertEqualsWithDelta(now()->addMinutes(45)->timestamp, $invitation->expires_at->timestamp, 3);
    }

    public function test_invitations_are_sent_from_the_configured_system_mailbox(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'new.colleague@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        Mail::assertSent(ColleagueInvite::class, function (ColleagueInvite $mail): bool {
            return $mail->hasTo('new.colleague@example.test');
        });

        $this->assertSame('system', config('mail.default'));
        $this->assertSame('info@itesmw.com', config('mail.from.address'));
        $this->assertSame('ITES', config('mail.from.name'));
        $this->assertSame('info@itesmw.com', config('mail.mailers.system.username'));
        $this->assertSame('system-secret', config('mail.mailers.system.password'));
    }

    public function test_invitations_are_blocked_until_the_system_mailbox_is_configured(): void
    {
        app(ApplicationSettingsService::class)->update([
            'mail.system_email' => '',
        ]);

        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'blocked.colleague@example.test')
            ->call('sendInvites')
            ->assertHasErrors('inviteEmails');

        $this->assertDatabaseMissing('users', ['email' => 'blocked.colleague@example.test']);
        Mail::assertNothingSent();
    }

    public function test_invited_colleague_sets_password_and_is_taken_to_mailbox_setup(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'invited@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        $url = null;

        Mail::assertSent(ColleagueInvite::class, function (ColleagueInvite $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        $this->assertNotNull($url);

        [$token, $email] = $this->tokenFromUrl($url);

        Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $email])
            ->assertSet('invited', true)
            ->assertSet('invitationMissing', false)
            ->assertSet('display_name', '')
            ->set('display_name', 'Invited Colleague')
            ->set('password', 'NewPassword123')
            ->set('password_confirmation', 'NewPassword123')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('email-accounts.index', ['onboarding' => 1]));

        $user = User::query()->where('email', 'invited@example.test')->firstOrFail();

        $this->assertSame('Invited Colleague', $user->display_name);
        $this->assertTrue(Hash::check('NewPassword123', $user->password));
        $this->assertNotNull($user->fresh()->latestInvitation->accepted_at);
        $this->assertTrue($user->mailbox_setup_required);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.password_set']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login']);

        Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $email])
            ->assertSet('invitationMissing', true)
            ->assertHasErrors('email');

        $this->get(route('dashboard'))
            ->assertRedirect(route('email-accounts.index', ['onboarding' => 1]));
    }

    public function test_display_name_chosen_at_invitation_updates_a_prepared_mailbox(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'prepared@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        $url = null;

        Mail::assertSent(ColleagueInvite::class, function (ColleagueInvite $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        [$token, $email] = $this->tokenFromUrl($url);
        $user = User::query()->where('email', 'prepared@example.test')->firstOrFail();

        $account = EmailAccount::query()->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => 'prepared@example.test',
            'from_name' => $user->displayName(),
            'smtp_host' => 'mail.ites.mw',
            'smtp_username' => 'prepared@example.test',
            'smtp_password' => 'secret',
            'imap_host' => 'mail.ites.mw',
            'imap_username' => 'prepared@example.test',
            'imap_password' => 'secret',
            'is_active' => true,
        ]);

        Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $email])
            ->assertSet('display_name', '')
            ->set('display_name', 'Prepared Colleague')
            ->set('password', 'NewPassword123')
            ->set('password_confirmation', 'NewPassword123')
            ->call('resetPassword')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertSame('Prepared Colleague', $user->fresh()->display_name);
        $this->assertSame('Prepared Colleague', $account->fresh()->from_name);
        $this->assertFalse($user->fresh()->mailbox_setup_required);
    }

    public function test_invited_colleague_must_confirm_a_display_name(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'no.display@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        $url = null;

        Mail::assertSent(ColleagueInvite::class, function (ColleagueInvite $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        [$token, $email] = $this->tokenFromUrl($url);

        Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $email])
            ->assertSet('display_name', '')
            ->set('display_name', 'no.display@example.test')
            ->set('password', 'NewPassword123')
            ->set('password_confirmation', 'NewPassword123')
            ->call('resetPassword')
            ->assertHasErrors('display_name')
            ->set('display_name', '')
            ->call('resetPassword')
            ->assertHasErrors('display_name');

        $this->assertNull(User::query()->where('email', 'no.display@example.test')->firstOrFail()->latestInvitation->accepted_at);
    }

    public function test_invitation_expires_after_the_configured_minutes(): void
    {
        Mail::fake();

        app(ApplicationSettingsService::class)->update([
            'users.invite_expiry_minutes' => 30,
        ]);

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->assertSet('inviteExpiry', 30)
            ->set('inviteEmails', 'late@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        $url = null;

        Mail::assertSent(ColleagueInvite::class, function (ColleagueInvite $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        [$token, $email] = $this->tokenFromUrl($url);

        try {
            Carbon::setTestNow(now()->addMinutes(31));

            Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $email])
                ->assertSet('invitationMissing', true)
                ->assertHasErrors('email');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertNull(User::query()->where('email', 'late@example.test')->firstOrFail()->latestInvitation->accepted_at);
    }

    public function test_invalid_addresses_are_rejected_before_any_account_is_created(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'valid@example.test, not-an-email')
            ->call('sendInvites')
            ->assertHasErrors('inviteEmails')
            ->assertSet('showInvite', true);

        $this->assertDatabaseMissing('users', ['email' => 'valid@example.test']);
        $this->assertDatabaseCount('user_invitations', 0);
        Mail::assertNothingSent();
    }

    public function test_a_previously_deleted_colleague_can_be_invited_again(): void
    {
        Mail::fake();

        $admin = $this->admin();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'returning@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors();

        $user = User::query()->where('email', 'returning@example.test')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('delete', $user->id);

        $this->assertDatabaseMissing('users', ['email' => 'returning@example.test']);

        Livewire::actingAs($admin)
            ->test(UsersIndex::class)
            ->call('openInvite')
            ->set('inviteEmails', 'returning@example.test')
            ->call('sendInvites')
            ->assertHasNoErrors()
            ->assertSet('showInvite', false);

        $this->assertDatabaseHas('users', ['email' => 'returning@example.test']);
        Mail::assertSentTimes(ColleagueInvite::class, 2);
    }

    public function test_invitation_failures_report_the_underlying_mail_error(): void
    {
        Mail::fake();

        $this->mock(InvitationMailer::class, function ($mock): void {
            $mock->shouldReceive('send')->andThrow(new RuntimeException('SMTP authentication failed.'));
        });

        $admin = $this->admin();

        $results = app(UserInviter::class)->invite(
            ['failed@example.test'],
            RoleCatalogue::OUTREACH_OFFICER,
            120,
            $admin,
        );

        $this->assertCount(1, $results['failed']);
        $this->assertStringContainsString('SMTP authentication failed.', $results['failed'][0]['reason']);
        $this->assertDatabaseMissing('users', ['email' => 'failed@example.test']);
        $this->assertDatabaseCount('user_invitations', 0);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        return $admin;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function tokenFromUrl(?string $url): array
    {
        $this->assertNotNull($url);

        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return [basename($path), (string) ($query['email'] ?? '')];
    }

    private function configureSystemMail(): void
    {
        app(ApplicationSettingsService::class)->update([
            'mail.smtp_host' => 'mail.itesmw.com',
            'mail.smtp_port' => 587,
            'mail.smtp_encryption' => 'tls',
            'mail.imap_host' => 'mail.itesmw.com',
            'mail.imap_port' => 993,
            'mail.imap_encryption' => 'ssl',
            'mail.imap_folder' => 'INBOX',
            'mail.system_email' => 'info@itesmw.com',
            'mail.system_name' => 'ITES',
            'mail.system_password' => 'system-secret',
        ]);
    }
}
