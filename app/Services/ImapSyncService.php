<?php

namespace App\Services;

use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailConversation;
use App\Models\EmailEvent;
use App\Models\EmailMessage;
use App\Models\ScheduledFollowUp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;

class ImapSyncService
{
    public function client(EmailAccount $account): Client
    {
        $encryption = $account->imap_encryption ?: false;

        $manager = new ClientManager([
            'default' => 'ites',
            'accounts' => [
                'ites' => [
                    'host' => $account->imap_host,
                    'port' => $account->imap_port,
                    'encryption' => $encryption === 'none' ? false : $encryption,
                    'validate_cert' => true,
                    'username' => $account->imap_username,
                    'password' => (string) $account->imap_password,
                    'protocol' => 'imap',
                    'timeout' => 20,
                ],
            ],
        ]);

        return $manager->account('ites');
    }

    public function verify(EmailAccount $account): void
    {
        $client = $this->client($account);

        try {
            $client->connect();
            $client->getFolder($account->imap_folder ?: 'INBOX');
        } finally {
            try {
                $client->disconnect();
            } catch (\Throwable) {
                // Connection may not have been established.
            }
        }
    }

    public function sync(EmailAccount $account, int $lookbackDays = 3): array
    {
        $client = $this->client($account);
        $summary = ['scanned' => 0, 'imported' => 0, 'matched' => 0, 'review' => 0, 'auto_replies' => 0, 'duplicates' => 0, 'ignored' => 0];

        try {
            $client->connect();
            $folder = $client->getFolder($account->imap_folder ?: 'INBOX');

            if (! $folder) {
                throw new \RuntimeException('The configured IMAP folder could not be opened.');
            }

            $messages = $folder->query()
                ->whereSince(CarbonImmutable::now()->subDays(max(1, $lookbackDays))->toDateString())
                ->leaveUnread()
                ->setFetchBody(true)
                ->limit(500)
                ->get();

            foreach ($messages as $raw) {
                $summary['scanned']++;

                try {
                    $result = $this->importMessage($account, $raw);
                    $summary[$result]++;
                } catch (\Throwable $exception) {
                    Log::warning('ITES Reach IMAP message import failed', [
                        'account_id' => $account->id,
                        'uid' => $raw->uid,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            $account->forceFill([
                'last_imap_synced_at' => now(),
                'imap_status' => 'connected',
                'imap_error' => null,
            ])->save();
        } catch (\Throwable $exception) {
            $account->forceFill([
                'imap_status' => 'failed',
                'imap_error' => Str::limit($exception->getMessage(), 900),
            ])->save();

            throw $exception;
        } finally {
            try {
                $client->disconnect();
            } catch (\Throwable) {
                // Already disconnected.
            }
        }

        return $summary;
    }

    private function importMessage(EmailAccount $account, $raw): string
    {
        $messageId = trim((string) ($raw->getMessageId()->first() ?? ''));
        $uid = (int) $raw->uid;
        $dedupeKey = $messageId !== '' ? 'imap:'.$messageId : 'imap:'.$account->id.':'.$uid;

        if (EmailMessage::query()->where('message_id', $messageId)->exists()
            || EmailMessage::query()->where('idempotency_key', $dedupeKey)->exists()) {
            return 'duplicates';
        }

        $from = $raw->getFrom()->first();
        $fromEmail = strtolower((string) ($from?->mail ?? ''));
        $fromName = trim((string) ($from?->personal ?? ''));
        $subject = trim((string) ($raw->getSubject()->first() ?? '(no subject)'));

        if ($subject !== '' && str_contains($subject, '=?')) {
            $decoded = @iconv_mime_decode($subject, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

            if (is_string($decoded) && $decoded !== '') {
                $subject = trim($decoded);
            }
        }
        $receivedAt = $raw->getDate()->first();
        $receivedAt = $receivedAt ? CarbonImmutable::parse($receivedAt) : CarbonImmutable::now();
        $html = (string) $raw->getHTMLBody();
        $text = (string) $raw->getTextBody();
        $snippet = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($html !== '' ? $html : $text)) ?? ''), 500);
        $inReplyTo = trim((string) ($raw->getInReplyTo()->first() ?? ''));
        $references = (string) ($raw->getReferences()->first() ?? '');

        $header = $raw->getHeader();
        $autoSubmitted = strtolower((string) ($header->get('auto-submitted')->first() ?? ''));
        $precedence = strtolower((string) ($header->get('precedence')->first() ?? ''));
        $xAutoReply = $header->has('x-autoreply') || $header->has('x-autorespond');
        $isAutoReply = ($autoSubmitted !== '' && $autoSubmitted !== 'no')
            || in_array($precedence, ['bulk', 'junk', 'list'], true)
            || $xAutoReply
            || str_contains(strtolower($subject), 'out of office')
            || str_contains(strtolower($subject), 'automatic reply');

        $contact = $fromEmail !== '' ? Contact::query()->where('email', $fromEmail)->first() : null;
        $matchedMessage = null;

        if ($inReplyTo !== '' || $references !== '') {
            $candidates = collect(preg_split('/\s+/', trim($inReplyTo.' '.$references)))
                ->map(fn ($id) => trim($id, "<> \t\n\r\0\x0B"))
                ->filter()
                ->take(15)
                ->values();

            if ($candidates->isNotEmpty()) {
                $matchedMessage = EmailMessage::query()
                    ->outgoing()
                    ->whereIn('message_id', $candidates->all())
                    ->latest('id')
                    ->first();
            }
        }

        $campaignId = null;
        $campaignContactId = null;
        $matchMethod = null;
        $confidence = null;
        $needsReview = true;

        if ($matchedMessage?->campaign_id) {
            $campaignId = $matchedMessage->campaign_id;
            $campaignContactId = $matchedMessage->campaign_contact_id;
            $contact = $contact ?? $matchedMessage->contact;
            $matchMethod = 'headers';
            $confidence = 1;
            $needsReview = false;
        } elseif ($contact) {
            $wasContacted = EmailMessage::query()
                ->outgoing()
                ->successful()
                ->where('email_account_id', $account->id)
                ->where('contact_id', $contact->id)
                ->whereNotNull('sent_at')
                ->where('sent_at', '<=', $receivedAt)
                ->exists();

            if (! $wasContacted) {
                return 'ignored';
            }

            $matchMethod = 'sender';
            $confidence = 0.5;
        } else {
            return 'ignored';
        }

        $message = EmailMessage::query()->create([
            'campaign_id' => $campaignId,
            'contact_id' => $contact?->id,
            'campaign_contact_id' => $campaignContactId,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_INCOMING,
            'kind' => EmailMessage::KIND_REPLY,
            'idempotency_key' => $dedupeKey,
            'message_id' => $messageId !== '' ? $messageId : null,
            'in_reply_to' => $inReplyTo !== '' ? Str::limit($inReplyTo, 900) : null,
            'references' => $references !== '' ? Str::limit($references, 4000) : null,
            'subject' => Str::limit($subject, 250),
            'body_html' => $html !== '' ? $html : null,
            'body_text' => $text !== '' ? $text : null,
            'snippet' => $snippet,
            'from_email' => Str::limit($fromEmail, 250),
            'from_name' => Str::limit($fromName, 250),
            'to_email' => $account->email,
            'to_name' => $account->from_name,
            'status' => EmailMessage::STATUS_RECEIVED,
            'received_at' => $receivedAt,
            'match_method' => $matchMethod,
            'match_confidence' => $confidence,
            'needs_review' => $isAutoReply ? false : $needsReview,
            'review_status' => $isAutoReply ? 'auto_reply' : ($needsReview ? 'pending' : 'matched'),
            'is_auto_reply' => $isAutoReply,
            'metadata' => ['imap_uid' => $uid, 'imap_folder' => $account->imap_folder],
        ]);

        if ($isAutoReply) {
            return 'auto_replies';
        }

        if ($campaignId && ! $needsReview && $contact) {
            $this->recordResponse($message, $campaignId, $campaignContactId, $contact);

            return 'matched';
        }

        if ($contact) {
            app(ActivityLogger::class)->log(
                'response_flagged',
                'Incoming reply from '.$contact->email.' needs campaign review.',
                contact: $contact,
                message: $message,
                occurredAt: $receivedAt,
            );
        }

        return 'review';
    }

    private function recordResponse(EmailMessage $message, int $campaignId, ?int $campaignContactId, Contact $contact): void
    {
        DB::transaction(function () use ($message, $campaignId, $campaignContactId, $contact) {
            $conversation = EmailConversation::query()->firstOrCreate(
                ['campaign_id' => $campaignId, 'contact_id' => $contact->id],
                [
                    'email_account_id' => $message->email_account_id,
                    'subject' => $message->subject ?: 'Conversation',
                    'status' => 'open',
                ],
            );

            $conversation->forceFill([
                'first_response_at' => $conversation->first_response_at ?? $message->received_at,
                'last_message_at' => $message->received_at,
                'status' => 'responded',
            ])->save();

            $message->forceFill(['email_conversation_id' => $conversation->id])->save();

            $member = $campaignContactId ? CampaignContact::query()->find($campaignContactId) : null;

            if ($member) {
                $member->forceFill([
                    'status' => CampaignContact::STATUS_RESPONDED,
                    'responded_at' => $member->responded_at ?? $message->received_at,
                    'next_follow_up_at' => null,
                ])->save();

                ScheduledFollowUp::query()
                    ->where('campaign_contact_id', $member->id)
                    ->whereIn('status', [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED])
                    ->update([
                        'status' => ScheduledFollowUp::STATUS_CANCELLED,
                        'cancelled_at' => now(),
                        'reason' => 'contact_responded',
                    ]);
            }

            $contact->forceFill([
                'status' => Contact::STATUS_RESPONDED,
                'last_responded_at' => $message->received_at,
            ])->save();

            EmailEvent::query()->firstOrCreate(
                ['deduplication_key' => 'message:'.$message->id.':received'],
                [
                    'email_message_id' => $message->id,
                    'campaign_id' => $campaignId,
                    'contact_id' => $contact->id,
                    'campaign_contact_id' => $campaignContactId,
                    'type' => 'response_received',
                    'source' => 'imap',
                    'occurred_at' => $message->received_at,
                ],
            );

            app(ActivityLogger::class)->log(
                'response_received',
                'Reply received from '.$contact->email.' and matched to the campaign.',
                contact: $contact,
                campaign: $message->campaign,
                campaignContact: $member,
                message: $message,
                occurredAt: $message->received_at,
            );

            $message->campaign?->refreshCounters();
        });
    }
}
