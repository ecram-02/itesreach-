<?php

namespace App\Services;

use App\Models\EmailAccount;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Header\MailboxListHeader;

class SmtpMailer
{
    public function transport(EmailAccount $account): TransportInterface
    {
        $scheme = $account->smtp_encryption === 'ssl' ? 'smtps' : 'smtp';
        $query = [];

        if ($account->smtp_encryption === 'none') {
            $query['auto_tls'] = 'false';
        }

        $dsn = sprintf(
            '%s://%s:%s@%s:%d%s',
            $scheme,
            rawurlencode($account->smtp_username),
            rawurlencode((string) $account->smtp_password),
            $account->smtp_host,
            $account->smtp_port,
            $query ? '?'.http_build_query($query) : '',
        );

        return Transport::fromDsn($dsn);
    }

    public function verify(EmailAccount $account): void
    {
        $transport = $this->transport($account);

        if (! $transport instanceof \Symfony\Component\Mailer\Transport\Smtp\SmtpTransport) {
            throw new \RuntimeException('The configured transport does not support a connection check.');
        }

        try {
            $transport->start();
        } finally {
            $transport->stop();
        }
    }

    public function deliver(
        EmailAccount $account,
        string $toEmail,
        string $toName,
        string $subject,
        string $html,
        string $text,
        string $messageId,
        ?string $inReplyTo = null,
        ?string $references = null,
        array $headers = [],
    ): void {
        $from = new Address($account->email, $account->from_name);

        $email = (new Email())
            ->from($from)
            ->to(new Address($toEmail, $toName))
            ->subject($subject)
            ->html($html)
            ->text($text);

        if ($account->reply_to) {
            $email->replyTo(new Address($account->reply_to, $account->from_name));
        }

        $headerSet = $email->getHeaders();
        $headerSet->addIdHeader('Message-ID', $messageId);

        if ($inReplyTo) {
            $headerSet->addIdHeader('In-Reply-To', trim($inReplyTo, '<>'));
        }

        if ($references) {
            $headerSet->addTextHeader('References', $references);
        }

        $headerSet->addTextHeader('X-ITES-Sender', 'ITES Reach');

        foreach ($headers as $name => $value) {
            if ($value !== null && $value !== '') {
                $headerSet->addTextHeader($name, (string) $value);
            }
        }

        $transport = $this->transport($account);

        try {
            $transport->send($email);
        } finally {
            if ($transport instanceof \Symfony\Component\Mailer\Transport\Smtp\SmtpTransport) {
                $transport->stop();
            }
        }
    }

    public function messageId(EmailAccount $account): string
    {
        $domain = substr(strrchr($account->email, '@') ?: '@ites.mw', 1);
        $domain = $domain ?: 'ites.mw';

        return (string) \Illuminate\Support\Str::uuid().'@'.$domain;
    }
}
