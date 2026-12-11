<?php

namespace App\Support\Navigation;

use App\Models\EmailMessage;
use App\Models\ScheduledFollowUp;
use App\Models\User;

class TopbarData
{
    /** @return array{review_count: int, follow_up_count: int, latest_reviews: \Illuminate\Support\Collection} */
    public function for(User $user): array
    {
        $reviewCount = 0;
        $latest = collect();

        if ($user->can('responses.view')) {
            $query = EmailMessage::query()
                ->incoming()
                ->where('needs_review', true)
                ->where(function ($builder) {
                    $builder->whereNull('review_status')->orWhere('review_status', 'pending');
                });

            if (! $user->can('contacts.view.all')) {
                $query->whereHas('contact', fn ($contacts) => $contacts->where('assigned_officer_id', $user->id));
            }

            $reviewCount = (clone $query)->count();
            $latest = $query->with(['contact', 'campaign'])->latest('received_at')->limit(4)->get();
        }

        $followUpCount = 0;

        if ($user->can('followups.view')) {
            $followUpCount = ScheduledFollowUp::query()
                ->where('status', ScheduledFollowUp::STATUS_PENDING)
                ->where('scheduled_for', '<=', now())
                ->when(! $user->can('campaigns.view.all'), fn ($builder) => $builder->whereHas('campaign', fn ($campaigns) => $campaigns->visibleTo($user)))
                ->count();
        }

        return [
            'review_count' => $reviewCount,
            'follow_up_count' => $followUpCount,
            'latest_reviews' => $latest,
        ];
    }
}
