<?php

namespace Tests\Feature;

use App\Mail\ColleagueInvite;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_invitation_email_uses_the_system_theme(): void
    {
        $user = User::factory()->make([
            'name' => 'chisomo.banda@example.test',
            'display_name' => 'Chisomo Banda',
            'email' => 'chisomo.banda@example.test',
        ]);

        $invite = new ColleagueInvite(
            url: 'https://reach.stayvanta.com/reset-password/example-token?invited=1',
            expiresInMinutes: 120,
            roleName: 'Outreach Officer',
            expiresAtLabel: '15 Dec 2026 at 16:00 CAT',
            companyName: 'ITES',
            supportEmail: 'outreach@ites.mw',
        );

        $html = $invite->render();

        $textData = [
            'url' => $invite->url,
            'expiresInMinutes' => $invite->expiresInMinutes,
            'roleName' => $invite->roleName,
            'expiresAtLabel' => $invite->expiresAtLabel,
            'companyName' => $invite->companyName,
            'supportEmail' => $invite->supportEmail,
            'user' => $user,
            'invitedByName' => 'Thoko Mwale',
        ];

        $text = view('emails.colleague-invite-text', $textData)->render();

        $textWithoutExpiryLabel = view('emails.colleague-invite-text', array_merge($textData, [
            'expiresAtLabel' => '',
        ]))->render();

        $this->assertStringContainsString('Hello,', $text);
        $this->assertStringNotContainsString('Chisomo Banda', $text);
        $this->assertStringNotContainsString('Thoko Mwale', $text);
        $this->assertStringContainsString('This link expires in 120 minutes (15 Dec 2026 at 16:00 CAT) and can only be used once.', $text);
        $this->assertStringContainsString($invite->url, $text);
        $this->assertStringContainsString('Set your password to finish setting up your account:', $text);
        $this->assertStringContainsString('This link expires in 120 minutes and can only be used once.', $textWithoutExpiryLabel);

        $this->assertStringContainsString("You're invited to ITES Reach", $html);
        $this->assertStringContainsString('Hello,', $html);
        $this->assertStringNotContainsString('Chisomo Banda', $html);
        $this->assertStringNotContainsString('Thoko Mwale', $html);
        $this->assertStringNotContainsString('Hello there', $html);
        $this->assertStringContainsString('Set my password', $html);
        $this->assertStringContainsString('#0b2b44', $html);
        $this->assertStringContainsString('#2563eb', $html);
        $this->assertStringContainsString('outreach@ites.mw', $html);
        $this->assertStringContainsString('ites-reach-logo-email.png', $html);
        $this->assertFileExists(public_path('images/ites-reach-logo-email.png'));
        $this->assertStringNotContainsString('height:3px', $html);
        $this->assertStringNotContainsString('#14b8a6', $html);
        $this->assertStringNotContainsString('#F5C400', $html);
    }

    public function test_password_reset_email_uses_the_system_theme(): void
    {
        $user = User::factory()->make([
            'name' => 'chisomo.banda@example.test',
            'display_name' => 'Chisomo Banda',
            'email' => 'chisomo.banda@example.test',
        ]);

        $notification = new ResetPassword('example-reset-token');
        $message = $notification->toMail($user);

        $this->assertSame('Reset your ITES Reach password', $message->subject);
        $this->assertIsArray($message->view);
        $this->assertArrayNotHasKey('user', $message->viewData);

        $viewData = array_merge($message->viewData, ['user' => $user]);
        $html = view($message->view['html'], $viewData)->render();
        $text = view($message->view['text'], $viewData)->render();

        $this->assertStringContainsString('Hello,', $html);
        $this->assertStringContainsString('Hello,', $text);
        $this->assertStringNotContainsString('Chisomo Banda', $html);
        $this->assertStringNotContainsString('Chisomo Banda', $text);
        $this->assertStringContainsString('Reset my password', $html);
        $this->assertStringContainsString('example-reset-token', $html);
        $this->assertStringContainsString('#0b2b44', $html);
        $this->assertStringContainsString('#2563eb', $html);
        $this->assertStringContainsString('ites-reach-logo-email.png', $html);
        $this->assertStringNotContainsString('height:3px', $html);
        $this->assertStringNotContainsString('#14b8a6', $html);
        $this->assertStringContainsString('Reset your ITES Reach password', $text);
        $this->assertStringContainsString('example-reset-token', $text);
    }
}
