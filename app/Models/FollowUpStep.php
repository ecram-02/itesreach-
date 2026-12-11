<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUpStep extends Model
{
    use HasFactory;

    protected $fillable = [
        'follow_up_rule_id',
        'sequence',
        'delay_days',
        'email_template_id',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'delay_days' => 'integer',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(FollowUpRule::class, 'follow_up_rule_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }
}
