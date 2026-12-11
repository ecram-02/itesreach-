<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\EmailMessage;
use App\Models\ScheduledFollowUp;
use App\Models\Suppression;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UnsubscribeController extends Controller
{
    public function show(string $token): View
    {
        $member = $this->member($token);

        return view('unsubscribe', [
            'member' => $member,
            'contact' => $member->contact,
            'campaign' => $member->campaign,
            'confirmed' => false,
        ]);
    }

    public function confirm(Request $request, string $token): View
    {
        $member = $this->member($token);
        $contact = $member->contact;

        if ($contact && $contact->unsubscribed_at === null) {
            DB::transaction(function () use ($member, $contact, $request) {
                $campaignIds = CampaignContact::query()
                    ->where('contact_id', $contact->id)
                    ->pluck('campaign_id')
                    ->unique();

                Suppression::query()->firstOrCreate(
                    ['email' => $contact->email],
                    [
                        'reason' => Suppression::REASON_UNSUBSCRIBED,
                        'contact_id' => $contact->id,
                        'campaign_id' => $member->campaign_id,
                        'source' => 'unsubscribe_link',
                        'notes' => 'Unsubscribed via campaign email link.',
                    ],
                );

                $contact->forceFill([
                    'status' => 'unsubscribed',
                    'unsubscribed_at' => now(),
                ])->save();

                CampaignContact::query()
                    ->where('contact_id', $contact->id)
                    ->update([
                        'status' => CampaignContact::STATUS_UNSUBSCRIBED,
                        'next_follow_up_at' => null,
                    ]);

                ScheduledFollowUp::query()
                    ->where('contact_id', $contact->id)
                    ->whereIn('status', [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED])
                    ->update([
                        'status' => ScheduledFollowUp::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'reason' => 'contact_unsubscribed',
                    ]);

                EmailMessage::query()
                    ->where('contact_id', $contact->id)
                    ->whereIn('status', [EmailMessage::STATUS_QUEUED, EmailMessage::STATUS_SENDING])
                    ->update([
                        'status' => EmailMessage::STATUS_CANCELLED,
                        'failure_reason' => 'Contact unsubscribed',
                    ]);

                app(ActivityLogger::class)->log(
                    'unsubscribe',
                    'Unsubscribed from ITES outreach via the email footer link.',
                    contact: $contact,
                    campaign: $member->campaign,
                    campaignContact: $member,
                    metadata: ['ip' => $request->ip()],
                );

                Campaign::query()->whereIn('id', $campaignIds)->get()->each(fn (Campaign $campaign) => $campaign->refreshCounters());
            });
        }

        return view('unsubscribe', [
            'member' => $member,
            'contact' => $contact,
            'campaign' => $member->campaign,
            'confirmed' => true,
        ]);
    }

    private function member(string $token): CampaignContact
    {
        return CampaignContact::query()
            ->with(['contact', 'campaign'])
            ->where('unsubscribe_token', $token)
            ->firstOrFail();
    }
}
