<?php

namespace App\Jobs;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\EmailConversation;
use App\Models\EmailMessage;
use App\Models\Suppression;
use App\Services\EmailRenderer;
use App\Services\TrackingService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QueueCampaignEmails implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public int $campaignId)
    {
        $this->onQueue('emails');
    }

    public function handle(EmailRenderer $renderer, TrackingService $tracking): void
    {
        $campaign = Campaign::query()
            ->with(['emailAccount', 'template', 'owner', 'followUpRule'])
            ->find($this->campaignId);

        if (! $campaign || $campaign->status !== Campaign::STATUS_ACTIVE) {
            return;
        }

        if (trim((string) $campaign->body_html) === '' || ! $campaign->emailAccount?->is_active) {
            return;
        }

        $existingIds = $campaign->campaignContacts()->pluck('contact_id');

        $campaign->campaignContacts()
            ->with(['contact'])
            ->where('status', CampaignContact::STATUS_PENDING)
            ->whereNull('initial_sent_at')
            ->whereIn('contact_id', $existingIds)
            ->chunkById(100, function ($members) use ($campaign, $renderer, $tracking) {
                foreach ($members as $member) {
                    if ($campaign->fresh()->status !== Campaign::STATUS_ACTIVE) {
                        return false;
                    }

                    $contact = $member->contact;

                    if (! $contact) {
                        continue;
                    }

                    if (in_array($contact->status, ['unsubscribed', 'bounced'], true)
                        || Suppression::query()->where('email', $contact->email)->exists()) {
                        $member->update(['status' => CampaignContact::STATUS_UNSUBSCRIBED]);
                        continue;
                    }

                    if ($contact->unsubscribed_at) {
                        continue;
                    }

                    $key = "campaign:{$campaign->id}:contact:{$contact->id}:initial";

                    if (EmailMessage::query()->where('idempotency_key', $key)->where('direction', EmailMessage::DIRECTION_OUTGOING)->exists()) {
                        continue;
                    }

                    $conversation = EmailConversation::query()->firstOrCreate(
                        ['campaign_id' => $campaign->id, 'contact_id' => $contact->id],
                        [
                            'email_account_id' => $campaign->email_account_id,
                            'subject' => $campaign->subject,
                            'status' => 'open',
                        ],
                    );

                    $content = $renderer->render($contact, $campaign, $campaign->template, $member);

                    $message = DB::transaction(function () use ($campaign, $member, $contact, $conversation, $content, $key, $tracking) {
                        $message = EmailMessage::query()->create([
                            'email_conversation_id' => $conversation->id,
                            'campaign_id' => $campaign->id,
                            'contact_id' => $contact->id,
                            'campaign_contact_id' => $member->id,
                            'email_account_id' => $campaign->email_account_id,
                            'email_template_id' => $campaign->email_template_id,
                            'direction' => EmailMessage::DIRECTION_OUTGOING,
                            'kind' => EmailMessage::KIND_INITIAL,
                            'idempotency_key' => $key,
                            'subject' => $content['subject'],
                            'body_html' => $content['html'],
                            'body_text' => $content['text'],
                            'from_email' => $campaign->emailAccount->email,
                            'from_name' => $campaign->emailAccount->from_name,
                            'to_email' => $contact->email,
                            'to_name' => $contact->full_name,
                            'status' => EmailMessage::STATUS_QUEUED,
                            'tracking_token' => ($campaign->tracking_opens || $campaign->tracking_clicks) ? Str::random(48) : null,
                            'tracking_enabled' => $campaign->tracking_opens || $campaign->tracking_clicks,
                        ]);

                        $message->body_html = $tracking->prepare(
                            $message,
                            (string) $content['html'],
                            $campaign->tracking_opens,
                            $campaign->tracking_clicks,
                        );
                        $message->save();

                        return $message;
                    });

                    SendEmailMessage::dispatch($message->id);
                }
            });
    }
}
