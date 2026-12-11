<?php

namespace App\Console\Commands;

use App\Jobs\DispatchDueFollowUps;
use App\Models\ScheduledFollowUp;
use App\Services\ApplicationSettingsService;
use Illuminate\Console\Command;

class RunFollowUpDispatch extends Command
{
    protected $signature = 'automation:dispatch-follow-ups';

    protected $description = 'Queue every repeat email that is due, applying campaign, suppression and sending-window rules.';

    public function handle(ApplicationSettingsService $settings): int
    {
        if (! $settings->boolean('automation.enabled', true) || ! $settings->boolean('automation.follow_ups_enabled', true)) {
            $this->info('Repeat email automation is disabled.');

            return self::SUCCESS;
        }

        $due = ScheduledFollowUp::query()
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->where('scheduled_for', '<=', now())
            ->count();

        if ($due === 0) {
            return self::SUCCESS;
        }

        DispatchDueFollowUps::dispatch();

        $this->info($due.' due repeat email(s) queued for dispatch.');

        return self::SUCCESS;
    }
}
