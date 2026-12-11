<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'credential_source',
        'name',
        'email',
        'from_name',
        'reply_to',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'smtp_password',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_username',
        'imap_password',
        'imap_folder',
        'daily_limit',
        'per_minute_limit',
        'max_concurrency',
        'is_active',
        'is_default',
        'last_smtp_tested_at',
        'smtp_status',
        'smtp_error',
        'last_imap_synced_at',
        'imap_status',
        'imap_error',
        'settings',
    ];

    protected $hidden = [
        'smtp_password',
        'imap_password',
    ];

    protected function casts(): array
    {
        return [
            'smtp_password' => 'encrypted',
            'imap_password' => 'encrypted',
            'settings' => 'array',
            'smtp_port' => 'integer',
            'imap_port' => 'integer',
            'daily_limit' => 'integer',
            'per_minute_limit' => 'integer',
            'max_concurrency' => 'integer',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'last_smtp_tested_at' => 'datetime',
            'last_imap_synced_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(EmailConversation::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeAvailableTo(Builder $query, User $user): Builder
    {
        if ($user->can('email_accounts.manage')) {
            return $query;
        }

        return $query->where(function (Builder $builder) use ($user) {
            $builder->whereNull('user_id')
                ->orWhere('user_id', $user->id);
        });
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id !== null && $this->user_id === $user->id;
    }

    public function usesSharedCredentials(): bool
    {
        return $this->credential_source === 'shared';
    }

    public function scopeConfigured($query)
    {
        return $query->whereNotNull('smtp_host')
            ->whereNotNull('smtp_username')
            ->whereNotNull('smtp_password')
            ->whereNotNull('imap_host')
            ->whereNotNull('imap_username')
            ->whereNotNull('imap_password');
    }

    public function statusLabel(): string
    {
        return $this->is_active ? 'Active' : 'Disabled';
    }
}
