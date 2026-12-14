<?php

namespace Tests\Feature;

use App\Jobs\SendEmailMessage;
use App\Livewire\Campaigns\Index as CampaignsIndex;
use App\Livewire\Campaigns\Show as CampaignShow;
use App\Livewire\Responses\Index as ResponsesIndex;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\DailyReport;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\FollowUpRule;
use App\Models\ScheduledFollowUp;
use App\Models\Suppression;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\EmailRenderer;
use App\Services\FollowUpScheduler;
use App\Services\ReportService;
use App\Services\SmtpMailer;
use App\Support\Access\RoleCatalogue;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class OutreachSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_default_repeat_rule_has_three_delay_steps(): void
    {
        $rule = FollowUpRule::query()->where('is_default', true)->with('steps')->firstOrFail();

        $this->assertCount(3, $rule->steps);
        $this->assertSame([3, 4, 7], $rule->steps->pluck('delay_days')->all());
    }

    public function test_weekly_report_covers_monday_to_friday_cutoff_and_creates_versions(): void
    {
        $service = app(ReportService::class);
        $actor = $this->admin();

        $report = $service->generateWeekly('2026-12-11 13:45', $actor);

        $this->assertSame('2026-12-07', $report->week_start->toDateString());
        $this->assertSame('2026-12-06 22:00:00', $report->period_start_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-11 11:00:00', $report->period_end_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(1, $report->version);
        $this->assertTrue($report->is_current);

        $second = $service->generateWeekly('2026-12-11 14:00', $actor, true);

        $this->assertSame(2, $second->version);
        $this->assertTrue($second->is_current);
        $this->assertFalse($report->fresh()->is_current);
        $this->assertSame(2, WeeklyReport::query()->whereDate('week_start', '2026-12-07')->count());
    }

    public function test_weekly_report_is_only_generated_once_per_period_without_force(): void
    {
        $service = app(ReportService::class);
        $service->generateWeekly('2026-12-11 13:45');

        $this->expectException(\RuntimeException::class);

        $service->generateWeekly('2026-12-11 14:00');
    }

    public function test_daily_report_duplicate_is_blocked_until_forced(): void
    {
        $service = app(ReportService::class);

        $report = $service->generateDaily('2026-12-10');
        $this->assertSame('2026-12-10', $report->report_date->toDateString());

        try {
            $service->generateDaily('2026-12-10');
            $this->fail('A duplicate daily report was generated without force.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('already exists', $exception->getMessage());
        }

        $refreshed = $service->generateDaily('2026-12-10', null, true);
        $this->assertSame(1, DailyReport::query()->whereDate('report_date', '2026-12-10')->count());
        $this->assertSame($report->id, $refreshed->id);
    }

    public function test_report_summary_counts_only_verified_successful_sends_and_received_replies(): void
    {
        [, $contact, $account, $campaign, $member] = $this->campaignContext();

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_SENT,
            'sent_at' => CarbonImmutable::parse('2026-12-10 10:00', 'Africa/Blantyre')->utc(),
        ]);

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_CANCELLED,
            'sent_at' => CarbonImmutable::parse('2026-12-10 11:00', 'Africa/Blantyre')->utc(),
        ]);

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_INCOMING,
            'kind' => EmailMessage::KIND_REPLY,
            'status' => EmailMessage::STATUS_RECEIVED,
            'received_at' => CarbonImmutable::parse('2026-12-10 12:00', 'Africa/Blantyre')->utc(),
        ]);

        $summary = app(ReportService::class)->summary(
            CarbonImmutable::parse('2026-12-10 00:00', 'Africa/Blantyre'),
            CarbonImmutable::parse('2026-12-11 00:00', 'Africa/Blantyre'),
        );

        $this->assertSame(1, $summary['sent']);
        $this->assertSame(1, $summary['replies']);
        $this->assertSame(100.0, $summary['response_rate']);
    }

    public function test_follow_ups_are_limited_and_cancelled_when_the_contact_responds(): void
    {
        [$campaign, $contact, , , $member, $rule] = $this->campaignContext(withRule: true);

        $scheduled = app(FollowUpScheduler::class)->scheduleFor(
            $member,
            CarbonImmutable::parse('2026-12-07 10:00', 'Africa/Blantyre'),
        );

        $this->assertSame(3, $scheduled);
        $this->assertSame(3, ScheduledFollowUp::query()->where('campaign_contact_id', $member->id)->count());
        $this->assertSame(3, $member->fresh()->follow_up_count);
        $this->assertNotNull($member->fresh()->next_follow_up_at);

        $cancelled = app(FollowUpScheduler::class)->cancelFor($member, 'contact_responded');

        $this->assertSame(3, $cancelled);
        $this->assertSame(0, ScheduledFollowUp::query()
            ->where('campaign_contact_id', $member->id)
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->count());
        $this->assertNull($member->fresh()->next_follow_up_at);
    }

    public function test_repeat_email_uses_the_campaign_message(): void
    {
        [$campaign, $contact, , , $member] = $this->campaignContext(withRule: true);

        $campaign->forceFill([
            'body_html' => '<p>Dear {{first_name}}, this is the campaign message.</p>',
        ])->save();

        $content = app(EmailRenderer::class)->render(
            $contact,
            $campaign->fresh(),
            $member,
        );

        $this->assertSame('Test subject', $content['subject']);
        $this->assertStringContainsString('Dear Test, this is the campaign message.', $content['html']);
    }

    public function test_campaign_emails_include_the_sender_signature_before_the_unsubscribe_footer(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $account->update(['signature' => "Ecram Mnthali\nITES Outreach"]);

        $campaign->forceFill([
            'body_html' => '<p>Dear {{first_name}}, this is the campaign message.</p>',
        ])->save();

        $content = app(EmailRenderer::class)->render(
            $contact,
            $campaign->fresh(),
            $member,
        );

        $this->assertStringContainsString('this is the campaign message.', $content['html']);
        $this->assertStringContainsString('Ecram Mnthali', $content['html']);
        $this->assertStringContainsString('ITES Outreach', $content['html']);

        $signaturePosition = strpos($content['html'], 'Ecram Mnthali');
        $unsubscribePosition = strpos($content['html'], 'Unsubscribe from future outreach');

        $this->assertNotFalse($signaturePosition);
        $this->assertNotFalse($unsubscribePosition);
        $this->assertLessThan($unsubscribePosition, $signaturePosition);
        $this->assertStringContainsString('Ecram Mnthali', $content['text']);
        $this->assertStringContainsString('ITES Outreach', $content['text']);
    }

    public function test_html_signatures_keep_safe_formatting_and_drop_scripts_and_event_handlers(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $account->update(['signature' => '<p style="color: #123456; font-weight: 700" onclick="alert(1)">'
            .'Ecram <strong>Mnthali</strong></p>'
            .'<script>alert(1)</script>'
            .'<a href="javascript:alert(1)" style="text-decoration: none">ITES</a>']);

        $content = app(EmailRenderer::class)->render(
            $contact,
            $campaign->fresh(),
            $member,
        );

        $this->assertStringContainsString(
            '<p style="color: #123456; font-weight: 700">Ecram <strong>Mnthali</strong></p>',
            $content['html'],
        );
        $this->assertStringContainsString('<a style="text-decoration: none">ITES</a>', $content['html']);
        $this->assertStringNotContainsString('<script', $content['html']);
        $this->assertStringNotContainsString('onclick', $content['html']);
        $this->assertStringNotContainsString('javascript:', $content['html']);
        $this->assertStringContainsString('Ecram Mnthali', $content['text']);
    }

    public function test_plain_text_signatures_keep_email_addresses_in_angle_brackets(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $account->update(['signature' => "Ecram Mnthali\nITES <info@itesmw.com>"]);

        $content = app(EmailRenderer::class)->render(
            $contact,
            $campaign->fresh(),
            $member,
        );

        $this->assertStringContainsString('Ecram Mnthali<br>', $content['html']);
        $this->assertStringContainsString('ITES &lt;info@itesmw.com&gt;', $content['html']);
        $this->assertStringContainsString('ITES <info@itesmw.com>', $content['text']);
    }

    public function test_html_signature_files_with_style_blocks_are_inlined_before_sending(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $account->update(['signature' => '<!doctype html><html><head>'
            .'<style>.sig-name{color:#123456;font-weight:700}</style>'
            .'</head><body><p class="sig-name">Ecram <strong>Mnthali</strong></p>'
            .'<p>ITES Outreach</p></body></html>']);

        $content = app(EmailRenderer::class)->render(
            $contact,
            $campaign->fresh(),
            $member,
        );

        $this->assertStringContainsString(
            '<p style="color: #123456; font-weight: 700">Ecram <strong>Mnthali</strong></p>',
            $content['html'],
        );
        $this->assertStringContainsString('<p>ITES Outreach</p>', $content['html']);
        $this->assertStringNotContainsString('<style', $content['html']);
        $this->assertStringContainsString('ITES Outreach', $content['text']);
    }

    public function test_html_signature_files_keep_document_level_typography(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $account->update(['signature' => '<!doctype html><html><head>'
            .'<style>.sig-name{color:#123456;font-weight:700}</style>'
            .'</head><body style="font-family: Georgia, serif; font-size: 15px; color: #222;">'
            .'<p class="sig-name">Ecram <strong>Mnthali</strong></p>'
            .'<p>ITES Outreach</p></body></html>']);

        $content = app(EmailRenderer::class)->render(
            $contact,
            $campaign->fresh(),
            $member,
        );

        $this->assertStringContainsString(
            '<div style="font-family: Georgia, serif; font-size: 15px; color: #222">',
            $content['html'],
        );
        $this->assertStringContainsString(
            '<p style="color: #123456; font-weight: 700">Ecram <strong>Mnthali</strong></p>',
            $content['html'],
        );
        $this->assertStringContainsString('<p>ITES Outreach</p>', $content['html']);
        $this->assertStringContainsString('ITES Outreach', $content['text']);
    }

    public function test_repeat_emails_send_as_fresh_messages_without_threading_headers(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Africa/Blantyre'));

        [$campaign, $contact, $account, , $member] = $this->campaignContext(withRule: true);

        $campaign->forceFill([
            'body_html' => '<p>Dear {{first_name}}, this is the campaign message.</p>',
        ])->save();

        $scheduled = ScheduledFollowUp::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'sequence' => 1,
            'status' => ScheduledFollowUp::STATUS_PENDING,
            'scheduled_for' => now()->subMinute(),
            'timezone' => 'Africa/Blantyre',
        ]);

        $content = app(EmailRenderer::class)->render(
            $contact,
            $campaign->fresh(),
            $member,
        );

        $message = EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'scheduled_follow_up_id' => $scheduled->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_FOLLOW_UP,
            'status' => EmailMessage::STATUS_QUEUED,
            'subject' => $content['subject'],
            'body_html' => $content['html'],
            'body_text' => strip_tags($content['html']),
            'from_email' => $account->email,
            'to_email' => $contact->email,
        ]);

        $mailer = new class extends SmtpMailer
        {
            /** @var array<int, array<string, mixed>> */
            public array $deliveries = [];

            public function deliver(
                EmailAccount $account,
                string $toEmail,
                string $toName,
                string $subject,
                string $html,
                string $text,
                string $messageId,
                ?string $inReplyTo = null,
                ?string $references = null,
                array $headers = [],
            ): void {
                $this->deliveries[] = compact(
                    'toEmail',
                    'subject',
                    'html',
                    'messageId',
                    'inReplyTo',
                    'references',
                    'headers',
                );
            }

            public function messageId(EmailAccount $account): string
            {
                return 'repeat.'.uniqid().'@example.test';
            }
        };

        $this->app->instance(SmtpMailer::class, $mailer);

        app()->call([new SendEmailMessage($message->id), 'handle']);

        $this->assertCount(1, $mailer->deliveries);

        $delivery = $mailer->deliveries[0];

        $this->assertSame($contact->email, $delivery['toEmail']);
        $this->assertSame('Test subject', $delivery['subject']);
        $this->assertStringContainsString('Dear Test, this is the campaign message.', $delivery['html']);
        $this->assertNull($delivery['inReplyTo']);
        $this->assertNull($delivery['references']);
        $this->assertArrayNotHasKey('In-Reply-To', $delivery['headers']);
        $this->assertArrayNotHasKey('References', $delivery['headers']);

        $this->assertSame(EmailMessage::STATUS_SENT, $message->fresh()->status);
        $this->assertNotNull($message->fresh()->message_id);
        $this->assertSame(ScheduledFollowUp::STATUS_SENT, $scheduled->fresh()->status);
    }

    public function test_suppressed_address_cancels_a_queued_message_before_smtp(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        Suppression::query()->create([
            'email' => $contact->email,
            'reason' => Suppression::REASON_MANUAL,
            'source' => 'test',
        ]);

        $message = EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_QUEUED,
            'subject' => 'Should not send',
            'from_email' => $account->email,
            'to_email' => $contact->email,
        ]);

        app()->call([new SendEmailMessage($message->id), 'handle']);

        $this->assertSame(EmailMessage::STATUS_CANCELLED, $message->fresh()->status);
        $this->assertStringContainsString('suppression', strtolower((string) $message->fresh()->failure_reason));
    }

    public function test_manual_reply_match_cancels_follow_ups_only_for_the_matched_campaign(): void
    {
        $admin = $this->admin();
        [$campaignA, $contact, $account, , $memberA] = $this->campaignContext(owner: $admin);
        [$campaignB, , , , $memberB] = $this->campaignContext(owner: $admin, contact: $contact, account: $account);

        foreach ([[$campaignA, $memberA, 1], [$campaignB, $memberB, 1]] as [$campaign, $member, $sequence]) {
            ScheduledFollowUp::query()->create([
                'campaign_id' => $campaign->id,
                'contact_id' => $contact->id,
                'campaign_contact_id' => $member->id,
                'sequence' => $sequence,
                'status' => ScheduledFollowUp::STATUS_PENDING,
                'scheduled_for' => now()->addDay(),
                'timezone' => 'Africa/Blantyre',
            ]);
        }

        $reply = EmailMessage::query()->create([
            'contact_id' => $contact->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_INCOMING,
            'kind' => EmailMessage::KIND_REPLY,
            'status' => EmailMessage::STATUS_RECEIVED,
            'subject' => 'Re: Introduction',
            'body_text' => 'Thank you, this is relevant. Please call me.',
            'from_email' => $contact->email,
            'to_email' => $account->email,
            'received_at' => now(),
            'needs_review' => true,
            'review_status' => 'pending',
        ]);

        Livewire::actingAs($admin)
            ->test(ResponsesIndex::class)
            ->call('openReview', $reply->id)
            ->set('matchCampaignId', $campaignA->id)
            ->call('match')
            ->assertHasNoErrors();

        $this->assertSame(ScheduledFollowUp::STATUS_CANCELLED, ScheduledFollowUp::query()
            ->where('campaign_contact_id', $memberA->id)->sole()->status);
        $this->assertSame(ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::query()
            ->where('campaign_contact_id', $memberB->id)->sole()->status);
        $this->assertSame(CampaignContact::STATUS_RESPONDED, $memberA->fresh()->status);
        $this->assertSame(Contact::STATUS_RESPONDED, $contact->fresh()->status);
        $this->assertFalse((bool) $reply->fresh()->needs_review);
    }

    public function test_campaign_listing_deletes_a_draft_and_records_an_audit_entry(): void
    {
        $admin = $this->admin();
        [$campaign] = $this->campaignContext();
        $campaign->update(['status' => Campaign::STATUS_DRAFT]);

        Livewire::actingAs($admin)
            ->test(CampaignsIndex::class)
            ->call('delete', $campaign->id)
            ->assertHasNoErrors();

        $this->assertModelMissing($campaign);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'campaign.deleted',
            'auditable_id' => $campaign->id,
        ]);
    }

    public function test_campaign_listing_deletes_an_active_campaign_and_cancels_pending_sends(): void
    {
        $admin = $this->admin();
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $this->assertTrue($admin->can('delete', $campaign));

        $queued = EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_QUEUED,
            'subject' => 'Queued before deletion',
        ]);

        $followUp = ScheduledFollowUp::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'sequence' => 1,
            'status' => ScheduledFollowUp::STATUS_PENDING,
            'scheduled_for' => now()->addDay(),
            'timezone' => 'Africa/Blantyre',
        ]);

        Livewire::actingAs($admin)
            ->test(CampaignsIndex::class)
            ->call('delete', $campaign->id)
            ->assertHasNoErrors();

        $this->assertModelMissing($campaign);
        $this->assertDatabaseHas('email_messages', [
            'id' => $queued->id,
            'campaign_id' => null,
            'status' => EmailMessage::STATUS_CANCELLED,
        ]);
        $this->assertDatabaseMissing('scheduled_follow_ups', ['id' => $followUp->id]);
    }

    public function test_campaign_listing_delete_is_denied_without_permission(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->assignRole(RoleCatalogue::REPORT_VIEWER);

        [$campaign] = $this->campaignContext();
        $campaign->update(['status' => Campaign::STATUS_DRAFT]);

        Livewire::actingAs($viewer)
            ->test(CampaignsIndex::class)
            ->call('delete', $campaign->id)
            ->assertForbidden();

        $this->assertModelExists($campaign);
    }

    public function test_campaign_detail_shows_delivery_and_engagement_tracking(): void
    {
        $admin = $this->admin();
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_SENT,
            'sent_at' => now()->subHour(),
            'open_count' => 2,
            'opened_at' => now()->subMinutes(30),
            'click_count' => 1,
            'clicked_at' => now()->subMinutes(20),
        ]);

        Livewire::actingAs($admin)
            ->test(CampaignShow::class, ['campaign' => $campaign])
            ->assertSee('Tracking')
            ->assertSee('Delivered')
            ->assertSee('2 total opens')
            ->assertSee('1 total click')
            ->assertSee('Repeat emails')
            ->assertSee('Next scheduled email');
    }

    public function test_dashboard_shows_recent_responses_and_live_analytics(): void
    {
        $admin = $this->admin();
        $contact = Contact::query()->create([
            'company' => 'Amina Banda',
            'email' => 'amina.dashboard@example.test',
            'assigned_officer_id' => $admin->id,
            'status' => Contact::STATUS_CONTACTED,
        ]);

        [$campaign, $contact, $account, , $member] = $this->campaignContext(owner: $admin, contact: $contact);

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_INCOMING,
            'kind' => EmailMessage::KIND_REPLY,
            'status' => EmailMessage::STATUS_RECEIVED,
            'subject' => 'Re: Dashboard test',
            'body_text' => 'We would like to discuss the proposal this week.',
            'from_email' => $contact->email,
            'from_name' => $contact->full_name,
            'to_email' => $account->email,
            'received_at' => now()->subMinutes(5),
            'needs_review' => true,
            'review_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Recent responses')
            ->assertSee('Amina Banda')
            ->assertSee('Campaign pulse')
            ->assertSee('Delivery health')
            ->assertSee('Reply coverage')
            ->assertSee('Engagement funnel')
            ->assertSee('We would like to discuss the proposal this week.');
    }

    public function test_response_link_opens_the_review_modal(): void
    {
        $admin = $this->admin();
        [$campaign, $contact, $account, , $member] = $this->campaignContext(owner: $admin);

        $reply = EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_INCOMING,
            'kind' => EmailMessage::KIND_REPLY,
            'status' => EmailMessage::STATUS_RECEIVED,
            'subject' => 'Re: Open from dashboard',
            'body_text' => 'Please open this reply for review.',
            'from_email' => $contact->email,
            'to_email' => $account->email,
            'received_at' => now(),
            'needs_review' => true,
            'review_status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('responses.index', ['open' => $reply->id]))
            ->assertOk()
            ->assertSee('Review reply')
            ->assertSee('Please open this reply for review.');
    }

    public function test_contact_conversation_shows_only_the_actual_reply_text(): void
    {
        $admin = $this->admin();
        [$campaign, $contact, $account, , $member] = $this->campaignContext(owner: $admin);

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_INCOMING,
            'kind' => EmailMessage::KIND_REPLY,
            'status' => EmailMessage::STATUS_RECEIVED,
            'subject' => 'Re: Contact conversation cleanup',
            'body_text' => "Thanks, noted.\n\nOn Friday, December 11, 2026 10:19 CAT, Ecram Mnthali <emnthali@itesmw.com> wrote:\nQuoted history that should stay hidden.",
            'from_email' => $contact->email,
            'to_email' => $account->email,
            'received_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('contacts.show', $contact))
            ->assertOk()
            ->assertSee('Thanks, noted.')
            ->assertDontSee('Quoted history that should stay hidden.');
    }

    public function test_tracking_pixel_requires_a_valid_signature(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $message = EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_SENT,
            'tracking_enabled' => true,
            'tracking_token' => 'track-'.uniqid(),
        ]);

        $this->get('/t/open/'.$message->tracking_token)->assertForbidden();
        $this->assertSame(0, $message->fresh()->open_count);

        $signed = URL::signedRoute('tracking.open', [
            'message' => $message->tracking_token,
        ]);

        $this->get($signed)->assertOk()->assertHeader('Content-Type', 'image/gif');
        $this->assertSame(1, $message->fresh()->open_count);
    }

    public function test_tracked_link_redirects_and_records_a_click(): void
    {
        [$campaign, $contact, $account, , $member] = $this->campaignContext();

        $message = EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'campaign_contact_id' => $member->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_OUTGOING,
            'kind' => EmailMessage::KIND_INITIAL,
            'status' => EmailMessage::STATUS_SENT,
            'tracking_enabled' => true,
            'tracking_token' => 'click-'.uniqid(),
        ]);

        $encoded = rtrim(strtr(base64_encode('https://example.test/offer'), '+/', '-_'), '=');

        $signed = URL::signedRoute('tracking.click', [
            'message' => $message->tracking_token,
            'url' => $encoded,
        ]);

        $this->get($signed)->assertRedirect('https://example.test/offer');
        $this->assertSame(1, $message->fresh()->click_count);
        $this->assertNotNull($message->fresh()->clicked_at);
        $this->assertDatabaseHas('email_events', [
            'email_message_id' => $message->id,
            'type' => 'clicked',
        ]);
    }

    public function test_guests_are_redirected_from_application_pages(): void
    {
        $this->get('/campaigns')->assertRedirect('/login');
        $this->get('/reports')->assertRedirect('/login');
        $this->get('/audit-log')->assertRedirect('/login');
    }

    private function admin(): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        return $user;
    }

    /**
     * @return array{0: Campaign, 1: Contact, 2: EmailAccount, 3: Campaign, 4: CampaignContact, 5: ?FollowUpRule}
     */
    private function campaignContext(
        bool $withRule = false,
        ?User $owner = null,
        ?Contact $contact = null,
        ?EmailAccount $account = null,
        string $suffix = '',
    ): array {
        $owner ??= $this->admin();

        $account ??= EmailAccount::query()->create([
            'name' => 'Test mailbox '.$suffix,
            'email' => 'outreach'.($suffix ?: uniqid()).'@example.test',
            'from_name' => 'ITES Test',
            'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'test',
            'smtp_password' => 'secret',
            'imap_host' => 'imap.example.test',
            'imap_username' => 'test',
            'imap_password' => 'secret',
            'is_active' => true,
        ]);

        $contact ??= Contact::query()->create([
            'company' => 'Test',
            'email' => 'contact'.($suffix ?: uniqid()).'@example.test',
            'status' => Contact::STATUS_CONTACTED,
        ]);

        $rule = null;

        if ($withRule) {
            $rule = FollowUpRule::query()->create([
                'name' => 'Test sequence '.$suffix,
                'is_active' => true,
                'is_default' => false,
                'use_working_days' => false,
                'max_follow_ups' => 3,
                'sending_window_start' => '08:00',
                'sending_window_end' => '17:00',
                'timezone' => 'Africa/Blantyre',
            ]);

            foreach ([2, 3, 4] as $index => $delay) {
                $rule->steps()->create([
                    'sequence' => $index + 1,
                    'delay_days' => $delay,
                ]);
            }
        }

        $campaign = Campaign::query()->create([
            'name' => 'Test campaign '.$suffix,
            'email_account_id' => $account->id,
            'follow_up_rule_id' => $rule?->id,
            'owner_id' => $owner->id,
            'subject' => 'Test subject',
            'status' => Campaign::STATUS_ACTIVE,
            'follow_up_enabled' => $withRule,
            'max_follow_ups' => $withRule ? 3 : 0,
            'sending_window_start' => '00:00',
            'sending_window_end' => '23:59',
            'timezone' => 'Africa/Blantyre',
        ]);

        $member = CampaignContact::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => CampaignContact::STATUS_SENT,
            'initial_sent_at' => now(),
        ]);

        return [$campaign, $contact, $account, $campaign, $member, $rule];
    }
}
