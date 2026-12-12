<?php

namespace App\Policies;

use App\Models\Campaign;
use App\Models\User;

class CampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('campaigns.view.all') || $user->can('campaigns.view.assigned');
    }

    public function view(User $user, Campaign $campaign): bool
    {
        if ($user->can('campaigns.view.all')) {
            return true;
        }

        if (! $user->can('campaigns.view.assigned')) {
            return false;
        }

        return $campaign->owner_id === $user->id
            || $campaign->assignedUsers()->whereKey($user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('campaigns.create');
    }

    public function update(User $user, Campaign $campaign): bool
    {
        if (! $campaign->isEditable()) {
            return false;
        }

        return $this->view($user, $campaign) && $user->can('campaigns.update');
    }

    public function delete(User $user, Campaign $campaign): bool
    {
        // A campaign that is actively filling the send queue must be cancelled
        // first so the dispatcher cannot race the deletion.
        return $this->view($user, $campaign)
            && $user->can('campaigns.delete')
            && $campaign->status !== Campaign::STATUS_SENDING;
    }

    public function launch(User $user, Campaign $campaign): bool
    {
        return $this->view($user, $campaign)
            && $user->can('campaigns.launch')
            && in_array($campaign->status, [Campaign::STATUS_DRAFT, Campaign::STATUS_READY], true);
    }

    public function pause(User $user, Campaign $campaign): bool
    {
        return $this->view($user, $campaign)
            && $user->can('campaigns.pause')
            && in_array($campaign->status, [Campaign::STATUS_SENDING, Campaign::STATUS_ACTIVE, Campaign::STATUS_PAUSED], true);
    }

    public function manageRecipients(User $user, Campaign $campaign): bool
    {
        return $this->view($user, $campaign)
            && $user->can('campaigns.manage_recipients')
            && $campaign->isEditable();
    }
}
