<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FollowUpRule extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'is_active',
        'is_default',
        'use_working_days',
        'max_follow_ups',
        'sending_window_start',
        'sending_window_end',
        'timezone',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'use_working_days' => 'boolean',
            'max_follow_ups' => 'integer',
        ];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(FollowUpStep::class)->orderBy('sequence');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function activeSteps()
    {
        return $this->steps()->with('template')->get();
    }
}
