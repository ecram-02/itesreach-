<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\User;
use App\Services\SendingGuard;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendingGuardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_sending_is_allowed_inside_the_working_window(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 10:00', 'Africa/Blantyre'));

        [$campaign] = $this->context();

        $this->assertNull(app(SendingGuard::class)->nextWindowAt($campaign));
    }

    public function test_weekend_sending_is_deferred_to_monday_morning(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-12 10:00', 'Africa/Blantyre'));

        [$campaign] = $this->context();

        $retry = app(SendingGuard::class)->nextWindowAt($campaign);

        $this->assertNotNull($retry);
        $this->assertSame('2026-12-14 08:00:00', $retry->format('Y-m-d H:i:s'));
    }

    public function test_sending_outside_the_window_is_deferred_to_the_next_window(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 18:30', 'Africa/Blantyre'));

        [$campaign] = $this->context();

        $retry = app(SendingGuard::class)->nextWindowAt($campaign);

        $this->assertNotNull($retry);
        $this->assertSame('2026-12-10 08:00:00', $retry->format('Y-m-d H:i:s'));
    }

    public function test_daily_limit_only_counts_successful_sends(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-09 10:00', 'Africa/Blantyre'));

        [$campaign, $account, $contact] = $this->context(accountLimit: 1);

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_FAILED,
            'sent_at' => now(),
        ]);

        $this->assertNull(app(SendingGuard::class)->dailyLimitRetryAt($campaign, $account));

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_SENT,
            'sent_at' => now(),
        ]);

        $retry = app(SendingGuard::class)->dailyLimitRetryAt($campaign, $account);

        $this->assertNotNull($retry);
        $this->assertSame('2026-12-10 08:00:00', $retry->format('Y-m-d H:i:s'));
    }

    public function test_per_minute_limit_uses_the_lower_account_and_global_value(): void
    {
        [$campaign, $account] = $this->context(perMinute: 10);

        $this->assertSame(10, app(SendingGuard::class)->perMinuteLimit($account));

        $account->update(['per_minute_limit' => 90]);

        $this->assertSame(30, app(SendingGuard::class)->perMinuteLimit($account->fresh()));
    }

    /**
     * @return array{0: Campaign, 1: EmailAccount, 2: Contact}
     */
    private function context(int $accountLimit = 500, int $perMinute = 30): array
    {
        $owner = User::query()->first()
            ?? User::factory()->create(['is_active' => true]);

        $account = EmailAccount::query()->create([
            'name' => 'Guard mailbox',
            'email' => 'guard'.uniqid().'@example.test',
            'from_name' => 'Guard Test',
            'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'test',
            'smtp_password' => 'secret',
            'imap_host' => 'imap.example.test',
            'imap_username' => 'test',
            'imap_password' => 'secret',
            'daily_limit' => $accountLimit,
            'per_minute_limit' => $perMinute,
            'is_active' => true,
        ]);

        $contact = Contact::query()->create([
            'first_name' => 'Guard',
            'last_name' => 'Contact',
            'email' => 'guard.contact.'.uniqid().'@example.test',
        ]);

        $campaign = Campaign::query()->create([
            'name' => 'Guard campaign',
            'email_account_id' => $account->id,
            'owner_id' => $owner->id,
            'subject' => 'Guard subject',
            'status' => Campaign::STATUS_ACTIVE,
            'sending_window_start' => '08:00',
            'sending_window_end' => '17:00',
            'timezone' => 'Africa/Blantyre',
        ]);

        return [$campaign, $account, $contact];
    }
}
