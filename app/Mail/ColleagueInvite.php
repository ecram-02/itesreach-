<?php

namespace App\Mail;

use App\Models\User;
use App\Support\MailThreading;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

class ColleagueInvite extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public string $url,
        public int $expiresInMinutes,
        public string $roleName,
        public ?string $invitedByName = null,
        public string $expiresAtLabel = '',
        public string $companyName = 'ITES',
        public ?string $supportEmail = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Set your '.config('app.name').' password',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.colleague-invite',
            text: 'emails.colleague-invite-text',
        );
    }

    public function headers(): Headers
    {
        return new Headers(
            references: [MailThreading::uniqueReference()],
        );
    }
}
