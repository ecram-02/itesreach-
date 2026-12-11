<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Contact extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_NEW = 'new';
    public const STATUS_CONTACTED = 'contacted';
    public const STATUS_AWAITING = 'awaiting_response';
    public const STATUS_RESPONDED = 'responded';
    public const STATUS_BOUNCED = 'bounced';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'organisation_id',
        'position',
        'phone',
        'country',
        'category',
        'assigned_officer_id',
        'notes',
        'status',
        'timezone',
        'source',
        'last_contacted_at',
        'last_responded_at',
        'unsubscribed_at',
    ];

    protected function casts(): array
    {
        return [
            'last_contacted_at' => 'datetime',
            'last_responded_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    public function assignedOfficer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_officer_id');
    }

    public function campaignContacts(): HasMany
    {
        return $this->hasMany(CampaignContact::class);
    }

    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class, 'campaign_contacts')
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

    public function activities(): HasMany
    {
        return $this->hasMany(ActivityLog::class)->latest('occurred_at');
    }

    public function suppressions(): HasMany
    {
        return $this->hasMany(Suppression::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function initials(): string
    {
        return collect([$this->first_name, $this->last_name])
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('') ?: 'C';
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->when(
            ! $user->can('contacts.view.all'),
            fn (Builder $builder) => $builder->where('assigned_officer_id', $user->id)
        );
    }

    public function scopeEligibleForOutreach(Builder $query): Builder
    {
        return $query->whereNotIn('status', [self::STATUS_UNSUBSCRIBED, self::STATUS_BOUNCED])
            ->whereNull('unsubscribed_at')
            ->whereDoesntHave('suppressions');
    }

    public function isSuppressed(): bool
    {
        return $this->status === self::STATUS_UNSUBSCRIBED
            || $this->status === self::STATUS_BOUNCED
            || $this->suppressions()->where('email', $this->email)->exists();
    }

    public function statusLabel(): string
    {
        return str($this->status)->replace('_', ' ')->title()->toString();
    }

    public function statusTone(): string
    {
        return match ($this->status) {
            self::STATUS_RESPONDED => 'success',
            self::STATUS_AWAITING, self::STATUS_CONTACTED => 'info',
            self::STATUS_BOUNCED, self::STATUS_FAILED => 'danger',
            self::STATUS_UNSUBSCRIBED => 'muted',
            default => 'neutral',
        };
    }
}
