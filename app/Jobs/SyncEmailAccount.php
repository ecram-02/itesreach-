<?php

namespace App\Jobs;

use App\Models\EmailAccount;
use App\Services\ImapSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncEmailAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public int $accountId)
    {
        $this->onQueue('mail-sync');
    }

    public function handle(ImapSyncService $imap): void
    {
        $account = EmailAccount::query()->find($this->accountId);

        if (! $account || ! $account->is_active) {
            return;
        }

        $lookback = app(\App\Services\ApplicationSettingsService::class)->integer('automation.imap_lookback_days', 3);

        try {
            $result = $imap->sync($account, $lookback);

            Log::info('ITES Reach mailbox sync completed', [
                'account_id' => $account->id,
                ...$result,
            ]);
        } catch (\Throwable $exception) {
            Log::warning('ITES Reach mailbox sync failed', [
                'account_id' => $account->id,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }
}
