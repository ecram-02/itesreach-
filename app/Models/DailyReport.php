<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DailyReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'report_date',
        'timezone',
        'summary',
        'generated_at',
        'generated_by',
    ];

    protected function casts(): array
    {
        return [
            'report_date' => 'date',
            'summary' => 'array',
            'generated_at' => 'datetime',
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
}
