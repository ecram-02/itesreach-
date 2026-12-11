<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailMessage;
use App\Models\User;
use DateTimeInterface;

class ActivityLogger
{
    public function log(
        string $type,
        string $description,
        ?Contact $contact = null,
        ?Campaign $campaign = null,
        ?CampaignContact $campaignContact = null,
        ?EmailMessage $message = null,
        ?User $actor = null,
        array $metadata = [],
        ?DateTimeInterface $occurredAt = null,
    ): ActivityLog {
        return ActivityLog::query()->create([
            'contact_id' => $contact?->getKey(),
            'campaign_id' => $campaign?->getKey() ?? $campaignContact?->campaign_id,
            'campaign_contact_id' => $campaignContact?->getKey(),
            'email_message_id' => $message?->getKey(),
            'actor_id' => $actor?->getKey() ?? auth()->id(),
            'type' => $type,
            'description' => $description,
            'metadata' => $metadata ?: null,
            'occurred_at' => $occurredAt ?? now(),
        ]);
    }
}
