<?php

namespace App\Livewire\Reports;

use App\Models\DailyReport;
use App\Models\WeeklyReport;
use App\Services\ApplicationSettingsService;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Reports')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: 'weekly')]
    public string $tab = 'weekly';

    public string $dailyDate = '';

    public bool $showViewer = false;

    public string $viewerType = '';

    public ?int $viewerId = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('reports.view'), 403);
        $this->dailyDate = now(app(\App\Services\ApplicationSettingsService::class)->timezone())->subDay()->toDateString();
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'daily' ? 'daily' : 'weekly';
        $this->resetPage('dailyPage');
        $this->resetPage('weeklyPage');
    }

    public function generateDaily(ReportService $reports): void
    {
        abort_unless(auth()->user()->can('reports.generate'), 403);

        $this->validate(['dailyDate' => ['required', 'date', 'before_or_equal:today']]);

        try {
            $report = $reports->generateDaily($this->dailyDate, auth()->user());
        } catch (\RuntimeException $exception) {
            $this->dispatch('notify', type: 'warning', message: $exception->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'Daily report generated for '.$report->report_date->format('j M Y').'.');
        $this->openViewer('daily', $report->id);
    }

    public function generateWeekly(ReportService $reports): void
    {
        abort_unless(auth()->user()->can('reports.generate'), 403);

        try {
            $report = $reports->generateWeekly(null, auth()->user());
        } catch (\RuntimeException $exception) {
            $this->dispatch('notify', type: 'warning', message: $exception->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'Weekly report generated for the week beginning '.$report->week_start->format('j M Y').'.');
        $this->openViewer('weekly', $report->id);
    }

    public function regenerateDaily(int $reportId, ReportService $reports): void
    {
        abort_unless(auth()->user()->can('reports.regenerate'), 403);

        $existing = DailyReport::query()->findOrFail($reportId);

        try {
            $report = $reports->generateDaily($existing->report_date->toDateString(), auth()->user(), true);
        } catch (\RuntimeException $exception) {
            $this->dispatch('notify', type: 'danger', message: $exception->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'Daily report refreshed with current verified records.');
        $this->openViewer('daily', $report->id);
    }

    public function regenerateWeekly(int $reportId, ReportService $reports): void
    {
        abort_unless(auth()->user()->can('reports.regenerate'), 403);

        $existing = WeeklyReport::query()->findOrFail($reportId);

        try {
            $report = $reports->generateWeekly($existing->period_end_at, auth()->user(), true);
        } catch (\RuntimeException $exception) {
            $this->dispatch('notify', type: 'danger', message: $exception->getMessage());

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'New weekly report version '.$report->version.' generated for that period.');
        $this->openViewer('weekly', $report->id);
    }

    public function openViewer(string $type, int $id): void
    {
        $this->viewerType = $type;
        $this->viewerId = $id;
        $this->showViewer = true;
    }

    public function closeViewer(): void
    {
        $this->showViewer = false;
        $this->viewerType = '';
        $this->viewerId = null;
    }

    public function render()
    {
        $daily = DailyReport::query()
            ->with('generator')
            ->latest('report_date')
            ->paginate(10, pageName: 'dailyPage');

        $weekly = WeeklyReport::query()
            ->with('generator')
            ->withCount('items')
            ->orderByDesc('week_start')
            ->orderByDesc('version')
            ->paginate(10, pageName: 'weeklyPage');

        $viewer = null;

        if ($this->showViewer && $this->viewerId) {
            $viewer = $this->viewerType === 'daily'
                ? DailyReport::query()->with(['items.campaign', 'items.contact', 'generator'])->find($this->viewerId)
                : WeeklyReport::query()->with(['items.campaign', 'items.contact', 'generator'])->find($this->viewerId);
        }

        $reports = app(ReportService::class);
        $timezone = app(ApplicationSettingsService::class)->timezone();
        $now = CarbonImmutable::now($timezone);

        return view('livewire.reports.index', [
            'daily' => $daily,
            'weekly' => $weekly,
            'viewer' => $viewer,
            'timezone' => $timezone,
            'liveCampaigns' => $reports->liveCampaignPerformance(auth()->user(), 8),
            'today' => $reports->summary($now->startOfDay(), $now),
            'nextSends' => $reports->nextScheduledSends(auth()->user(), 3),
            'liveAsOf' => $now,
        ]);
    }
}
