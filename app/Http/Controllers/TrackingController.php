<?php

namespace App\Http\Controllers;

use App\Models\EmailEvent;
use App\Models\EmailMessage;
use App\Services\ActivityLogger;
use App\Services\TrackingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TrackingController extends Controller
{
    public function open(EmailMessage $message, ActivityLogger $activity): Response
    {
        if ($message->tracking_enabled && $message->direction === EmailMessage::DIRECTION_OUTGOING) {
            $firstOpen = $message->open_count === 0;

            $message->forceFill([
                'opened_at' => $message->opened_at ?? now(),
                'open_count' => $message->open_count + 1,
            ])->save();

            EmailEvent::query()->create([
                'email_message_id' => $message->id,
                'campaign_id' => $message->campaign_id,
                'contact_id' => $message->contact_id,
                'campaign_contact_id' => $message->campaign_contact_id,
                'type' => 'opened',
                'source' => 'pixel',
                'occurred_at' => now(),
            ]);

            if ($firstOpen) {
                $activity->log(
                    'email_opened',
                    'Email opened by '.($message->contact?->email ?? 'the recipient').'.',
                    contact: $message->contact,
                    campaign: $message->campaign,
                    campaignContact: $message->campaignContact,
                    message: $message,
                );
            }
        }

        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

        return response($gif, 200, [
            'Content-Type' => 'image/gif',
            'Content-Length' => (string) strlen($gif),
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function click(Request $request, EmailMessage $message, TrackingService $tracking, ActivityLogger $activity): RedirectResponse
    {
        $target = $tracking->decodeUrl((string) $request->query('url'));

        if ($target === null || ! $message->tracking_enabled) {
            abort(404);
        }

        $firstClick = $message->click_count === 0;

        $message->forceFill([
            'clicked_at' => $message->clicked_at ?? now(),
            'click_count' => $message->click_count + 1,
        ])->save();

        EmailEvent::query()->create([
            'email_message_id' => $message->id,
            'campaign_id' => $message->campaign_id,
            'contact_id' => $message->contact_id,
            'campaign_contact_id' => $message->campaign_contact_id,
            'type' => 'clicked',
            'source' => 'redirect',
            'metadata' => ['url' => $target],
            'occurred_at' => now(),
        ]);

        if ($firstClick) {
            $activity->log(
                'link_clicked',
                'A tracked link was clicked by '.($message->contact?->email ?? 'the recipient').'.',
                contact: $message->contact,
                campaign: $message->campaign,
                campaignContact: $message->campaignContact,
                message: $message,
                metadata: ['url' => $target],
            );
        }

        return redirect()->away($target);
    }
}
