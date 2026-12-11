<?php

namespace App\Livewire\Dashboard;

use App\Services\DashboardMetrics;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dashboard')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()->can('dashboard.view'), 403);
    }

    public function render()
    {
        $user = auth()->user();
        $metrics = app(DashboardMetrics::class)->for($user);
        $timezone = $metrics['timezone'];
        $hour = now($timezone)->hour;

        $greeting = match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };

        $chartOptions = [
            'chart' => ['type' => 'area', 'height' => 258],
            'series' => [
                ['name' => 'Emails sent', 'data' => $metrics['chart']['sent']],
                ['name' => 'Replies received', 'data' => $metrics['chart']['replies']],
            ],
            'colors' => ['#2563EB', '#14B8A6'],
            'stroke' => ['curve' => 'smooth', 'width' => 2.4],
            'fill' => [
                'type' => 'gradient',
                'gradient' => ['shadeIntensity' => 0.2, 'opacityFrom' => 0.28, 'opacityTo' => 0.02, 'stops' => [0, 95]],
            ],
            'markers' => ['size' => 0, 'hover' => ['size' => 4]],
            'xaxis' => [
                'categories' => $metrics['chart']['categories'],
                'axisBorder' => ['show' => false],
                'axisTicks' => ['show' => false],
                'labels' => ['style' => ['colors' => '#94A3B8', 'fontSize' => '9px'], 'rotate' => 0],
            ],
            'yaxis' => [
                'min' => 0,
                'forceNiceScale' => true,
                'tickAmount' => 4,
                'labels' => ['style' => ['colors' => '#94A3B8', 'fontSize' => '9px']],
            ],
            'legend' => [
                'show' => true,
                'position' => 'top',
                'horizontalAlign' => 'right',
                'fontSize' => '9px',
                'labels' => ['colors' => '#64748B'],
                'markers' => ['size' => 5],
                'itemMargin' => ['horizontal' => 10],
            ],
        ];

        return view('livewire.dashboard.index', [
            'metrics' => $metrics,
            'greeting' => $greeting,
            'chartOptions' => $chartOptions,
        ]);
    }
}
