<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\EmailConversation;
use App\Models\EmailMessage;
use App\Models\FollowUpAttempt;
use App\Models\ScheduledFollowUp;
use App\Models\Suppression;
use App\Services\ApplicationSettingsService;
use App\Services\EmailRenderer;
use App\Services\TrackingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DispatchDueFollowUps implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public ?int $campaignId = null)
    {
        $this->onQueue('follow-ups');
    }

    public function handle(EmailRenderer $renderer, TrackingService $tracking): void
    {
        $settings = app(ApplicationSettingsService::class);

        if (! $settings->boolean('automation.enabled', true) || ! $settings->boolean('automation.follow_ups_enabled', true)) {
            return;
        }

        $due = ScheduledFollowUp::query()
            ->with([
                'campaign.emailAccount',
                'campaign.template',
                'campaign.owner',
                'campaign.followUpRule.steps',
                'contact.organisation',
                'campaignContact',
                'step.template',
            ])
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->where('scheduled_for', '<=', now())
            ->when($this->campaignId, fn ($query) => $query->where('campaign_id', $this->campaignId))
            ->orderBy('scheduled_for')
            ->limit(200)
            ->get();

        foreach ($due as $followUp) {
            $this->dispatchOne($followUp, $renderer, $tracking);
        }
    }

    private function dispatchOne(ScheduledFollowUp $followUp, EmailRenderer $renderer, TrackingService $tracking): void
    {
        $campaign = $followUp->campaign;
        $contact = $followUp->contact;
        $member = $followUp->campaignContact;
        $account = $campaign?->emailAccount;
        $template = $followUp->step?->template;

        if (! $campaign || ! $contact || ! $member) {
            $this->cancel($followUp, 'missing_context');

            return;
        }

        if ($campaign->status === Campaign::STATUS_PAUSED) {
            return;
        }

        if ($campaign->status !== Campaign::STATUS_ACTIVE) {
            $this->cancel($followUp, 'campaign_inactive');

            return;
        }

        if ($member->responded_at !== null) {
            $this->cancel($followUp, 'contact_responded');

            return;
        }

        if ($contact->unsubscribed_at !== null || in_array($contact->status, ['unsubscribed', 'bounced'], true)) {
            $this->cancel($followUp, 'contact_suppressed');

            return;
        }

        if (Suppression::query()->where('email', $contact->email)->exists()) {
            $this->cancel($followUp, 'contact_suppressed');

            return;
        }

        if (! $template || ! $campaign->follow_up_enabled) {
            $this->cancel($followUp, 'template_missing');

            return;
        }

        if (! $account?->is_active) {
            $this->cancel($followUp, 'sending_account_inactive');

            return;
        }

        if ($member->initial_sent_at === null) {
            $this->cancel($followUp, 'initial_email_not_sent');

            return;
        }

        $sequence = (int) $followUp->sequence;

        $earlierPending = ScheduledFollowUp::query()
            ->where('campaign_contact_id', $member->id)
            ->where('sequence', '<', $sequence)
            ->whereIn('status', [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED])
            ->exists();

        if ($earlierPending) {
            return;
        }

        $key = 'followup:'.$followUp->id;

        if (EmailMessage::query()->where('idempotency_key', $key)->exists()) {
            $this->cancel($followUp, 'already_queued');

            return;
        }

        $conversation = EmailConversation::query()->firstOrCreate(
            ['campaign_id' => $campaign->id, 'contact_id' => $contact->id],
            [
                'email_account_id' => $campaign->email_account_id,
                'subject' => $campaign->subject,
                'status' => 'open',
            ],
        );

        $content = $renderer->render($contact, $campaign, $template, $member, EmailMessage::KIND_FOLLOW_UP);

        try {
            $message = DB::transaction(function () use ($followUp, $campaign, $contact, $member, $account, $template, $conversation, $content, $key, $tracking) {
                $message = EmailMessage::query()->create([
                    'email_conversation_id' => $conversation->id,
                    'campaign_id' => $campaign->id,
                    'contact_id' => $contact->id,
                    'campaign_contact_id' => $member->id,
                    'scheduled_follow_up_id' => $followUp->id,
                    'email_account_id' => $account->id,
                    'email_template_id' => $template->id,
                    'direction' => EmailMessage::DIRECTION_OUTGOING,
                    'kind' => EmailMessage::KIND_FOLLOW_UP,
                    'idempotency_key' => $key,
                    'subject' => $content['subject'],
                    'body_html' => $content['html'],
                    'body_text' => $content['text'],
                    'from_email' => $account->email,
                    'from_name' => $account->from_name,
                    'to_email' => $contact->email,
                    'to_name' => $contact->full_name,
                    'status' => EmailMessage::STATUS_QUEUED,
                    'tracking_token' => ($campaign->tracking_opens || $campaign->tracking_clicks) ? Str::random(48) : null,
                    'tracking_enabled' => $campaign->tracking_opens || $campaign->tracking_clicks,
                ]);

                $message->body_html = $tracking->prepare(
                    $message,
                    (string) $content['html'],
                    $campaign->tracking_opens,
                    $campaign->tracking_clicks,
                );
                $message->save();

                $followUp->forceFill([
                    'status' => ScheduledFollowUp::STATUS_QUEUED,
                    'queued_at' => now(),
                ])->save();

                FollowUpAttempt::query()->updateOrCreate(
                    ['scheduled_follow_up_id' => $followUp->id],
                    [
                        'campaign_id' => $campaign->id,
                        'contact_id' => $contact->id,
                        'campaign_contact_id' => $member->id,
                        'follow_up_step_id' => $followUp->follow_up_step_id,
                        'sequence' => $followUp->sequence,
                        'status' => FollowUpAttempt::STATUS_QUEUED,
                        'scheduled_for' => $followUp->scheduled_for,
                    ],
                );

                return $message;
            });
        } catch (\Throwable $exception) {
            Log::warning('ITES Reach follow-up dispatch failed', [
                'scheduled_follow_up_id' => $followUp->id,
                'error' => $exception->getMessage(),
            ]);

            $this->cancel($followUp, 'dispatch_error');

            return;
        }

        SendEmailMessage::dispatch($message->id);
    }

    private function cancel(ScheduledFollowUp $followUp, string $reason): void
    {
        $followUp->forceFill([
            'status' => ScheduledFollowUp::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'reason' => $reason,
        ])->save();
    }
}
