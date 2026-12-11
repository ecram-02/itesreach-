<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EmailConversation extends Model
{
    use HasFactory;

    protected $fillable = [
        'campaign_id',
        'contact_id',
        'email_account_id',
        'subject',
        'root_message_id',
        'last_message_at',
        'first_response_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'last_message_at' => 'datetime',
            'first_response_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function emailAccount(): BelongsTo
    {
        return $this->belongsTo(EmailAccount::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(EmailMessage::class);
    }

    public function incomingMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class)->where('direction', 'incoming');
    }

    public function outgoingMessages(): HasMany
    {
        return $this->hasMany(EmailMessage::class)->where('direction', 'outgoing');
    }

    public function latestMessage()
    {
        return $this->hasOne(EmailMessage::class)->latestOfMany();
    }
}
