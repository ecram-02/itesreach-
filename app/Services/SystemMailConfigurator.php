<?php

namespace App\Services;

class SystemMailConfigurator
{
    public function __construct(private ApplicationSettingsService $settings) {}

    public function configured(): bool
    {
        return $this->mailbox() !== null;
    }

    /**
     * Apply the administrator-configured system mailbox to Laravel's mailer.
     * This mailbox is only used for invitations, password resets and other
     * system messages; it is never offered as a campaign sender.
     */
    public function apply(): bool
    {
        $mailbox = $this->mailbox();

        if ($mailbox === null) {
            return false;
        }

        $mailer = [
            'transport' => 'smtp',
            'scheme' => $mailbox['encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $mailbox['host'],
            'port' => $mailbox['port'],
            'username' => $mailbox['email'],
            'password' => $mailbox['password'],
            'timeout' => 20,
        ];

        if ($mailbox['encryption'] === 'none') {
            $mailer['auto_tls'] = false;
        }

        config([
            'mail.default' => 'system',
            'mail.mailers.system' => $mailer,
            'mail.from' => [
                'address' => $mailbox['email'],
                'name' => $mailbox['name'],
            ],
        ]);

        return true;
    }

    /**
     * @return array{email: string, name: string, password: string, host: string, port: int, encryption: string}|null
     */
    public function mailbox(): ?array
    {
        $email = trim((string) $this->settings->get('mail.system_email', ''));
        $password = (string) ($this->settings->secret('mail.system_password') ?? '');
        $host = trim((string) $this->settings->get('mail.smtp_host', ''));

        if ($email === '' || $password === '' || $host === '') {
            return null;
        }

        $name = trim((string) $this->settings->get('mail.system_name', ''));
        $encryption = strtolower((string) $this->settings->get('mail.smtp_encryption', 'tls'));

        if (! in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            $encryption = 'tls';
        }

        return [
            'email' => $email,
            'name' => $name !== '' ? $name : $email,
            'password' => $password,
            'host' => $host,
            'port' => max(1, $this->settings->integer('mail.smtp_port', 587)),
            'encryption' => $encryption,
        ];
    }
}
