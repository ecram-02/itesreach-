<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected $fillable = [
        'name',
        'display_name',
        'email',
        'password',
        'job_title',
        'phone',
        'is_active',
        'mailbox_setup_required',
        'last_login_at',
        'timezone',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'mailbox_setup_required' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function ownedCampaigns(): HasMany
    {
        return $this->hasMany(Campaign::class, 'owner_id');
    }

    public function assignedCampaigns(): BelongsToMany
    {
        return $this->belongsToMany(Campaign::class)->withTimestamps();
    }

    public function assignedContacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'assigned_officer_id');
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    public function emailAccounts(): HasMany
    {
        return $this->hasMany(EmailAccount::class);
    }

    public function latestInvitation(): HasOne
    {
        return $this->hasOne(UserInvitation::class)->latestOfMany();
    }

    protected static function booted(): void
    {
        static::saved(function (User $user): void {
            if ($user->wasChanged(['name', 'display_name'])) {
                $user->emailAccounts()->update(['from_name' => $user->displayName()]);
            }
        });
    }

    /**
     * The name recipients and colleagues see across outreach.
     */
    public function displayName(): string
    {
        $displayName = trim((string) $this->display_name);

        return $displayName !== '' ? $displayName : (string) $this->name;
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->displayName())))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('') ?: 'IR';
    }

    public function roleLabel(): string
    {
        return $this->getRoleNames()->first() ?? 'User';
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
