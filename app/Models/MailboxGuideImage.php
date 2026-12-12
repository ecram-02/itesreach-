<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class MailboxGuideImage extends Model
{
    /**
     * The guide steps that can carry an uploaded screenshot.
     *
     * @var array<string, string>
     */
    public const SLOTS = [
        'webmail' => 'Open webmail and sign in',
        'app_password' => 'Create an app password',
        'connect' => 'Paste the app password here',
    ];

    protected $fillable = [
        'slot',
        'path',
        'original_name',
        'uploaded_by_id',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_id');
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }

    public function label(): string
    {
        return self::SLOTS[$this->slot] ?? $this->slot;
    }
}
