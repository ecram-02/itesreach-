<?php

namespace Tests\Feature;

use App\Mail\ColleagueInvite;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\SmtpMailer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailThreadingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_invitation_email_gets_a_unique_references_header(): void
    {
        $invite = new ColleagueInvite(
            user: User::factory()->make(),
            url: 'https://reach.stayvanta.com/reset-password/example-token',
            expiresInMinutes: 120,
            roleName: 'Outreach Officer',
        );

        $headers = $invite->headers();

        $this->assertCount(1, $headers->references);
        $this->assertMatchesRegularExpression(
            '/^<[0-9a-f-]{36}@[^>]+>$/',
            $headers->referencesString(),
        );
        $this->assertNotSame(
            $headers->referencesString(),
            $invite->headers()->referencesString(),
        );
    }

    public function test_invitation_email_is_sent_with_the_references_header(): void
    {
        config([
            'mail.default' => 'array',
            'mail.mailers.array' => ['transport' => 'array'],
        ]);
        Mail::purge('array');

        $invite = new ColleagueInvite(
            user: User::factory()->make(),
            url: 'https://reach.stayvanta.com/reset-password/example-token',
            expiresInMinutes: 120,
            roleName: 'Outreach Officer',
        );

        Mail::to('colleague@example.test')->send($invite);

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        $email = $messages->first()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertMatchesRegularExpression(
            '/^<[0-9a-f-]{36}@[^>]+>$/',
            (string) $email->getHeaders()->get('References')?->getBodyAsString(),
        );
    }

    public function test_password_reset_email_gets_a_unique_references_header(): void
    {
        $user = User::factory()->make([
            'name' => 'chisomo.banda@example.test',
            'display_name' => 'Chisomo Banda',
            'email' => 'chisomo.banda@example.test',
        ]);

        $first = $this->referencesFromPasswordReset($user);
        $second = $this->referencesFromPasswordReset($user);

        $this->assertMatchesRegularExpression('/^<[0-9a-f-]{36}@[^>]+>$/', $first);
        $this->assertMatchesRegularExpression('/^<[0-9a-f-]{36}@[^>]+>$/', $second);
        $this->assertNotSame($first, $second);
    }

    public function test_campaign_email_gets_a_unique_references_header(): void
    {
        $transport = new ArrayTransport;
        $mailer = new class($transport) extends SmtpMailer
        {
            public function __construct(private readonly ArrayTransport $testTransport) {}

            public function transport(EmailAccount $account): TransportInterface
            {
                return $this->testTransport;
            }
        };

        $account = new EmailAccount([
            'email' => 'outreach@ites.mw',
            'from_name' => 'ITES Outreach',
        ]);

        $mailer->deliver($account, 'lead@example.com', 'Lead', 'Hello', '<p>Hello</p>', 'Hello', 'first@ites.mw');
        $mailer->deliver($account, 'lead@example.com', 'Lead', 'Hello', '<p>Hello</p>', 'Hello', 'second@ites.mw');

        $first = $transport->messages()[0]->getOriginalMessage();
        $second = $transport->messages()[1]->getOriginalMessage();

        $this->assertInstanceOf(Email::class, $first);
        $this->assertInstanceOf(Email::class, $second);

        $firstReferences = $first->getHeaders()->get('References')?->getBodyAsString();
        $secondReferences = $second->getHeaders()->get('References')?->getBodyAsString();

        $this->assertMatchesRegularExpression('/^<[0-9a-f-]{36}@[^>]+>$/', (string) $firstReferences);
        $this->assertMatchesRegularExpression('/^<[0-9a-f-]{36}@[^>]+>$/', (string) $secondReferences);
        $this->assertNotSame($firstReferences, $secondReferences);
    }

    public function test_campaign_email_keeps_explicit_references(): void
    {
        $transport = new ArrayTransport;
        $mailer = new class($transport) extends SmtpMailer
        {
            public function __construct(private readonly ArrayTransport $testTransport) {}

            public function transport(EmailAccount $account): TransportInterface
            {
                return $this->testTransport;
            }
        };

        $account = new EmailAccount([
            'email' => 'outreach@ites.mw',
            'from_name' => 'ITES Outreach',
        ]);

        $mailer->deliver(
            account: $account,
            toEmail: 'lead@example.com',
            toName: 'Lead',
            subject: 'Hello',
            html: '<p>Hello</p>',
            text: 'Hello',
            messageId: 'reply@ites.mw',
            references: '<original@ites.mw>',
        );

        $email = $transport->messages()[0]->getOriginalMessage();

        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('<original@ites.mw>', $email->getHeaders()->get('References')?->getBodyAsString());
    }

    private function referencesFromPasswordReset(User $user): string
    {
        $message = (new ResetPassword('example-reset-token'))->toMail($user);
        $email = new Email;

        foreach ($message->callbacks as $callback) {
            $callback($email);
        }

        return (string) $email->getHeaders()->get('References')?->getBodyAsString();
    }
}
