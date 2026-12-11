<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use Carbon\CarbonImmutable;

class SendingGuard
{
    public function nextWindowAt(Campaign $campaign): ?CarbonImmutable
    {
        $timezone = $campaign->timezone ?: app(ApplicationSettingsService::class)->timezone();
        $now = CarbonImmutable::now($timezone);

        [$startHour, $startMinute] = array_map('intval', explode(':', $campaign->sending_window_start));
        [$endHour, $endMinute] = array_map('intval', explode(':', $campaign->sending_window_end));

        $workingDaysOnly = app(ApplicationSettingsService::class)->boolean('sending.working_days_only', true);

        $start = $now->setTime($startHour, $startMinute);
        $end = $now->setTime($endHour, $endMinute);

        if ($end->lessThanOrEqualTo($start)) {
            $end = $end->addDay();
        }

        if ($now->greaterThanOrEqualTo($start) && $now->lessThan($end)) {
            if ($workingDaysOnly && $now->isWeekend()) {
                return $this->nextWeekdayStart($now->addDay(), $startHour, $startMinute);
            }

            return null;
        }

        $candidate = $now->lessThan($start) ? $start : $start->addDay();

        if ($workingDaysOnly) {
            return $this->nextWeekdayStart($candidate, $startHour, $startMinute);
        }

        return $candidate;
    }

    public function dailyLimitRetryAt(Campaign $campaign, EmailAccount $account): ?CarbonImmutable
    {
        $settings = app(ApplicationSettingsService::class);
        $timezone = $campaign->timezone ?: $settings->timezone();
        $now = CarbonImmutable::now($timezone);
        $start = $now->startOfDay()->utc();
        $end = $now->addDay()->startOfDay()->utc();

        $globalLimit = max(1, $settings->integer('sending.daily_limit', 500));
        $accountLimit = max(1, min((int) $account->daily_limit, $globalLimit));
        $campaignLimit = $campaign->daily_limit_override ?: null;

        $accountSent = EmailMessage::query()
            ->outgoing()
            ->successful()
            ->where('email_account_id', $account->id)
            ->whereBetween('sent_at', [$start, $end])
            ->count();

        if ($accountSent >= $accountLimit) {
            return $this->nextWindowStart($campaign, $timezone);
        }

        $globalSent = EmailMessage::query()
            ->outgoing()
            ->successful()
            ->whereBetween('sent_at', [$start, $end])
            ->count();

        if ($globalSent >= $globalLimit) {
            return $this->nextWindowStart($campaign, $timezone);
        }

        if ($campaignLimit !== null) {
            $campaignSent = EmailMessage::query()
                ->outgoing()
                ->successful()
                ->where('campaign_id', $campaign->id)
                ->whereBetween('sent_at', [$start, $end])
                ->count();

            if ($campaignSent >= $campaignLimit) {
                return $this->nextWindowStart($campaign, $timezone);
            }
        }

        return null;
    }

    public function perMinuteLimit(EmailAccount $account): int
    {
        $global = max(1, app(ApplicationSettingsService::class)->integer('sending.per_minute_limit', 30));

        return max(1, min((int) $account->per_minute_limit, $global));
    }

    private function nextWindowStart(Campaign $campaign, string $timezone): CarbonImmutable
    {
        [$startHour, $startMinute] = array_map('intval', explode(':', $campaign->sending_window_start));
        $next = CarbonImmutable::now($timezone)->addDay()->setTime($startHour, $startMinute);

        if (app(ApplicationSettingsService::class)->boolean('sending.working_days_only', true)) {
            $next = $this->nextWeekdayStart($next, $startHour, $startMinute);
        }

        return $next;
    }

    private function nextWeekdayStart(CarbonImmutable $candidate, int $hour, int $minute): CarbonImmutable
    {
        $date = $candidate->setTime($hour, $minute);

        while ($date->isWeekend()) {
            $date = $date->addDay();
        }

        return $date;
    }
}
