<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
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
            'recentCampaigns' => $this->recentCampaigns($user, 5),
            'recentActivity' => $this->recentActivity($user, 7),
            'dueFollowUps' => $dueFollowUps,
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

    private function recentActivity(User $user, int $limit): Collection
    {
        return ActivityLog::query()
            ->with(['contact', 'campaign', 'actor'])
            ->where(function ($query) use ($user) {
                $query->whereHas('campaign', fn ($campaigns) => $campaigns->visibleTo($user))
                    ->orWhere(fn ($inner) => $inner->whereNull('campaign_id')->whereHas('contact', fn ($contacts) => $contacts->visibleTo($user)));
            })
            ->latest('occurred_at')
            ->limit($limit)
            ->get();
    }
}
