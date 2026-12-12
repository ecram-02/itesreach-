<?php

namespace App\Services;

use App\Jobs\QueueCampaignEmails;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\EmailMessage;
use App\Models\ScheduledFollowUp;
use Illuminate\Support\Facades\DB;

class CampaignSendingService
{
    public function launch(Campaign $campaign): void
    {
        if (! in_array($campaign->status, [Campaign::STATUS_DRAFT, Campaign::STATUS_READY], true)) {
            throw new \RuntimeException('Only draft or ready campaigns can be launched.');
        }

        $campaign->loadMissing(['emailAccount', 'followUpRule']);

        if (! $campaign->emailAccount?->is_active) {
            throw new \RuntimeException('The campaign sending account is missing or disabled.');
        }

        if (trim((string) $campaign->body_html) === '') {
            throw new \RuntimeException('Write or paste the email message before launching.');
        }

        if (trim((string) $campaign->subject) === '') {
            throw new \RuntimeException('The campaign needs an email subject before launching.');
        }

        if ($campaign->campaignContacts()->count() === 0) {
            throw new \RuntimeException('Add at least one recipient before launching.');
        }

        DB::transaction(function () use ($campaign) {
            $campaign->forceFill([
                'status' => Campaign::STATUS_ACTIVE,
                'launched_at' => $campaign->launched_at ?? now(),
                'paused_at' => null,
                'cancelled_at' => null,
            ])->save();
        });

        QueueCampaignEmails::dispatch($campaign->id);
    }

    public function pause(Campaign $campaign): void
    {
        if (! in_array($campaign->status, [Campaign::STATUS_ACTIVE, Campaign::STATUS_SENDING], true)) {
            throw new \RuntimeException('Only a running campaign can be paused.');
        }

        $campaign->forceFill([
            'status' => Campaign::STATUS_PAUSED,
            'paused_at' => now(),
        ])->save();
    }

    public function resume(Campaign $campaign): void
    {
        if ($campaign->status !== Campaign::STATUS_PAUSED) {
            throw new \RuntimeException('Only a paused campaign can be resumed.');
        }

        $campaign->forceFill([
            'status' => Campaign::STATUS_ACTIVE,
            'paused_at' => null,
        ])->save();

        QueueCampaignEmails::dispatch($campaign->id);
    }

    public function cancel(Campaign $campaign): void
    {
        if (in_array($campaign->status, [Campaign::STATUS_COMPLETED, Campaign::STATUS_CANCELLED], true)) {
            throw new \RuntimeException('This campaign has already finished.');
        }

        DB::transaction(function () use ($campaign) {
            $campaign->forceFill([
                'status' => Campaign::STATUS_CANCELLED,
                'cancelled_at' => now(),
            ])->save();

            ScheduledFollowUp::query()
                ->where('campaign_id', $campaign->id)
                ->whereIn('status', [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED])
                ->update([
                    'status' => ScheduledFollowUp::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'reason' => 'campaign_cancelled',
                ]);

            $campaign->messages()
                ->outgoing()
                ->whereIn('status', [EmailMessage::STATUS_QUEUED, EmailMessage::STATUS_SENDING])
                ->update(['status' => EmailMessage::STATUS_CANCELLED, 'failure_reason' => 'Campaign cancelled']);

            $campaign->campaignContacts()
                ->whereIn('status', [CampaignContact::STATUS_PENDING, CampaignContact::STATUS_QUEUED])
                ->update(['next_follow_up_at' => null]);

            $campaign->refreshCounters();
        });
    }

    public function cancelBeforeDeletion(Campaign $campaign): void
    {
        if (in_array($campaign->status, [Campaign::STATUS_COMPLETED, Campaign::STATUS_CANCELLED], true)) {
            return;
        }

        $this->cancel($campaign);
    }

    public function completeIfFinished(Campaign $campaign): void
    {
        $campaign->loadMissing('followUpRule');

        $hasPendingInitials = $campaign->campaignContacts()
            ->whereIn('status', [CampaignContact::STATUS_PENDING, CampaignContact::STATUS_QUEUED])
            ->exists();

        $hasQueuedMessages = $campaign->messages()
            ->outgoing()
            ->whereIn('status', [EmailMessage::STATUS_QUEUED, EmailMessage::STATUS_SENDING])
            ->exists();

        $hasPendingFollowUps = $campaign->scheduledFollowUps()
            ->whereIn('status', [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED])
            ->exists();

        if (! $hasPendingInitials && ! $hasQueuedMessages && ! $hasPendingFollowUps && $campaign->status === Campaign::STATUS_ACTIVE) {
            $campaign->forceFill([
                'status' => Campaign::STATUS_COMPLETED,
                'completed_at' => now(),
            ])->save();

            app(ActivityLogger::class)->log(
                'campaign.completed',
                'Campaign completed all initial sends and repeat emails.',
                campaign: $campaign,
            );
        }
    }
}
