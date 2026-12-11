<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ScheduledFollowUp extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENT = 'sent';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'campaign_id',
        'contact_id',
        'campaign_contact_id',
        'follow_up_step_id',
        'sequence',
        'status',
        'scheduled_for',
        'timezone',
        'queued_at',
        'dispatched_at',
        'cancelled_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime',
            'queued_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'sequence' => 'integer',
        ];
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

    public function step(): BelongsTo
    {
        return $this->belongsTo(FollowUpStep::class, 'follow_up_step_id');
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(FollowUpAttempt::class);
    }

    public function emailMessage(): HasOne
    {
        return $this->hasOne(EmailMessage::class);
    }
}
