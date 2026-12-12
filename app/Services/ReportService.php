<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\DailyReport;
use App\Models\EmailMessage;
use App\Models\ReportItem;
use App\Models\ScheduledFollowUp;
use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportService
{
    public function generateDaily(CarbonInterface|string|null $date = null, ?User $actor = null, bool $force = false): DailyReport
    {
        $timezone = app(ApplicationSettingsService::class)->timezone();
        $day = $date === null
            ? CarbonImmutable::now($timezone)->subDay()
            : CarbonImmutable::parse($date, $timezone);

        $start = $day->startOfDay();
        $end = $start->addDay();
        $existing = DailyReport::query()->whereDate('report_date', $start->toDateString())->first();

        if ($existing && ! $force) {
            throw new \RuntimeException('A daily report already exists for '.$start->format('j M Y').'. Generate a correction only when you have permission to regenerate reports.');
        }

        $summary = $this->summary($start, $end);
        $summary['report_date'] = $start->toDateString();
        $summary['timezone'] = $timezone;

        return DB::transaction(function () use ($existing, $summary, $start, $timezone, $actor) {
            $report = $existing ?? new DailyReport();
            $report->fill([
                'report_date' => $start->toDateString(),
                'timezone' => $timezone,
                'summary' => $summary,
                'generated_at' => now(),
                'generated_by' => $actor?->id ?? auth()->id(),
            ])->save();

            $report->items()->delete();
            $this->storeItems($report, $summary, $start, $start->addDay());

            return $report->fresh(['items']);
        });
    }

    public function generateWeekly(CarbonInterface|string|null $now = null, ?User $actor = null, bool $force = false): WeeklyReport
    {
        $settings = app(ApplicationSettingsService::class);
        $timezone = $settings->timezone();
        $cutoffDay = max(1, min(7, $settings->integer('reports.weekly_cutoff_day', 5)));
        $cutoffTime = (string) $settings->get('reports.weekly_cutoff_time', '13:00');
        [$hour, $minute] = array_map('intval', explode(':', $cutoffTime));

        $reference = $now === null
            ? CarbonImmutable::now($timezone)
            : CarbonImmutable::parse($now, $timezone);

        $cutoff = $this->latestCutoff($reference, $cutoffDay, $hour, $minute);
        $weekStart = $cutoff->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        $periodStart = $weekStart;
        $periodEnd = $cutoff;

        $existing = WeeklyReport::query()->whereDate('week_start', $weekStart->toDateString())->first();

        if ($existing && ! $force) {
            throw new \RuntimeException('A weekly report already exists for the week beginning '.$weekStart->format('j M Y').'. Only an administrator can create a new version.');
        }

        $summary = $this->summary($periodStart, $periodEnd);
        $summary['week_start'] = $weekStart->toDateString();
        $summary['period_start'] = $periodStart->toIso8601String();
        $summary['period_end'] = $periodEnd->toIso8601String();
        $summary['timezone'] = $timezone;

        return DB::transaction(function () use ($weekStart, $periodStart, $periodEnd, $cutoffDay, $cutoffTime, $timezone, $summary, $actor) {
            $version = (int) WeeklyReport::query()->whereDate('week_start', $weekStart->toDateString())->max('version') + 1;

            WeeklyReport::query()
                ->whereDate('week_start', $weekStart->toDateString())
                ->update(['is_current' => false]);

            $report = WeeklyReport::query()->create([
                'week_start' => $weekStart->toDateString(),
                'period_start_at' => $periodStart->utc(),
                'period_end_at' => $periodEnd->utc(),
                'cutoff_day' => $cutoffDay,
                'cutoff_time' => $cutoffTime,
                'timezone' => $timezone,
                'version' => $version,
                'is_current' => true,
                'summary' => $summary,
                'generated_at' => now(),
                'generated_by' => $actor?->id ?? auth()->id(),
            ]);

            $this->storeItems($report, $summary, $periodStart, $periodEnd);

            return $report->fresh(['items']);
        });
    }

    /**
     * Aggregate verified message and contact records for a reporting period.
     * Only stored records are counted; nothing is estimated.
     */
    public function summary(CarbonInterface $start, CarbonInterface $end): array
    {
        $startUtc = CarbonImmutable::instance($start)->utc();
        $endUtc = CarbonImmutable::instance($end)->utc();

        $outgoing = EmailMessage::query()
            ->outgoing()
            ->successful()
            ->whereBetween('sent_at', [$startUtc, $endUtc]);

        $sent = (clone $outgoing)->count();
        $replies = EmailMessage::query()->incoming()->whereBetween('received_at', [$startUtc, $endUtc])->count();
        $bounces = EmailMessage::query()->outgoing()->where('status', EmailMessage::STATUS_BOUNCED)->whereBetween('updated_at', [$startUtc, $endUtc])->count();
        $failed = EmailMessage::query()->outgoing()->where('status', EmailMessage::STATUS_FAILED)->whereBetween('updated_at', [$startUtc, $endUtc])->count();
        $newContacts = Contact::query()->whereBetween('created_at', [$startUtc, $endUtc])->count();
        $unsubscribed = Contact::query()->whereBetween('unsubscribed_at', [$startUtc, $endUtc])->count();
        $followUps = (clone $outgoing)->where('kind', EmailMessage::KIND_FOLLOW_UP)->count();
        $initial = (clone $outgoing)->where('kind', EmailMessage::KIND_INITIAL)->count();
        $needsReview = EmailMessage::query()->incoming()->where('needs_review', true)->whereBetween('received_at', [$startUtc, $endUtc])->count();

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
            ->get(['id', 'slug', 'name', 'status', 'subject']);

        $campaignRows = $campaigns->map(fn (Campaign $campaign) => [
            'campaign_id' => $campaign->id,
            'slug' => $campaign->slug,
            'name' => $campaign->name,
            'status' => $campaign->statusLabel(),
            'sent' => (int) $campaign->sent_count,
            'replies' => (int) $campaign->reply_count,
            'response_rate' => $campaign->sent_count > 0
                ? round(($campaign->reply_count / $campaign->sent_count) * 100, 1)
                : 0,
        ])->all();

        $topContacts = EmailMessage::query()
            ->outgoing()
            ->successful()
            ->whereBetween('sent_at', [$startUtc, $endUtc])
            ->whereNotNull('contact_id')
            ->selectRaw('contact_id, count(*) as sent')
            ->groupBy('contact_id')
            ->orderByDesc('sent')
            ->with('contact:id,first_name,last_name,email')
            ->limit(10)
            ->get()
            ->map(fn (EmailMessage $message) => [
                'contact_id' => $message->contact_id,
                'name' => $message->contact?->full_name,
                'email' => $message->contact?->email,
                'sent' => (int) $message->sent,
            ])->all();

        return [
            'sent' => $sent,
            'initial_sent' => $initial,
            'follow_ups_sent' => $followUps,
            'replies' => $replies,
            'response_rate' => $sent > 0 ? round(($replies / $sent) * 100, 1) : 0,
            'bounces' => $bounces,
            'failed' => $failed,
            'new_contacts' => $newContacts,
            'unsubscribed' => $unsubscribed,
            'needs_review' => $needsReview,
            'active_campaigns' => Campaign::query()->whereIn('status', [Campaign::STATUS_ACTIVE, Campaign::STATUS_SENDING])->count(),
            'campaigns' => $campaignRows,
            'top_contacts' => $topContacts,
        ];
    }

    /**
     * Current campaign figures straight from the live tables.
     * Unlike a saved daily/weekly report, this is not tied to a closed period.
     *
     * @return array<int, array<string, mixed>>
     */
    public function liveCampaignPerformance(?User $viewer = null, int $limit = 12): array
    {
        $campaigns = Campaign::query()
            ->when($viewer !== null, fn ($query) => $query->visibleTo($viewer))
            ->with('creator:id,name')
            ->withCount([
                'campaignContacts as recipients_count',
                'campaignContacts as responded_count' => fn ($query) => $query->whereNotNull('responded_at'),
                'campaignContacts as awaiting_count' => fn ($query) => $query->whereNotNull('initial_sent_at')->whereNull('responded_at'),
                'messages as sent_count' => fn ($query) => $query->outgoing()->successful(),
                'messages as reply_count' => fn ($query) => $query->incoming(),
                'messages as opened_count' => fn ($query) => $query->outgoing()->successful()->where('open_count', '>', 0),
                'messages as clicked_count' => fn ($query) => $query->outgoing()->successful()->where('click_count', '>', 0),
                'messages as bounced_count' => fn ($query) => $query->outgoing()->where('status', EmailMessage::STATUS_BOUNCED),
            ])
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get(['id', 'slug', 'name', 'subject', 'status', 'created_by_id', 'created_at', 'launched_at', 'updated_at']);

        $nextSends = ScheduledFollowUp::query()
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->whereIn('campaign_id', $campaigns->pluck('id'))
            ->selectRaw('campaign_id, MIN(scheduled_for) as next_send_at')
            ->groupBy('campaign_id')
            ->pluck('next_send_at', 'campaign_id');

        return $campaigns->map(function (Campaign $campaign) use ($nextSends): array {
            $nextSend = $nextSends[$campaign->id] ?? null;
            $sent = (int) $campaign->sent_count;
            $responded = (int) $campaign->responded_count;

            return [
                'campaign_id' => $campaign->id,
                'slug' => $campaign->slug,
                'name' => $campaign->name,
                'subject' => $campaign->subject,
                'created_by' => $campaign->creator?->name,
                'created_at' => $campaign->created_at,
                'status' => $campaign->statusLabel(),
                'status_tone' => $campaign->statusTone(),
                'recipients' => (int) $campaign->recipients_count,
                'sent' => $sent,
                'replies' => (int) $campaign->reply_count,
                'responded' => $responded,
                'opened' => (int) $campaign->opened_count,
                'clicked' => (int) $campaign->clicked_count,
                'bounced' => (int) $campaign->bounced_count,
                'awaiting' => (int) $campaign->awaiting_count,
                'response_rate' => $sent > 0 ? round(($responded / $sent) * 100, 1) : 0,
                'next_send_at' => $nextSend ? CarbonImmutable::parse($nextSend) : null,
                'launched_at' => $campaign->launched_at,
                'updated_at' => $campaign->updated_at,
            ];
        })->all();
    }

    /**
     * The next pending repeat emails, used by reports and campaign views.
     */
    public function nextScheduledSends(?User $viewer = null, int $limit = 5): Collection
    {
        return ScheduledFollowUp::query()
            ->with(['campaign:id,name', 'contact:id,first_name,last_name,email', 'step.template:id,name'])
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->when($viewer !== null, fn ($query) => $query->whereHas('campaign', fn ($campaign) => $campaign->visibleTo($viewer)))
            ->orderBy('scheduled_for')
            ->limit($limit)
            ->get();
    }

    private function storeItems(DailyReport|WeeklyReport $report, array $summary, CarbonInterface $start, CarbonInterface $end): void
    {
        $order = 0;

        foreach ($summary['campaigns'] as $campaign) {
            ReportItem::query()->create([
                'daily_report_id' => $report instanceof DailyReport ? $report->id : null,
                'weekly_report_id' => $report instanceof WeeklyReport ? $report->id : null,
                'section' => 'campaigns',
                'item_type' => 'campaign_summary',
                'campaign_id' => $campaign['campaign_id'],
                'data' => $campaign,
                'sort_order' => $order++,
            ]);
        }

        foreach ($summary['top_contacts'] as $contact) {
            ReportItem::query()->create([
                'daily_report_id' => $report instanceof DailyReport ? $report->id : null,
                'weekly_report_id' => $report instanceof WeeklyReport ? $report->id : null,
                'section' => 'contacts',
                'item_type' => 'contact_activity',
                'contact_id' => $contact['contact_id'],
                'data' => $contact,
                'sort_order' => $order++,
            ]);
        }
    }

    private function latestCutoff(CarbonImmutable $reference, int $cutoffDay, int $hour, int $minute): CarbonImmutable
    {
        $candidate = $reference->startOfWeek(CarbonImmutable::MONDAY)
            ->addDays($cutoffDay - 1)
            ->setTime($hour, $minute);

        if ($candidate->greaterThan($reference)) {
            $candidate = $candidate->subWeek();
        }

        return $candidate;
    }
}
