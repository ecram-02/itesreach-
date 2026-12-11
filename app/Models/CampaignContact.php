<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class CampaignContact extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENT = 'sent';
    public const STATUS_AWAITING = 'awaiting_response';
    public const STATUS_RESPONDED = 'responded';
    public const STATUS_BOUNCED = 'bounced';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'campaign_id',
        'contact_id',
        'assigned_officer_id',
        'status',
        'unsubscribe_token',
        'initial_sent_at',
        'last_contacted_at',
        'responded_at',
        'completed_at',
        'next_follow_up_at',
        'follow_up_count',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'initial_sent_at' => 'datetime',
            'last_contacted_at' => 'datetime',
            'responded_at' => 'datetime',
            'completed_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
            'follow_up_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CampaignContact $member): void {
            $member->unsubscribe_token ??= Str::random(48);
        });
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function assignedOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_officer_id');
    }

    public function conversation(): HasMany
    {
        return $this->hasMany(EmailConversation::class, 'campaign_id', 'campaign_id')
            ->where('contact_id', $this->contact_id);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function scheduledFollowUps(): HasMany
    {
        return $this->hasMany(ScheduledFollowUp::class);
    }

    public function followUpAttempts(): HasMany
    {
        return $this->hasMany(FollowUpAttempt::class);
    }

    public function isAwaiting(): bool
    {
        return in_array($this->status, [self::STATUS_SENT, self::STATUS_AWAITING], true);
    }

    public function scopeAwaiting(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_SENT, self::STATUS_AWAITING, self::STATUS_QUEUED]);
    }

    public function scopeResponded(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_RESPONDED);
    }

    public function statusLabel(): string
    {
        return str($this->status)->replace('_', ' ')->title()->toString();
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_RESPONDED => 'success',
            self::STATUS_SENT, self::STATUS_AWAITING, self::STATUS_QUEUED => 'info',
            self::STATUS_BOUNCED, self::STATUS_FAILED => 'danger',
            self::STATUS_UNSUBSCRIBED, self::STATUS_CANCELLED => 'muted',
            default => 'neutral',
        };
    }
}
