<?php

namespace App\Livewire\Analytics;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\EmailMessage;
use App\Services\ApplicationSettingsService;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Analytics')]
class Index extends Component
{
    public int $days = 30;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('analytics.view'), 403);
    }

    public function setRange(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;
    }

    public function render()
    {
        $timezone = app(ApplicationSettingsService::class)->timezone();
        $end = CarbonImmutable::now($timezone)->endOfDay();
        $start = $end->subDays($this->days - 1)->startOfDay();
        $startUtc = $start->utc();
        $endUtc = $end->utc();

        $outgoing = EmailMessage::query()
            ->outgoing()
            ->successful()
            ->whereBetween('sent_at', [$startUtc, $endUtc])
            ->get(['id', 'campaign_id', 'contact_id', 'kind', 'sent_at']);

        $incoming = EmailMessage::query()
            ->incoming()
            ->whereBetween('received_at', [$startUtc, $endUtc])
            ->get(['id', 'campaign_id', 'contact_id', 'received_at']);

        $sent = $outgoing->count();
        $replies = $incoming->count();

        $categories = [];
        $sentSeries = [];
        $replySeries = [];

        for ($cursor = $start; $cursor->lessThanOrEqualTo($end); $cursor = $cursor->addDay()) {
            $key = $cursor->toDateString();
            $categories[] = $cursor->format('j M');
            $sentSeries[] = $outgoing->filter(fn ($message) => $message->sent_at?->setTimezone($timezone)->toDateString() === $key)->count();
            $replySeries[] = $incoming->filter(fn ($message) => $message->received_at?->setTimezone($timezone)->toDateString() === $key)->count();
        }

        $campaigns = Campaign::query()
            ->withCount([
                'messages as sent_count' => fn ($query) => $query->outgoing()->successful()->whereBetween('sent_at', [$startUtc, $endUtc]),
                'messages as reply_count' => fn ($query) => $query->incoming()->whereBetween('received_at', [$startUtc, $endUtc]),
            ])
            ->where(function ($query) use ($startUtc, $endUtc) {
                $query->whereHas('messages', fn ($message) => $message->whereBetween('sent_at', [$startUtc, $endUtc]))
                    ->orWhereHas('messages', fn ($message) => $message->whereBetween('received_at', [$startUtc, $endUtc]));
            })
            ->orderByDesc('sent_count')
            ->get(['id', 'name', 'status', 'subject', 'owner_id'])
            ->map(function (Campaign $campaign) {
                $campaign->response_rate = $campaign->sent_count > 0
                    ? round(($campaign->reply_count / $campaign->sent_count) * 100, 1)
                    : 0;

                return $campaign;
            });

        $bounced = EmailMessage::query()->outgoing()->where('status', EmailMessage::STATUS_BOUNCED)->whereBetween('updated_at', [$startUtc, $endUtc])->count();
        $failed = EmailMessage::query()->outgoing()->where('status', EmailMessage::STATUS_FAILED)->whereBetween('updated_at', [$startUtc, $endUtc])->count();
        $unsubscribed = Contact::query()->whereBetween('unsubscribed_at', [$startUtc, $endUtc])->count();

        $chartOptions = [
            'chart' => ['type' => 'bar', 'height' => '100%', 'stacked' => false],
            'series' => [
                ['name' => 'Emails sent', 'data' => $sentSeries],
                ['name' => 'Replies received', 'data' => $replySeries],
            ],
            'colors' => ['#2563EB', '#14B8A6'],
            'plotOptions' => ['bar' => ['columnWidth' => '58%', 'borderRadius' => 3, 'borderRadiusApplication' => 'end']],
            'xaxis' => [
                'categories' => $categories,
                'axisBorder' => ['show' => false],
                'axisTicks' => ['show' => false],
                'labels' => ['style' => ['colors' => '#94A3B8', 'fontSize' => '9px'], 'rotate' => 0],
            ],
            'yaxis' => ['min' => 0, 'forceNiceScale' => true, 'labels' => ['style' => ['colors' => '#94A3B8', 'fontSize' => '9px']]],
            'legend' => ['show' => true, 'position' => 'top', 'horizontalAlign' => 'right', 'fontSize' => '9px', 'labels' => ['colors' => '#64748B'], 'markers' => ['size' => 5]],
            'grid' => ['borderColor' => '#EEF2F7', 'strokeDashArray' => 3],
            'dataLabels' => ['enabled' => false],
        ];

        return view('livewire.analytics.index', [
            'timezone' => $timezone,
            'start' => $start,
            'end' => $end,
            'stats' => [
                'sent' => $sent,
                'replies' => $replies,
                'response_rate' => $sent > 0 ? round(($replies / $sent) * 100, 1) : 0,
                'reached' => $outgoing->pluck('contact_id')->filter()->unique()->count(),
                'bounced' => $bounced,
                'failed' => $failed,
                'unsubscribed' => $unsubscribed,
                'active_campaigns' => Campaign::query()->whereIn('status', [Campaign::STATUS_ACTIVE, Campaign::STATUS_SENDING])->count(),
                'follow_ups' => $outgoing->where('kind', EmailMessage::KIND_FOLLOW_UP)->count(),
            ],
            'campaigns' => $campaigns,
            'chartOptions' => $chartOptions,
            'hasActivity' => $sent > 0 || $replies > 0,
        ]);
    }
}
