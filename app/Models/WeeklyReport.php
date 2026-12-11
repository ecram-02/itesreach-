<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeeklyReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'week_start',
        'period_start_at',
        'period_end_at',
        'cutoff_day',
        'cutoff_time',
        'timezone',
        'version',
        'is_current',
        'summary',
        'generated_at',
        'generated_by',
    ];

    protected function casts(): array
    {
        return [
            'week_start' => 'date',
            'period_start_at' => 'datetime',
            'period_end_at' => 'datetime',
            'is_current' => 'boolean',
            'summary' => 'array',
            'generated_at' => 'datetime',
            'version' => 'integer',
            'cutoff_day' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReportItem::class)->orderBy('sort_order');
    }

    public function generator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function section(string $section)
    {
        return $this->items->where('section', $section)->values();
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('is_current', true);
    }
}
