<?php

namespace App\Services;

use App\Models\ApplicationSetting;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\ScheduledFollowUp;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class FollowUpScheduler
{
    public function scheduleFor(CampaignContact $member, CarbonInterface $sentAt): int
    {
        $campaign = $member->campaign()->with('followUpRule.steps')->first();
        $contact = $member->contact;

        if (! $campaign || ! $contact || ! $campaign->follow_up_enabled) {
            return 0;
        }

        if ($member->responded_at !== null || $contact->unsubscribed_at !== null) {
            return 0;
        }

        $rule = $campaign->followUpRule;

        if (! $rule || ! $rule->is_active) {
            return 0;
        }

        if (! app(ApplicationSettingsService::class)->boolean('automation.follow_ups_enabled', true)) {
            return 0;
        }

        $steps = $rule->steps->sortBy('sequence');
        $globalMax = max(0, app(ApplicationSettingsService::class)->integer('followups.global_max', 3));
        $campaignMax = $campaign->max_follow_ups ?? $rule->max_follow_ups;
        $limit = max(0, min($campaignMax, $rule->max_follow_ups, $globalMax, $steps->count()));

        if ($limit === 0) {
            return 0;
        }

        $timezone = $campaign->timezone ?: app(ApplicationSettingsService::class)->timezone();
        $windowStart = $this->windowTime($campaign->sending_window_start);
        $windowEnd = $this->windowTime($campaign->sending_window_end);
        $cursor = CarbonImmutable::instance($sentAt)->setTimezone($timezone);
        $scheduled = 0;

        foreach ($steps->take($limit) as $step) {
            $date = $cursor->addDays(max(1, (int) $step->delay_days));

            if ($rule->use_working_days) {
                while ($date->isWeekend()) {
                    $date = $date->addDay();
                }
            }

            $scheduledAt = $date->setTime($windowStart[0], $windowStart[1]);

            if ($windowEnd <= $windowStart) {
                $scheduledAt = $scheduledAt->addDay();
            }

            if ($scheduledAt->lessThan($cursor->addDay()->setTime($windowStart[0], $windowStart[1]))) {
                $scheduledAt = $cursor->addDay()->setTime($windowStart[0], $windowStart[1]);
            }

            $followUp = ScheduledFollowUp::query()->firstOrCreate(
                [
                    'campaign_contact_id' => $member->id,
                    'sequence' => $step->sequence,
                ],
                [
                    'campaign_id' => $campaign->id,
                    'contact_id' => $member->contact_id,
                    'follow_up_step_id' => $step->id,
                    'status' => ScheduledFollowUp::STATUS_PENDING,
                    'scheduled_for' => $scheduledAt->utc(),
                    'timezone' => $timezone,
                ],
            );

            if ($followUp->wasRecentlyCreated) {
                $scheduled++;
            }

            $cursor = $scheduledAt;
        }

        $next = ScheduledFollowUp::query()
            ->where('campaign_contact_id', $member->id)
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->min('scheduled_for');

        $member->forceFill([
            'next_follow_up_at' => $next,
            'follow_up_count' => ScheduledFollowUp::query()->where('campaign_contact_id', $member->id)->count(),
        ])->save();

        return $scheduled;
    }

    public function cancelFor(CampaignContact $member, string $reason): int
    {
        $count = ScheduledFollowUp::query()
            ->where('campaign_contact_id', $member->id)
            ->whereIn('status', [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED])
            ->update([
                'status' => ScheduledFollowUp::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'reason' => $reason,
            ]);

        $member->forceFill(['next_follow_up_at' => null])->save();

        return $count;
    }

    private function windowTime(string $time): array
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return [$hour, $minute];
    }
}
