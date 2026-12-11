<?php

namespace App\Console\Commands;

use App\Models\DailyReport;
use App\Models\WeeklyReport;
use App\Services\ApplicationSettingsService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RunScheduledReports extends Command
{
    protected $signature = 'reports:run-scheduled';

    protected $description = 'Generate due daily and weekly reports once per period.';

    public function handle(ApplicationSettingsService $settings, ReportService $reports): int
    {
        $timezone = $settings->timezone();
        $now = CarbonImmutable::now($timezone);

        $this->maybeDaily($settings, $reports, $now);

        $this->maybeWeekly($settings, $reports, $now);

        return self::SUCCESS;
    }

    private function maybeDaily(ApplicationSettingsService $settings, ReportService $reports, CarbonImmutable $now): void
    {
        if (! $settings->boolean('reports.daily_enabled', true)) {
            return;
        }

        $dueTime = $this->timeOn($now, (string) $settings->get('reports.daily_time', '00:10'));

        if ($now->lessThan($dueTime)) {
            return;
        }

        $yesterday = $now->subDay()->startOfDay();

        if (DailyReport::query()->whereDate('report_date', $yesterday->toDateString())->exists()) {
            return;
        }

        try {
            $report = $reports->generateDaily($yesterday->toDateString());
            $this->info('Daily report generated for '.$report->report_date->toDateString().'.');
        } catch (\Throwable $exception) {
            Log::warning('Scheduled daily report generation failed', ['error' => $exception->getMessage()]);
            $this->warn('Daily report: '.$exception->getMessage());
        }
    }

    private function maybeWeekly(ApplicationSettingsService $settings, ReportService $reports, CarbonImmutable $now): void
    {
        if (! $settings->boolean('reports.weekly_enabled', true)) {
            return;
        }

        $day = max(1, min(7, $settings->integer('reports.weekly_day', 5)));

        if ($now->isoWeekday() !== $day) {
            return;
        }

        $dueTime = $this->timeOn($now, (string) $settings->get('reports.weekly_time', '13:15'));

        if ($now->lessThan($dueTime)) {
            return;
        }

        $weekStart = $now->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();

        if (WeeklyReport::query()->whereDate('week_start', $weekStart->toDateString())->exists()) {
            return;
        }

        try {
            $report = $reports->generateWeekly($now);
            $this->info('Weekly report v'.$report->version.' generated for the week of '.$report->week_start->toDateString().'.');
        } catch (\Throwable $exception) {
            Log::warning('Scheduled weekly report generation failed', ['error' => $exception->getMessage()]);
            $this->warn('Weekly report: '.$exception->getMessage());
        }
    }

    private function timeOn(CarbonImmutable $now, string $time): CarbonImmutable
    {
        [$hour, $minute] = array_pad(array_map('intval', explode(':', $time)), 2, 0);

        return $now->setTime(max(0, min(23, $hour)), max(0, min(59, $minute)));
    }
}
