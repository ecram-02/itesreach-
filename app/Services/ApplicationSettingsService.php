<?php

namespace App\Services;

use App\Models\ApplicationSetting;
use App\Models\EmailAccount;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class ApplicationSettingsService
{
    public const CACHE_KEY = 'ites-reach.application-settings.v2';

    /**
     * Canonical settings definitions. Values here are safe application defaults.
     *
     * @return array<string, array{value: mixed, type: string, group: string, label: string, description?: string, encrypted?: bool}>
     */
    public static function definitions(): array
    {
        return [
            'app.timezone' => [
                'value' => 'Africa/Blantyre',
                'type' => 'timezone',
                'group' => 'Application',
                'label' => 'Application timezone',
                'description' => 'Used for reporting periods, sending windows and scheduled automation.',
            ],
            'app.company_name' => [
                'value' => 'ITES',
                'type' => 'string',
                'group' => 'Application',
                'label' => 'Company name',
            ],
            'app.support_email' => [
                'value' => 'outreach@ites.mw',
                'type' => 'string',
                'group' => 'Application',
                'label' => 'Outreach team email',
            ],
            'app.default_country' => [
                'value' => 'Malawi',
                'type' => 'string',
                'group' => 'Application',
                'label' => 'Default contact country',
            ],
            'users.invite_expiry_minutes' => [
                'value' => '120',
                'type' => 'integer',
                'group' => 'Access',
                'label' => 'Invitation link expiry (minutes)',
                'description' => 'How long a colleague has to set their password after an invitation is sent. Use between 15 and 10080 minutes; the default is 120.',
            ],
            'automation.enabled' => [
                'value' => '1',
                'type' => 'boolean',
                'group' => 'Automation',
                'label' => 'Enable automation globally',
                'description' => 'Master switch for IMAP synchronisation and automatic repeat email dispatch.',
            ],
            'automation.imap_enabled' => [
                'value' => '1',
                'type' => 'boolean',
                'group' => 'Automation',
                'label' => 'Synchronise mailboxes',
            ],
            'automation.follow_ups_enabled' => [
                'value' => '1',
                'type' => 'boolean',
                'group' => 'Automation',
                'label' => 'Automatic repeat emails',
            ],
            'automation.imap_lookback_days' => [
                'value' => '3',
                'type' => 'integer',
                'group' => 'Automation',
                'label' => 'IMAP lookback days',
                'description' => 'How many days to re-scan on each sync. Duplicate messages are ignored using Message-ID.',
            ],
            'sending.daily_limit' => [
                'value' => '500',
                'type' => 'integer',
                'group' => 'Sending',
                'label' => 'Global daily sending limit',
                'description' => 'Hard ceiling across all sender accounts. Account limits are also enforced.',
            ],
            'sending.per_minute_limit' => [
                'value' => '30',
                'type' => 'integer',
                'group' => 'Sending',
                'label' => 'Default per-minute limit',
                'description' => 'Used when an account has no lower specific limit.',
            ],
            'sending.window_start' => [
                'value' => '08:00',
                'type' => 'time',
                'group' => 'Sending',
                'label' => 'Sending window starts',
            ],
            'sending.window_end' => [
                'value' => '17:00',
                'type' => 'time',
                'group' => 'Sending',
                'label' => 'Sending window ends',
            ],
            'sending.working_days_only' => [
                'value' => '1',
                'type' => 'boolean',
                'group' => 'Sending',
                'label' => 'Restrict automatic sends to weekdays',
            ],
            'mail.smtp_host' => [
                'value' => '',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'SMTP server',
                'description' => 'Configured once by an administrator. Team members only supply their own mailbox email and password.',
            ],
            'mail.smtp_port' => [
                'value' => '587',
                'type' => 'integer',
                'group' => 'Mail server',
                'label' => 'SMTP port',
            ],
            'mail.smtp_encryption' => [
                'value' => 'tls',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'SMTP encryption',
                'description' => 'Enter tls, ssl or none.',
            ],
            'mail.smtp_username' => [
                'value' => '',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'Fallback SMTP username (optional)',
                'description' => 'Only for a shared mailbox that is intentionally used by administrators. Team member identities use their own login and never this account.',
            ],
            'mail.smtp_password' => [
                'value' => '',
                'type' => 'password',
                'group' => 'Mail server',
                'label' => 'Fallback SMTP password (optional)',
                'description' => 'Stored encrypted. Only used by an intentionally shared administrator mailbox. Leave blank to keep the current password.',
                'encrypted' => true,
            ],
            'mail.imap_host' => [
                'value' => '',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'IMAP server',
                'description' => 'Configured once. Reply detection connects to each colleague’s own mailbox.',
            ],
            'mail.imap_port' => [
                'value' => '993',
                'type' => 'integer',
                'group' => 'Mail server',
                'label' => 'IMAP port',
            ],
            'mail.imap_encryption' => [
                'value' => 'ssl',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'IMAP encryption',
                'description' => 'Enter tls, ssl or none.',
            ],
            'mail.imap_username' => [
                'value' => '',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'Fallback IMAP username (optional)',
                'description' => 'Only used by explicitly shared mailbox accounts.',
            ],
            'mail.imap_password' => [
                'value' => '',
                'type' => 'password',
                'group' => 'Mail server',
                'label' => 'Fallback IMAP password (optional)',
                'description' => 'Stored encrypted. Only used by an explicitly shared mailbox. Leave blank to keep the current password.',
                'encrypted' => true,
            ],
            'mail.imap_folder' => [
                'value' => 'INBOX',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'IMAP folder',
            ],
            'mail.webmail_url' => [
                'value' => 'https://mail.itesmw.com',
                'type' => 'string',
                'group' => 'Mail server',
                'label' => 'Webmail address',
                'description' => 'Colleagues are sent here to sign in and create an app password for their own mailbox.',
            ],
            'followups.global_max' => [
                'value' => '3',
                'type' => 'integer',
                'group' => 'Repeat emails',
                'label' => 'Global maximum repeat emails',
                'description' => 'Campaigns cannot exceed this number unless it is increased by an administrator.',
            ],
            'reports.daily_enabled' => [
                'value' => '1',
                'type' => 'boolean',
                'group' => 'Reporting',
                'label' => 'Generate daily reports automatically',
            ],
            'reports.daily_time' => [
                'value' => '00:10',
                'type' => 'time',
                'group' => 'Reporting',
                'label' => 'Daily report generation time',
                'description' => 'The previous day is reported after this time.',
            ],
            'reports.weekly_enabled' => [
                'value' => '1',
                'type' => 'boolean',
                'group' => 'Reporting',
                'label' => 'Generate the weekly report automatically',
            ],
            'reports.weekly_day' => [
                'value' => '5',
                'type' => 'select',
                'group' => 'Reporting',
                'label' => 'Weekly report day',
                'description' => '5 = Friday using ISO weekdays.',
            ],
            'reports.weekly_time' => [
                'value' => '13:15',
                'type' => 'time',
                'group' => 'Reporting',
                'label' => 'Weekly report generation time',
            ],
            'reports.weekly_cutoff_day' => [
                'value' => '5',
                'type' => 'select',
                'group' => 'Reporting',
                'label' => 'Weekly reporting cutoff day',
            ],
            'reports.weekly_cutoff_time' => [
                'value' => '13:00',
                'type' => 'time',
                'group' => 'Reporting',
                'label' => 'Weekly reporting cutoff time',
            ],
            'unsubscribe.footer_text' => [
                'value' => 'You are receiving this message because ITES believes this outreach may be relevant to your work. You can unsubscribe at any time.',
                'type' => 'text',
                'group' => 'Compliance',
                'label' => 'Unsubscribe notice',
            ],
        ];
    }

    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $stored = ApplicationSetting::query()->get()->keyBy('key');
            $settings = [];

            foreach (self::definitions() as $key => $definition) {
                $record = $stored->get($key);
                $raw = $record?->value;
                $encrypted = (bool) ($definition['encrypted'] ?? false) || (bool) $record?->is_encrypted;

                $settings[$key] = [
                    'value' => $encrypted ? '' : $this->castOut($raw ?? (string) $definition['value'], $definition['type']),
                    'type' => $definition['type'],
                    'group' => $definition['group'],
                    'label' => $definition['label'],
                    'description' => $definition['description'] ?? null,
                    'encrypted' => $encrypted,
                    'has_secret' => $encrypted && $raw !== null && $raw !== '',
                ];
            }

            return $settings;
        });
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key]['value'] ?? $default;
    }

    public function secret(string $key): ?string
    {
        $record = ApplicationSetting::query()->where('key', $key)->first();

        if (! $record || $record->value === null || $record->value === '') {
            return null;
        }

        if ($record->is_encrypted) {
            try {
                return Crypt::decryptString((string) $record->value);
            } catch (\Throwable) {
                return null;
            }
        }

        return (string) $record->value;
    }

    public function boolean(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public function integer(string $key, int $default = 0): int
    {
        return (int) ($this->get($key, $default) ?? $default);
    }

    public function timezone(): string
    {
        $timezone = (string) $this->get('app.timezone', 'Africa/Blantyre');

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'Africa/Blantyre';
    }

    /**
     * The webmail address colleagues open to create a mailbox app password.
     */
    public function webmailUrl(): ?string
    {
        $url = trim((string) $this->get('mail.webmail_url', 'https://mail.itesmw.com'));

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $url : null;
    }

    public function update(array $values, ?int $userId = null): void
    {
        $definitions = self::definitions();

        foreach ($values as $key => $value) {
            if (! isset($definitions[$key])) {
                continue;
            }

            $definition = $definitions[$key];
            $serialized = $this->serializeValue($value, $definition['type']);
            $encrypted = (bool) ($definition['encrypted'] ?? false);

            if ($encrypted) {
                $serialized = Crypt::encryptString($serialized);
            }

            ApplicationSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $serialized,
                    'type' => $definition['type'],
                    'group' => $definition['group'],
                    'label' => $definition['label'],
                    'description' => $definition['description'] ?? null,
                    'is_encrypted' => $encrypted,
                    'updated_by' => $userId,
                ],
            );
        }

        Cache::forget(self::CACHE_KEY);
        $this->syncSharedSenderIdentities();
    }

    /**
     * Copy the current shared mailbox credentials onto identities that use them.
     * This keeps central password rotations from leaving team identities stale.
     */
    public function syncSharedSenderIdentities(): int
    {
        $shared = $this->sharedMailboxCredentials();

        if ($shared === null) {
            return 0;
        }

        $count = 0;

        EmailAccount::query()
            ->where('credential_source', 'shared')
            ->each(function (EmailAccount $account) use ($shared, &$count): void {
                $account->forceFill($shared)->save();
                $count++;
            });

        return $count;
    }

    /**
     * @return array<string, string|int>|null
     */
    public function sharedMailboxCredentials(): ?array
    {
        $smtpHost = trim((string) $this->get('mail.smtp_host', ''));
        $imapHost = trim((string) $this->get('mail.imap_host', ''));
        $smtpUsername = trim((string) $this->get('mail.smtp_username', ''));
        $smtpPassword = (string) ($this->secret('mail.smtp_password') ?? '');
        $imapUsername = trim((string) $this->get('mail.imap_username', ''));
        $imapPassword = (string) ($this->secret('mail.imap_password') ?? '');

        if ($smtpHost === '' || $imapHost === '' || $smtpUsername === '' || $smtpPassword === '' || $imapUsername === '' || $imapPassword === '') {
            return null;
        }

        $smtpEncryption = strtolower((string) $this->get('mail.smtp_encryption', 'tls'));
        $imapEncryption = strtolower((string) $this->get('mail.imap_encryption', 'ssl'));

        return [
            'smtp_host' => $smtpHost,
            'smtp_port' => max(1, $this->integer('mail.smtp_port', 587)),
            'smtp_encryption' => in_array($smtpEncryption, ['tls', 'ssl', 'none'], true) ? $smtpEncryption : 'tls',
            'smtp_username' => $smtpUsername,
            'smtp_password' => $smtpPassword,
            'imap_host' => $imapHost,
            'imap_port' => max(1, $this->integer('mail.imap_port', 993)),
            'imap_encryption' => in_array($imapEncryption, ['tls', 'ssl', 'none'], true) ? $imapEncryption : 'ssl',
            'imap_username' => $imapUsername,
            'imap_password' => $imapPassword,
            'imap_folder' => (string) ($this->get('mail.imap_folder', 'INBOX') ?: 'INBOX'),
        ];
    }

    /**
     * Server addresses and ports used to create personal sender identities.
     * Usernames and passwords are deliberately excluded: each colleague
     * authenticates with their own mailbox.
     *
     * @return array<string, string|int>|null
     */
    public function centralServerDefaults(): ?array
    {
        $smtpHost = trim((string) $this->get('mail.smtp_host', ''));
        $imapHost = trim((string) $this->get('mail.imap_host', ''));

        $fallback = null;

        if ($smtpHost === '' || $imapHost === '') {
            $fallback = EmailAccount::query()
                ->where('is_active', true)
                ->whereNotNull('smtp_host')
                ->whereNotNull('imap_host')
                ->orderByDesc('is_default')
                ->orderByDesc('last_smtp_tested_at')
                ->first();
        }

        $smtp = null;

        if ($smtpHost !== '') {
            $smtp = [
                'smtp_host' => $smtpHost,
                'smtp_port' => max(1, $this->integer('mail.smtp_port', 587)),
                'smtp_encryption' => $this->encryption($this->get('mail.smtp_encryption', 'tls'), 'tls'),
            ];
        } elseif ($fallback !== null) {
            $smtp = [
                'smtp_host' => $fallback->smtp_host,
                'smtp_port' => max(1, (int) $fallback->smtp_port),
                'smtp_encryption' => $this->encryption($fallback->smtp_encryption, 'tls'),
            ];
        }

        $imap = null;

        if ($imapHost !== '') {
            $imap = [
                'imap_host' => $imapHost,
                'imap_port' => max(1, $this->integer('mail.imap_port', 993)),
                'imap_encryption' => $this->encryption($this->get('mail.imap_encryption', 'ssl'), 'ssl'),
                'imap_folder' => (string) ($this->get('mail.imap_folder', 'INBOX') ?: 'INBOX'),
            ];
        } elseif ($fallback !== null) {
            $imap = [
                'imap_host' => $fallback->imap_host,
                'imap_port' => max(1, (int) $fallback->imap_port),
                'imap_encryption' => $this->encryption($fallback->imap_encryption, 'ssl'),
                'imap_folder' => (string) ($fallback->imap_folder ?: 'INBOX'),
            ];
        }

        if ($smtp === null || $imap === null) {
            return null;
        }

        return [...$smtp, ...$imap];
    }

    private function encryption(mixed $value, string $fallback): string
    {
        $value = strtolower((string) $value);

        return in_array($value, ['tls', 'ssl', 'none'], true) ? $value : $fallback;
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public static function weekdayOptions(): array
    {
        return [
            '1' => 'Monday',
            '2' => 'Tuesday',
            '3' => 'Wednesday',
            '4' => 'Thursday',
            '5' => 'Friday',
            '6' => 'Saturday',
            '7' => 'Sunday',
        ];
    }

    private function castOut(mixed $value, string $type): mixed
    {
        return match ($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $value,
            default => $value,
        };
    }

    private function serializeValue(mixed $value, string $type): string
    {
        return match ($type) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0',
            default => (string) $value,
        };
    }
}
