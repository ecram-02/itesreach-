<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivityLog extends Model
{
    use HasFactory;

    public const TYPE_NOTE = 'note';
    public const TYPE_SENT = 'email_sent';
    public const TYPE_DELIVERED = 'email_delivered';
    public const TYPE_OPENED = 'email_opened';
    public const TYPE_CLICKED = 'link_clicked';
    public const TYPE_FOLLOW_UP = 'follow_up_sent';
    public const TYPE_RESPONSE = 'response_received';
    public const TYPE_BOUNCE = 'bounce_detected';
    public const TYPE_UNSUBSCRIBE = 'unsubscribe';
    public const TYPE_MANUAL = 'manual_action';

    protected $fillable = [
        'contact_id',
        'campaign_id',
        'campaign_contact_id',
        'email_message_id',
        'actor_id',
        'type',
        'description',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function emailMessage(): BelongsTo
    {
        return $this->belongsTo(EmailMessage::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
