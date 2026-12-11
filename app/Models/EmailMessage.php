<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class EmailMessage extends Model
{
    use HasFactory;

    public const DIRECTION_OUTGOING = 'outgoing';
    public const DIRECTION_INCOMING = 'incoming';

    public const KIND_INITIAL = 'initial';
    public const KIND_FOLLOW_UP = 'follow_up';
    public const KIND_MANUAL = 'manual';
    public const KIND_REPLY = 'reply';

    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENDING = 'sending';
    public const STATUS_SENT = 'sent';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED = 'failed';
    public const STATUS_BOUNCED = 'bounced';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'email_conversation_id',
        'campaign_id',
        'contact_id',
        'campaign_contact_id',
        'scheduled_follow_up_id',
        'email_account_id',
        'email_template_id',
        'direction',
        'kind',
        'idempotency_key',
        'message_id',
        'in_reply_to',
        'references',
        'subject',
        'body_html',
        'body_text',
        'snippet',
        'from_email',
        'from_name',
        'to_email',
        'to_name',
        'status',
        'failure_type',
        'failure_reason',
        'sent_at',
        'received_at',
        'opened_at',
        'open_count',
        'clicked_at',
        'click_count',
        'tracking_token',
        'tracking_enabled',
        'headers',
        'metadata',
        'match_method',
        'match_confidence',
        'needs_review',
        'review_status',
        'is_auto_reply',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
    ];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'metadata' => 'array',
            'sent_at' => 'datetime',
            'received_at' => 'datetime',
            'opened_at' => 'datetime',
            'clicked_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'tracking_enabled' => 'boolean',
            'needs_review' => 'boolean',
            'is_auto_reply' => 'boolean',
            'match_confidence' => 'decimal:2',
            'open_count' => 'integer',
            'click_count' => 'integer',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(EmailConversation::class, 'email_conversation_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function campaignContact(): BelongsTo
    {
        return $this->belongsTo(CampaignContact::class);
    }

    public function scheduledFollowUp(): BelongsTo
    {
        return $this->belongsTo(ScheduledFollowUp::class);
    }

    public function emailAccount(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(EmailEvent::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function scopeOutgoing(Builder $query): Builder
    {
        return $query->where('direction', self::DIRECTION_OUTGOING);
    }

    public function scopeIncoming(Builder $query): Builder
    {
        return $query->where('direction', self::DIRECTION_INCOMING);
    }

    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_SENT, self::STATUS_DELIVERED]);
    }

    public function isIncoming(): bool
    {
        return $this->direction === self::DIRECTION_INCOMING;
    }

    public function isOutgoing(): bool
    {
        return $this->direction === self::DIRECTION_OUTGOING;
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_SENT, self::STATUS_DELIVERED, self::STATUS_RECEIVED => 'success',
            self::STATUS_QUEUED, self::STATUS_SENDING => 'info',
            self::STATUS_BOUNCED, self::STATUS_FAILED => 'danger',
            self::STATUS_CANCELLED => 'muted',
            default => 'neutral',
        };
    }

    public function previewText(): string
    {
        return $this->snippet ?: str(strip_tags((string) $this->body_html ?: $this->body_text))->limit(220)->toString();
    }

    /**
     * Subjects imported from IMAP can arrive MIME-encoded. Decode them for display.
     */
    public function displaySubject(): string
    {
        $subject = trim((string) ($this->subject ?? ''));

        if ($subject !== '' && str_contains($subject, '=?')) {
            $decoded = @iconv_mime_decode($subject, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

            if (is_string($decoded) && $decoded !== '') {
                $subject = trim($decoded);
            }
        }

        return $subject !== '' ? $subject : 'Reply';
    }

    /**
     * The human-written part of a reply, with quoted history and signature
     * blocks removed so response views show what the contact actually said.
     */
    public function responseText(?int $limit = null): string
    {
        $raw = trim((string) ($this->body_text ?: strip_tags((string) $this->body_html)));
        $raw = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);

        $clean = [];

        foreach (explode("\n", $raw) as $line) {
            $line = trim($line, " \t\n\r\0\x0B\u{00A0}");
            $line = preg_replace('/[ \t]+/', ' ', $line) ?? '';

            if ($line === '') {
                if ($clean !== [] && end($clean) !== '') {
                    $clean[] = '';
                }

                continue;
            }

            if (str_starts_with($line, '>')
                || preg_match('/^On\s.+\swrote:$/i', $line)
                || preg_match('/^From:\s/i', $line)
                || preg_match('/^-{2,}\s*$/', $line)
                || preg_match('/^_{5,}$/', $line)
                || stripos($line, 'You are receiving this message because ITES') !== false) {
                break;
            }

            $clean[] = $line;
        }

        $text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $clean)) ?? '');

        if ($text === '') {
            $text = trim(preg_replace('/\s+/', ' ', strip_tags($raw)) ?? '');
        }

        return $limit === null ? $text : Str::limit($text, $limit);
    }
}
