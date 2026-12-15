<?php

namespace App\Support;

use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

class MailThreading
{
    /**
     * Build a References value that cannot match any other message.
     *
     * Gmail starts a new conversation when a message's References header does
     * not point at an earlier message. A fresh UUID guarantees that, even when
     * a subject is reused, such as repeated password reset requests.
     */
    public static function uniqueReference(): string
    {
        return '<'.Str::uuid().'@'.self::domain().'>';
    }

    /**
     * Give a standalone message its own conversation, unless it is an actual reply.
     */
    public static function apply(Email $email, ?string $references = null): void
    {
        $email->getHeaders()->addTextHeader(
            'References',
            trim((string) $references) !== '' ? $references : self::uniqueReference(),
        );
    }

    private static function domain(): string
    {
        $host = parse_url((string) config('app.url', 'https://reach.stayvanta.com'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : 'reach.stayvanta.com';
    }
}
