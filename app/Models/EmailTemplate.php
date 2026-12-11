<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailTemplate extends Model
{
    use HasFactory;

    public const TYPE_INITIAL = 'initial';
    public const TYPE_FIRST_FOLLOW_UP = 'first_follow_up';
    public const TYPE_SECOND_FOLLOW_UP = 'second_follow_up';
    public const TYPE_FINAL_FOLLOW_UP = 'final_follow_up';
    public const TYPE_GENERIC = 'generic';

    public const TYPES = [
        self::TYPE_INITIAL => 'Initial outreach',
        self::TYPE_FIRST_FOLLOW_UP => 'First follow-up',
        self::TYPE_SECOND_FOLLOW_UP => 'Second follow-up',
        self::TYPE_FINAL_FOLLOW_UP => 'Final follow-up',
        self::TYPE_GENERIC => 'General',
    ];

    protected $fillable = [
        'name',
        'type',
        'subject',
        'body_html',
        'body_text',
        'signature_html',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? str($this->type)->title()->toString();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
