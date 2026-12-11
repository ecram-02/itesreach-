<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\EmailConversation;
use App\Models\EmailEvent;
use App\Models\EmailMessage;
use App\Models\FollowUpAttempt;
use App\Models\ScheduledFollowUp;
use App\Models\Suppression;
use App\Services\ActivityLogger;
use App\Services\CampaignSendingService;
use App\Services\FollowUpScheduler;
use App\Services\SendingGuard;
use App\Services\SmtpMailer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class SendEmailMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public int $messageId)
    {
        $this->onQueue('emails');
    }

    public function handle(
        SmtpMailer $mailer,
        SendingGuard $guard,
        FollowUpScheduler $followUpScheduler,
        ActivityLogger $activity,
        CampaignSendingService $campaignSender,
    ): void {
        $message = EmailMessage::query()
            ->with([
                'campaign.emailAccount',
                'campaign.template',
                'campaign.owner',
                'campaign.followUpRule.steps',
                'contact.organisation',
                'campaignContact',
                'scheduledFollowUp',
            ])
            ->find($this->messageId);

        if (! $message || ! $message->isOutgoing() || $message->status !== EmailMessage::STATUS_QUEUED) {
            return;
        }

        $campaign = $message->campaign;
        $contact = $message->contact;
        $account = $message->emailAccount ?? $campaign?->emailAccount;
        $member = $message->campaignContact;

        if (! $campaign || ! $contact || ! $account || ! $member) {
            $this->cancelMessage($message, 'Missing campaign, contact or sending account.');

            return;
        }

        if ($campaign->status === Campaign::STATUS_PAUSED) {
            $this->release(600);

            return;
        }

        if ($campaign->status !== Campaign::STATUS_ACTIVE) {
            $this->cancelMessage($message, 'Campaign is no longer active.');

            return;
        }

        if (! $account->is_active) {
            $this->cancelMessage($message, 'The sending account is disabled.');

            return;
        }

        if ($member->responded_at !== null) {
            $this->cancelMessage($message, 'The contact has already replied to this campaign.', markMember: true);

            return;
        }

        if ($contact->unsubscribed_at !== null || in_array($contact->status, ['unsubscribed', 'bounced'], true)) {
            $this->cancelMessage($message, 'The contact is unsubscribed or suppressed.', markMember: true);

            return;
        }

        if (Suppression::query()->where('email', $contact->email)->exists()) {
            $this->cancelMessage($message, 'The email address is on the suppression list.', markMember: true);

            return;
        }

        if ($message->scheduled_follow_up_id) {
            $duplicate = EmailMessage::query()
                ->where('scheduled_follow_up_id', $message->scheduled_follow_up_id)
                ->whereKeyNot($message->id)
                ->whereIn('status', [EmailMessage::STATUS_SENT, EmailMessage::STATUS_DELIVERED])
                ->exists();

            if ($duplicate) {
                $this->cancelMessage($message, 'This follow-up has already been sent.');

                return;
            }
        }

        $windowRetry = $guard->nextWindowAt($campaign);
        if ($windowRetry !== null) {
            $this->release($this->secondsUntil($windowRetry));

            return;
        }

        $dailyRetry = $guard->dailyLimitRetryAt($campaign, $account);
        if ($dailyRetry !== null) {
            $this->release($this->secondsUntil($dailyRetry));

            return;
        }

        $limitKey = 'ites-reach:send-rate:account:'.$account->id;
        $limit = $guard->perMinuteLimit($account);

        if (RateLimiter::tooManyAttempts($limitKey, $limit)) {
            $this->release(60);

            return;
        }

        $message->forceFill(['status' => EmailMessage::STATUS_SENDING])->save();

        $conversation = $message->conversation ?: EmailConversation::query()->firstOrCreate(
            ['campaign_id' => $campaign->id, 'contact_id' => $contact->id],
            [
                'email_account_id' => $account->id,
                'subject' => $message->subject,
                'status' => 'open',
            ],
        );

        $inReplyTo = $message->kind === EmailMessage::KIND_FOLLOW_UP ? $conversation->root_message_id : null;
        $references = $message->kind === EmailMessage::KIND_FOLLOW_UP ? $conversation->root_message_id : null;

        $headers = [
            'List-Unsubscribe' => '<'.route('unsubscribe.show', ['token' => $member->unsubscribe_token]).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            'X-ITES-Campaign' => (string) $campaign->id,
            'X-ITES-Contact' => (string) $contact->id,
            'X-ITES-Message' => (string) $message->id,
        ];

        try {
            $messageId = $mailer->messageId($account);

            $mailer->deliver(
                $account,
                $contact->email,
                $contact->full_name,
                (string) $message->subject,
                (string) $message->body_html,
                (string) $message->body_text,
                $messageId,
                $inReplyTo,
                $references,
                $headers,
            );
        } catch (Throwable $exception) {
            RateLimiter::hit($limitKey, 60);
            $this->recordFailure($message, $exception, $campaign, $contact, $member, $followUpScheduler, $activity, $campaignSender);

            return;
        }

        RateLimiter::hit($limitKey, 60);
        $sentAt = now();

        DB::transaction(function () use ($message, $messageId, $sentAt, $conversation, $member, $contact, $campaign, $activity) {
            $message->forceFill([
                'status' => EmailMessage::STATUS_SENT,
                'message_id' => $messageId,
                'sent_at' => $sentAt,
                'failure_type' => null,
                'failure_reason' => null,
                'headers' => [
                    'message_id' => $messageId,
                    'in_reply_to' => $conversation->root_message_id,
                ],
            ])->save();

            $conversation->forceFill([
                'root_message_id' => $conversation->root_message_id ?: $messageId,
                'last_message_at' => $sentAt,
                'email_account_id' => $conversation->email_account_id ?: $campaign->email_account_id,
            ])->save();

            $member->forceFill([
                'status' => CampaignContact::STATUS_AWAITING,
                'initial_sent_at' => $member->initial_sent_at ?? $sentAt,
                'last_contacted_at' => $sentAt,
                'last_error' => null,
                'follow_up_count' => $message->kind === EmailMessage::KIND_FOLLOW_UP ? max($member->follow_up_count, (int) $message->scheduledFollowUp?->sequence) : $member->follow_up_count,
            ])->save();

            if ($contact->status === 'new') {
                $contact->forceFill([
                    'status' => 'contacted',
                    'last_contacted_at' => $sentAt,
                ])->save();
            } else {
                $contact->forceFill(['last_contacted_at' => $sentAt])->save();
            }

            EmailEvent::query()->firstOrCreate(
                ['deduplication_key' => 'message:'.$message->id.':sent'],
                [
                    'email_message_id' => $message->id,
                    'campaign_id' => $campaign->id,
                    'contact_id' => $contact->id,
                    'campaign_contact_id' => $member->id,
                    'type' => 'sent',
                    'source' => 'queue',
                    'occurred_at' => $sentAt,
                ],
            );

            if ($message->kind === EmailMessage::KIND_FOLLOW_UP && $message->scheduled_follow_up_id) {
                $scheduled = ScheduledFollowUp::query()->find($message->scheduled_follow_up_id);

                if ($scheduled) {
                    $scheduled->forceFill([
                        'status' => ScheduledFollowUp::STATUS_SENT,
                        'dispatched_at' => $sentAt,
                    ])->save();

                    FollowUpAttempt::query()->updateOrCreate(
                        ['scheduled_follow_up_id' => $scheduled->id],
                        [
                            'campaign_id' => $campaign->id,
                            'contact_id' => $contact->id,
                            'campaign_contact_id' => $member->id,
                            'follow_up_step_id' => $scheduled->follow_up_step_id,
                            'email_message_id' => $message->id,
                            'sequence' => $scheduled->sequence,
                            'status' => FollowUpAttempt::STATUS_SENT,
                            'scheduled_for' => $scheduled->scheduled_for,
                            'attempted_at' => $sentAt,
                        ],
                    );

                    $member->forceFill([
                        'next_follow_up_at' => ScheduledFollowUp::query()
                            ->where('campaign_contact_id', $member->id)
                            ->where('status', ScheduledFollowUp::STATUS_PENDING)
                            ->min('scheduled_for'),
                    ])->save();
                }
            }

            $activity->log(
                $message->kind === EmailMessage::KIND_FOLLOW_UP ? 'follow_up_sent' : 'email_sent',
                $message->kind === EmailMessage::KIND_FOLLOW_UP
                    ? 'Follow-up step '.(int) $message->scheduledFollowUp?->sequence.' sent to '.$contact->email.'.'
                    : 'Initial campaign email sent to '.$contact->email.'.',
                contact: $contact,
                campaign: $campaign,
                campaignContact: $member,
                message: $message,
                occurredAt: $sentAt,
            );
        });

        if ($message->kind === EmailMessage::KIND_INITIAL) {
            $followUpScheduler->scheduleFor($member->fresh(), $sentAt);
        }

        $campaign->refreshCounters();
        $campaignSender->completeIfFinished($campaign->fresh());
    }

    private function recordFailure(
        EmailMessage $message,
        Throwable $exception,
        Campaign $campaign,
        $contact,
        CampaignContact $member,
        FollowUpScheduler $followUpScheduler,
        ActivityLogger $activity,
        CampaignSendingService $campaignSender,
    ): void {
        $reason = Str::limit($exception->getMessage(), 900);
        $isBounce = $this->isBounce($reason);
        $status = $isBounce ? EmailMessage::STATUS_BOUNCED : EmailMessage::STATUS_FAILED;

        DB::transaction(function () use ($message, $reason, $status, $isBounce, $campaign, $contact, $member, $activity) {
            $message->forceFill([
                'status' => $status,
                'failure_type' => $isBounce ? 'bounce' : 'smtp',
                'failure_reason' => $reason,
                'sent_at' => null,
            ])->save();

            $member->forceFill([
                'status' => $isBounce ? CampaignContact::STATUS_BOUNCED : ($message->kind === EmailMessage::KIND_INITIAL ? CampaignContact::STATUS_FAILED : $member->status),
                'last_error' => $reason,
            ])->save();

            if ($isBounce) {
                $contact->forceFill(['status' => 'bounced'])->save();

                Suppression::query()->firstOrCreate(
                    ['email' => $contact->email],
                    [
                        'reason' => Suppression::REASON_BOUNCED,
                        'contact_id' => $contact->id,
                        'campaign_id' => $campaign->id,
                        'source' => 'smtp',
                        'notes' => $reason,
                    ],
                );

                if ($message->scheduled_follow_up_id) {
                    $scheduled = ScheduledFollowUp::query()->find($message->scheduled_follow_up_id);
                    $scheduled?->update([
                        'status' => ScheduledFollowUp::STATUS_FAILED,
                        'reason' => 'bounce',
                    ]);
                }
            }

            EmailEvent::query()->firstOrCreate(
                ['deduplication_key' => 'message:'.$message->id.':'.($isBounce ? 'bounce' : 'failed')],
                [
                    'email_message_id' => $message->id,
                    'campaign_id' => $campaign->id,
                    'contact_id' => $contact->id,
                    'campaign_contact_id' => $member->id,
                    'type' => $isBounce ? 'bounced' : 'failed',
                    'source' => 'smtp',
                    'metadata' => ['reason' => $reason],
                    'occurred_at' => now(),
                ],
            );

            $activity->log(
                $isBounce ? 'bounce_detected' : 'email_failed',
                ($isBounce ? 'Delivery bounced for ' : 'Sending failed for ').$contact->email.'.',
                contact: $contact,
                campaign: $campaign,
                campaignContact: $member,
                message: $message,
                metadata: ['reason' => $reason],
            );
        });

        if ($isBounce) {
            $followUpScheduler->cancelFor($member->fresh(), 'contact_bounced');
        }

        Log::warning('ITES Reach email send failed', [
            'message_id' => $message->id,
            'campaign_id' => $campaign->id,
            'bounce' => $isBounce,
            'error' => $reason,
        ]);

        $campaign->refreshCounters();
        $campaignSender->completeIfFinished($campaign->fresh());
    }

    private function cancelMessage(EmailMessage $message, string $reason, bool $markMember = false): void
    {
        $message->forceFill([
            'status' => EmailMessage::STATUS_CANCELLED,
            'failure_reason' => $reason,
        ])->save();

        if ($markMember && $message->campaignContact) {
            $message->campaignContact->forceFill([
                'status' => CampaignContact::STATUS_CANCELLED,
                'last_error' => $reason,
            ])->save();

            if ($message->scheduled_follow_up_id) {
                ScheduledFollowUp::query()
                    ->whereKey($message->scheduled_follow_up_id)
                    ->update(['status' => ScheduledFollowUp::STATUS_CANCELLED, 'reason' => $reason, 'cancelled_at' => now()]);
            }
        }

        if ($message->campaign) {
            $message->campaign->refreshCounters();
        }
    }

    private function isBounce(string $reason): bool
    {
        $reason = strtolower($reason);

        return (bool) preg_match('/\b5\d\d\b/', $reason)
            || str_contains($reason, 'user unknown')
            || str_contains($reason, 'does not exist')
            || str_contains($reason, 'recipient address rejected')
            || str_contains($reason, 'mailbox unavailable')
            || str_contains($reason, 'no such user');
    }

    private function secondsUntil(\DateTimeInterface $moment): int
    {
        return max(30, min(3600, (int) now()->diffInSeconds($moment, false)));
    }

    public function failed(?Throwable $exception): void
    {
        $message = EmailMessage::query()->find($this->messageId);

        if ($message && in_array($message->status, [EmailMessage::STATUS_QUEUED, EmailMessage::STATUS_SENDING], true)) {
            $message->forceFill([
                'status' => EmailMessage::STATUS_FAILED,
                'failure_type' => 'queue',
                'failure_reason' => Str::limit((string) $exception?->getMessage(), 900),
            ])->save();

            $message->campaign?->refreshCounters();
        }
    }
}
