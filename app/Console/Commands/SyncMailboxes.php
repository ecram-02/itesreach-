<?php

namespace App\Console\Commands;

use App\Jobs\SyncEmailAccount;
use App\Models\EmailAccount;
use App\Services\ApplicationSettingsService;
use Illuminate\Console\Command;

class SyncMailboxes extends Command
{
    protected $signature = 'automation:sync-mailboxes';

    protected $description = 'Queue IMAP synchronisation for every active sending account.';

    public function handle(ApplicationSettingsService $settings): int
    {
        if (! $settings->boolean('automation.enabled', true) || ! $settings->boolean('automation.imap_enabled', true)) {
            $this->info('Mailbox synchronisation is disabled.');

            return self::SUCCESS;
        }

        $accounts = EmailAccount::query()
            ->where('is_active', true)
            ->whereNotNull('imap_host')
            ->get();

        foreach ($accounts as $account) {
            SyncEmailAccount::dispatch($account->id);
        }

        $this->info($accounts->count().' mailbox(es) queued for synchronisation.');

        return self::SUCCESS;
    }
}
