<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\User;
use App\Services\ImapSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ImapSyncFilteringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_unrelated_inbox_mail_is_not_recorded_as_a_response(): void
    {
        $account = $this->account();

        $result = $this->import($account, $this->rawMessage(
            fromEmail: 'newsletter@example.test',
            subject: 'Cisco U. Spotlight kicks off tomorrow',
        ));

        $this->assertSame('ignored', $result);
        $this->assertSame(0, EmailMessage::query()->incoming()->count());
    }

    public function test_mail_from_a_contact_is_ignored_until_a_campaign_was_sent_to_them(): void
    {
        $account = $this->account();
        $contact = $this->contact('known.contact@example.test');

        $result = $this->import($account, $this->rawMessage(
            fromEmail: $contact->email,
            subject: 'An old unrelated message',
        ));

        $this->assertSame('ignored', $result);
        $this->assertSame(0, EmailMessage::query()->incoming()->count());
    }

    public function test_mail_from_a_contact_is_kept_for_review_after_a_successful_send(): void
    {
        $account = $this->account();
        $contact = $this->contact('recipient@example.test');

        $this->outgoing($account, $contact, sentAt: CarbonImmutable::parse('2026-12-10 08:00:00'));

        $result = $this->import($account, $this->rawMessage(
            fromEmail: $contact->email,
            subject: 'Re: Partnership with ITES',
            receivedAt: CarbonImmutable::parse('2026-12-10 10:30:00'),
        ));

        $this->assertSame('review', $result);

        $message = EmailMessage::query()->incoming()->sole();
        $this->assertSame($contact->id, $message->contact_id);
        $this->assertTrue($message->needs_review);
        $this->assertSame('sender', $message->match_method);
    }

    public function test_mail_from_a_contact_contacted_only_from_another_mailbox_is_ignored(): void
    {
        $account = $this->account();
        $otherAccount = $this->account('other');
        $contact = $this->contact('recipient@example.test');

        $this->outgoing($otherAccount, $contact, sentAt: CarbonImmutable::parse('2026-12-10 08:00:00'));

        $result = $this->import($account, $this->rawMessage(
            fromEmail: $contact->email,
            subject: 'Re: Partnership with ITES',
            receivedAt: CarbonImmutable::parse('2026-12-10 10:30:00'),
        ));

        $this->assertSame('ignored', $result);
        $this->assertSame(0, EmailMessage::query()->incoming()->count());
    }

    public function test_mail_received_before_the_campaign_send_is_ignored(): void
    {
        $account = $this->account();
        $contact = $this->contact('recipient@example.test');

        $this->outgoing($account, $contact, sentAt: CarbonImmutable::parse('2026-12-10 12:00:00'));

        $result = $this->import($account, $this->rawMessage(
            fromEmail: $contact->email,
            subject: 'Older message',
            receivedAt: CarbonImmutable::parse('2026-12-10 09:00:00'),
        ));

        $this->assertSame('ignored', $result);
    }

    private function import(EmailAccount $account, FakeImapMessage $raw): string
    {
        $service = app(ImapSyncService::class);
        $method = new \ReflectionMethod($service, 'importMessage');
        $method->setAccessible(true);

        return $method->invoke($service, $account, $raw);
    }

    private function account(string $suffix = 'main'): EmailAccount
    {
        $user = User::factory()->create(['is_active' => true]);

        return EmailAccount::query()->create([
            'user_id' => $user->id,
            'name' => 'Mailbox '.$suffix,
            'email' => 'outreach.'.$suffix.'@example.test',
            'from_name' => 'ITES Outreach',
            'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'test',
            'smtp_password' => 'secret',
            'imap_host' => 'imap.example.test',
            'imap_username' => 'test',
            'imap_password' => 'secret',
            'is_active' => true,
        ]);
    }

    private function contact(string $email): Contact
    {
        return Contact::query()->create([
            'first_name' => 'Test',
            'last_name' => 'Recipient',
            'email' => $email,
            'status' => Contact::STATUS_CONTACTED,
        ]);
    }

    private function outgoing(EmailAccount $account, Contact $contact, CarbonImmutable $sentAt): EmailMessage
    {
        return EmailMessage::query()->create([
            'email_account_id' => $account->id,
            'contact_id' => $contact->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_SENT,
            'sent_at' => $sentAt,
            'subject' => 'Partnership with ITES',
            'from_email' => $account->email,
            'to_email' => $contact->email,
        ]);
    }

    private function rawMessage(
        string $fromEmail,
        string $subject,
        ?CarbonImmutable $receivedAt = null,
        string $inReplyTo = '',
        string $references = '',
        array $headers = [],
    ): FakeImapMessage {
        return new FakeImapMessage(
            messageId: 'incoming-'.uniqid().'@example.test',
            fromEmail: $fromEmail,
            fromName: 'Inbox Sender',
            subject: $subject,
            receivedAt: $receivedAt ?? CarbonImmutable::parse('2026-12-10 10:00:00'),
            bodyHtml: '<p>Message body</p>',
            bodyText: 'Message body',
            inReplyTo: $inReplyTo,
            references: $references,
            headers: $headers,
        );
    }
}

class FakeImapMessage
{
    public int $uid;

    public function __construct(
        private string $messageId,
        private string $fromEmail,
        private string $fromName,
        private string $subject,
        private CarbonImmutable $receivedAt,
        private string $bodyHtml,
        private string $bodyText,
        private string $inReplyTo,
        private string $references,
        private array $headers,
    ) {
        $this->uid = random_int(1, 100000);
    }

    public function getMessageId(): Collection
    {
        return collect([$this->messageId]);
    }

    public function getFrom(): Collection
    {
        return collect([(object) ['mail' => $this->fromEmail, 'personal' => $this->fromName]]);
    }

    public function getSubject(): Collection
    {
        return collect([$this->subject]);
    }

    public function getDate(): Collection
    {
        return collect([$this->receivedAt]);
    }

    public function getHTMLBody(): string
    {
        return $this->bodyHtml;
    }

    public function getTextBody(): string
    {
        return $this->bodyText;
    }

    public function getInReplyTo(): Collection
    {
        return collect([$this->inReplyTo]);
    }

    public function getReferences(): Collection
    {
        return collect([$this->references]);
    }

    public function getHeader(): object
    {
        $headers = array_change_key_case($this->headers, CASE_LOWER);

        return new class($headers)
        {
            public function __construct(private array $headers) {}

            public function get(string $key): Collection
            {
                return collect([$this->headers[strtolower($key)] ?? null]);
            }

            public function has(string $key): bool
            {
                return array_key_exists(strtolower($key), $this->headers);
            }
        };
    }
}
