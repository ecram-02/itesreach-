<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\EmailMessage;
use App\Models\ScheduledFollowUp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class DashboardMetrics
{
    public function for(User $user): array
    {
        $timezone = app(ApplicationSettingsService::class)->timezone();
        $now = CarbonImmutable::now($timezone);
        $windowStart = $now->subDays(29)->startOfDay();

        $campaignScope = fn ($query) => $query->visibleTo($user);
        $contactScope = fn ($query) => $query->visibleTo($user);

        $activeCampaigns = Campaign::query()->visibleTo($user)->whereIn('status', [Campaign::STATUS_ACTIVE, Campaign::STATUS_SENDING])->count();
        $draftCampaigns = Campaign::query()->visibleTo($user)->whereIn('status', [Campaign::STATUS_DRAFT, Campaign::STATUS_READY])->count();
        $totalContacts = Contact::query()->visibleTo($user)->count();

        $sentQuery = EmailMessage::query()
            ->outgoing()
            ->successful()
            ->where('sent_at', '>=', $windowStart->utc())
            ->where(function ($query) use ($campaignScope, $contactScope) {
                $query->whereHas('campaign', $campaignScope)
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', $contactScope));
            });

        $reached = (clone $sentQuery)->whereNotNull('contact_id')->distinct()->count('contact_id');
        $sentCount = (clone $sentQuery)->count();

        $repliesQuery = EmailMessage::query()
            ->incoming()
            ->where('received_at', '>=', $windowStart->utc())
            ->where(function ($query) use ($campaignScope, $contactScope) {
                $query->whereHas('campaign', $campaignScope)
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', $contactScope));
            });

        $replyCount = (clone $repliesQuery)->count();
        $respondedContacts = (clone $repliesQuery)->whereNotNull('contact_id')->distinct()->count('contact_id');
        $responseRate = $reached > 0 ? round(($respondedContacts / $reached) * 100, 1) : 0.0;

        $dueFollowUps = $this->dueFollowUps($user, 5);
        $dueCount = ScheduledFollowUp::query()
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->where('scheduled_for', '<=', $now->utc())
            ->whereHas('campaign', $campaignScope)
            ->count();

        $needsReview = EmailMessage::query()
            ->incoming()
            ->where('needs_review', true)
            ->where(fn ($query) => $query->whereNull('review_status')->orWhere('review_status', 'pending'))
            ->where(function ($query) use ($campaignScope, $contactScope) {
                $query->whereHas('campaign', $campaignScope)
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', $contactScope));
            })
            ->count();

        $openedCount = (clone $sentQuery)->whereNotNull('opened_at')->count();
        $clickedCount = (clone $sentQuery)->whereNotNull('clicked_at')->count();

        $queuedCount = EmailMessage::query()
            ->outgoing()
            ->whereIn('status', [EmailMessage::STATUS_QUEUED, EmailMessage::STATUS_SENDING])
            ->where('created_at', '>=', $windowStart->utc())
            ->where(function ($query) use ($campaignScope, $contactScope) {
                $query->whereHas('campaign', $campaignScope)
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', $contactScope));
            })
            ->count();

        $failedCount = EmailMessage::query()
            ->outgoing()
            ->whereIn('status', [EmailMessage::STATUS_FAILED, EmailMessage::STATUS_BOUNCED])
            ->where('created_at', '>=', $windowStart->utc())
            ->where(function ($query) use ($campaignScope, $contactScope) {
                $query->whereHas('campaign', $campaignScope)
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', $contactScope));
            })
            ->count();

        $campaignStatusCounts = Campaign::query()
            ->visibleTo($user)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return [
            'timezone' => $timezone,
            'now' => $now,
            'stats' => [
                'active_campaigns' => $activeCampaigns,
                'draft_campaigns' => $draftCampaigns,
                'reached' => $reached,
                'total_contacts' => $totalContacts,
                'replies' => $replyCount,
                'response_rate' => $responseRate,
                'sent' => $sentCount,
                'due_follow_ups' => $dueCount,
                'needs_review' => $needsReview,
            ],
            'chart' => $this->activityChart($user, $timezone),
            'analytics' => $this->analytics(
                $campaignStatusCounts,
                $sentCount,
                $queuedCount,
                $failedCount,
                $openedCount,
                $clickedCount,
                $reached,
                $respondedContacts,
            ),
            'recentCampaigns' => $this->recentCampaigns($user, 5),
            'dueFollowUps' => $dueFollowUps,
        ];
    }

    /**
     * The latest replies that power the dashboard carousel and live popups.
     */
    public function recentResponses(User $user, int $limit = 8): Collection
    {
        return EmailMessage::query()
            ->incoming()
            ->with(['contact', 'campaign'])
            ->where(function ($query) use ($user) {
                $query->whereHas('campaign', fn ($campaigns) => $campaigns->visibleTo($user))
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', fn ($contacts) => $contacts->visibleTo($user)));
            })
            ->latest('received_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    private function analytics(
        Collection $campaignStatusCounts,
        int $sentCount,
        int $queuedCount,
        int $failedCount,
        int $openedCount,
        int $clickedCount,
        int $reached,
        int $respondedContacts,
    ): array {
        $awaitingReply = max(0, $reached - $respondedContacts);

        return [
            'campaign_status' => [
                [
                    'label' => 'Active',
                    'value' => (int) $campaignStatusCounts->get(Campaign::STATUS_ACTIVE, 0) + (int) $campaignStatusCounts->get(Campaign::STATUS_SENDING, 0),
                    'color' => '#159a71',
                ],
                [
                    'label' => 'Ready',
                    'value' => (int) $campaignStatusCounts->get(Campaign::STATUS_DRAFT, 0) + (int) $campaignStatusCounts->get(Campaign::STATUS_READY, 0),
                    'color' => '#2563eb',
                ],
                [
                    'label' => 'Paused',
                    'value' => (int) $campaignStatusCounts->get(Campaign::STATUS_PAUSED, 0),
                    'color' => '#e98936',
                ],
                [
                    'label' => 'Completed',
                    'value' => (int) $campaignStatusCounts->get(Campaign::STATUS_COMPLETED, 0) + (int) $campaignStatusCounts->get(Campaign::STATUS_CANCELLED, 0),
                    'color' => '#94a3b8',
                ],
            ],
            'delivery' => [
                ['label' => 'Delivered', 'value' => $sentCount, 'color' => '#159a71'],
                ['label' => 'In progress', 'value' => $queuedCount, 'color' => '#e98936'],
                ['label' => 'Failed or bounced', 'value' => $failedCount, 'color' => '#d2544b'],
            ],
            'reply_coverage' => [
                ['label' => 'Replied', 'value' => $respondedContacts, 'color' => '#159a71'],
                ['label' => 'Awaiting reply', 'value' => $awaitingReply, 'color' => '#cbd5e1'],
            ],
            'engagement' => [
                ['label' => 'Sent', 'value' => $sentCount, 'color' => '#2563eb'],
                ['label' => 'Opened', 'value' => $openedCount, 'color' => '#14b8a6'],
                ['label' => 'Clicked', 'value' => $clickedCount, 'color' => '#7658c7'],
                ['label' => 'Replied', 'value' => $respondedContacts, 'color' => '#159a71'],
            ],
            'rates' => [
                'open' => $sentCount > 0 ? round(($openedCount / $sentCount) * 100, 1) : 0.0,
                'click' => $sentCount > 0 ? round(($clickedCount / $sentCount) * 100, 1) : 0.0,
                'reply' => $reached > 0 ? round(($respondedContacts / $reached) * 100, 1) : 0.0,
            ],
        ];
    }

    public function dueFollowUps(User $user, int $limit = 5): Collection
    {
        return ScheduledFollowUp::query()
            ->with(['contact', 'campaign', 'step.template'])
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->whereHas('campaign', fn ($query) => $query->visibleTo($user))
            ->orderBy('scheduled_for')
            ->limit($limit)
            ->get();
    }

    private function activityChart(User $user, string $timezone): array
    {
        $start = CarbonImmutable::now($timezone)->subDays(13)->startOfDay();
        $end = CarbonImmutable::now($timezone)->endOfDay();

        $outgoing = EmailMessage::query()
            ->outgoing()
            ->successful()
            ->whereBetween('sent_at', [$start->utc(), $end->utc()])
            ->whereHas('campaign', fn ($query) => $query->visibleTo($user))
            ->pluck('sent_at');

        $incoming = EmailMessage::query()
            ->incoming()
            ->whereBetween('received_at', [$start->utc(), $end->utc()])
            ->where(function ($query) use ($user) {
                $query->whereHas('campaign', fn ($campaigns) => $campaigns->visibleTo($user))
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', fn ($contacts) => $contacts->visibleTo($user)));
            })
            ->pluck('received_at');

        $categories = [];
        $sentSeries = [];
        $replySeries = [];

        $sentByDay = $outgoing
            ->filter()
            ->groupBy(fn ($timestamp) => $timestamp->timezone($timezone)->toDateString())
            ->map->count();

        $repliesByDay = $incoming
            ->filter()
            ->groupBy(fn ($timestamp) => $timestamp->timezone($timezone)->toDateString())
            ->map->count();

        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $key = $day->toDateString();
            $categories[] = $day->format('j M');
            $sentSeries[] = (int) ($sentByDay[$key] ?? 0);
            $replySeries[] = (int) ($repliesByDay[$key] ?? 0);
        }

        return [
            'categories' => $categories,
            'sent' => $sentSeries,
            'replies' => $replySeries,
        ];
    }

    private function recentCampaigns(User $user, int $limit): Collection
    {
        return Campaign::query()
            ->visibleTo($user)
            ->with(['owner', 'emailAccount'])
            ->withCount([
                'campaignContacts as recipients_count',
                'campaignContacts as responded_count' => fn ($query) => $query->whereNotNull('responded_at'),
            ])
            ->latest('updated_at')
            ->limit($limit)
            ->get();
    }
}
