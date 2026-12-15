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

        $html = (new ColleagueInvite(
            user: $user,
            url: 'https://reach.stayvanta.com/reset-password/example-token?invited=1',
            expiresInMinutes: 120,
            roleName: 'Outreach Officer',
            invitedByName: 'Thoko Mwale',
            expiresAtLabel: '15 Dec 2026 at 16:00 CAT',
            companyName: 'ITES',
            supportEmail: 'outreach@ites.mw',
        ))->render();

        $this->assertStringContainsString("You're invited to ITES Reach", $html);
        $this->assertStringContainsString('Set my password', $html);
        $this->assertStringContainsString('#123b5d', $html);
        $this->assertStringContainsString('#14b8a6', $html);
        $this->assertStringContainsString('#2563eb', $html);
        $this->assertStringContainsString('outreach@ites.mw', $html);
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

        $html = view($message->view['html'], $message->viewData)->render();
        $text = view($message->view['text'], $message->viewData)->render();

        $this->assertStringContainsString('Reset my password', $html);
        $this->assertStringContainsString('example-reset-token', $html);
        $this->assertStringContainsString('#123b5d', $html);
        $this->assertStringContainsString('#14b8a6', $html);
        $this->assertStringContainsString('#2563eb', $html);
        $this->assertStringContainsString('Reset your ITES Reach password', $text);
        $this->assertStringContainsString('example-reset-token', $text);
    }
}
