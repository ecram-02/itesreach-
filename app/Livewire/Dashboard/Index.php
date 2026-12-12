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

        $analytics = $metrics['analytics'];

        $statusChart = $this->donutOptions($analytics['campaign_status']);
        $deliveryChart = $this->donutOptions($analytics['delivery']);
        $replyChart = $this->donutOptions($analytics['reply_coverage']);

        $engagementChart = [
            'chart' => ['type' => 'bar', 'height' => 210],
            'series' => [['name' => 'Messages', 'data' => array_column($analytics['engagement'], 'value')]],
            'colors' => array_column($analytics['engagement'], 'color'),
            'plotOptions' => [
                'bar' => ['horizontal' => true, 'borderRadius' => 4, 'barHeight' => '58%', 'distributed' => true],
            ],
            'xaxis' => [
                'categories' => array_column($analytics['engagement'], 'label'),
                'tickAmount' => 3,
                'axisBorder' => ['show' => false],
                'axisTicks' => ['show' => false],
                'labels' => ['style' => ['colors' => '#93A0B0', 'fontSize' => '8.5px']],
            ],
            'yaxis' => [
                'labels' => [
                    'show' => true,
                    'style' => ['colors' => '#526277', 'fontSize' => '9.5px', 'fontWeight' => 650],
                ],
            ],
            'grid' => [
                'show' => true,
                'borderColor' => '#EEF2F7',
                'strokeDashArray' => 3,
                'xaxis' => ['lines' => ['show' => true]],
                'yaxis' => ['lines' => ['show' => false]],
                'padding' => ['top' => 0, 'right' => 16, 'bottom' => 0, 'left' => 4],
            ],
            'dataLabels' => [
                'enabled' => true,
                'offsetX' => 16,
                'style' => ['fontSize' => '9px', 'fontWeight' => 650, 'colors' => ['#fff']],
            ],
            'legend' => ['show' => false],
        ];

        return view('livewire.dashboard.index', [
            'metrics' => $metrics,
            'greeting' => $greeting,
            'chartOptions' => $chartOptions,
            'statusChart' => $statusChart,
            'deliveryChart' => $deliveryChart,
            'replyChart' => $replyChart,
            'engagementChart' => $engagementChart,
        ]);
    }

    private function donutOptions(array $segments): array
    {
        return [
            'chart' => ['type' => 'donut', 'height' => 188],
            'labels' => array_column($segments, 'label'),
            'series' => array_column($segments, 'value'),
            'colors' => array_column($segments, 'color'),
            'stroke' => ['width' => 2, 'colors' => ['#ffffff']],
            'dataLabels' => ['enabled' => false],
            'legend' => ['show' => false],
            'plotOptions' => [
                'pie' => [
                    'donut' => ['size' => '72%', 'expandOnClick' => false, 'labels' => ['show' => false]],
                ],
            ],
            'states' => [
                'hover' => ['filter' => ['type' => 'lighten', 'value' => 0.05]],
                'active' => ['filter' => ['type' => 'none']],
            ],
        ];
    }
}
