<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Campaign extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_READY = 'ready';
    public const STATUS_SENDING = 'sending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_READY,
        self::STATUS_SENDING,
        self::STATUS_ACTIVE,
        self::STATUS_PAUSED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    protected static function booted(): void
    {
        static::creating(function (Campaign $campaign): void {
            if ($campaign->created_by_id === null && auth()->check()) {
                $campaign->created_by_id = auth()->id();
            }

            if (blank($campaign->slug)) {
                $campaign->slug = static::uniqueSlug((string) $campaign->name);
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'campaign';

        if (ctype_digit($base)) {
            $base = 'campaign-'.$base;
        }

        if ($base === 'create') {
            $base = 'create-campaign';
        }

        $slug = $base;
        $suffix = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $query) => $query->whereKeyNot($ignoreId))
            ->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    protected $fillable = [
        'name',
        'slug',
        'description',
        'objective',
        'email_account_id',
        'email_template_id',
        'follow_up_rule_id',
        'owner_id',
        'created_by_id',
        'subject',
        'body_html',
        'status',
        'start_date',
        'follow_up_enabled',
        'max_follow_ups',
        'sending_window_start',
        'sending_window_end',
        'timezone',
        'tracking_opens',
        'tracking_clicks',
        'daily_limit_override',
        'launched_at',
        'paused_at',
        'completed_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'follow_up_enabled' => 'boolean',
            'tracking_opens' => 'boolean',
            'tracking_clicks' => 'boolean',
            'max_follow_ups' => 'integer',
            'daily_limit_override' => 'integer',
            'total_recipients' => 'integer',
            'sent_count' => 'integer',
            'delivered_count' => 'integer',
            'response_count' => 'integer',
            'failed_count' => 'integer',
            'bounce_count' => 'integer',
            'follow_up_sent_count' => 'integer',
            'unsubscribed_count' => 'integer',
            'launched_at' => 'datetime',
            'paused_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function emailAccount(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    public function followUpRule(): BelongsTo
    {
        return $this->belongsTo(FollowUpRule::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'campaign_user')->withTimestamps();
    }

    public function campaignContacts(): HasMany
    {
        return $this->hasMany(CampaignContact::class);
    }

    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'campaign_contacts')
            ->withPivot(['status', 'responded_at', 'last_contacted_at'])
            ->withTimestamps();
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(EmailConversation::class);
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

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('campaigns.view.all')) {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($user) {
            $builder->where('owner_id', $user->id)
                ->orWhereHas('assignedUsers', fn (Builder $users) => $users->whereKey($user->id));
        });
    }

    public function scopeLaunched(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_SENDING, self::STATUS_ACTIVE, self::STATUS_PAUSED]);
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_READY], true);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function canReceiveAutomatedSends(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function statusLabel(): string
    {
        return str($this->status)->title()->toString();
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'success',
            self::STATUS_SENDING => 'info',
            self::STATUS_PAUSED => 'warning',
            self::STATUS_READY => 'info',
            self::STATUS_COMPLETED => 'muted',
            self::STATUS_CANCELLED => 'danger',
            default => 'neutral',
        };
    }

    public function responseRate(): float
    {
        if ($this->sent_count === 0) {
            return 0;
        }

        return round(($this->response_count / $this->sent_count) * 100, 1);
    }

    public function progressPercentage(): int
    {
        if ($this->total_recipients === 0) {
            return 0;
        }

        return min(100, (int) round(($this->sent_count / $this->total_recipients) * 100));
    }

    public function refreshCounters(): void
    {
        $this->forceFill([
            'total_recipients' => $this->campaignContacts()->count(),
            'sent_count' => $this->messages()->outgoing()->successful()->count(),
            'response_count' => $this->campaignContacts()->whereNotNull('responded_at')->count(),
            'failed_count' => $this->messages()->outgoing()->where('status', EmailMessage::STATUS_FAILED)->count(),
            'bounce_count' => $this->messages()->outgoing()->where('status', EmailMessage::STATUS_BOUNCED)->count(),
            'follow_up_sent_count' => $this->messages()->outgoing()->where('kind', EmailMessage::KIND_FOLLOW_UP)->successful()->count(),
            'unsubscribed_count' => $this->campaignContacts()->where('status', CampaignContact::STATUS_UNSUBSCRIBED)->count(),
        ])->save();
    }
}
