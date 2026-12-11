<?php

namespace App\Livewire\EmailAccounts;

use App\Models\EmailAccount;
use App\Services\AuditLogger;
use App\Services\ImapSyncService;
use App\Services\SmtpMailer;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Sending accounts')]
class Index extends Component
{
    public bool $showForm = false;

    public ?EmailAccount $editing = null;

    public string $name = '';

    public string $email = '';

    public string $from_name = '';

    public string $reply_to = '';

    public string $smtp_host = '';

    public int $smtp_port = 587;

    public string $smtp_encryption = 'tls';

    public string $smtp_username = '';

    public string $smtp_password = '';

    public string $imap_host = '';

    public int $imap_port = 993;

    public string $imap_encryption = 'ssl';

    public string $imap_username = '';

    public string $imap_password = '';

    public string $imap_folder = 'INBOX';

    public int $daily_limit = 500;

    public int $per_minute_limit = 30;

    public int $max_concurrency = 1;

    public bool $is_active = true;

    public bool $is_default = false;

    public function mount(): void
    {
        $this->authorize('viewAny', EmailAccount::class);
    }

    public function openCreate(): void
    {
        $this->authorize('create', EmailAccount::class);
        $this->resetValidation();
        $this->editing = null;
        $this->reset('name', 'email', 'from_name', 'reply_to', 'smtp_host', 'smtp_username', 'smtp_password', 'imap_host', 'imap_username', 'imap_password', 'imap_folder');
        $this->smtp_port = 587;
        $this->smtp_encryption = 'tls';
        $this->imap_port = 993;
        $this->imap_encryption = 'ssl';
        $this->imap_folder = 'INBOX';
        $this->daily_limit = 500;
        $this->per_minute_limit = 30;
        $this->max_concurrency = 1;
        $this->is_active = true;
        $this->is_default = EmailAccount::query()->doesntExist();
        $this->showForm = true;
    }

    public function openEdit(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('update', $account);

        $this->resetValidation();
        $this->editing = $account;
        $this->name = $account->name;
        $this->email = $account->email;
        $this->from_name = $account->from_name;
        $this->reply_to = (string) $account->reply_to;
        $this->smtp_host = $account->smtp_host;
        $this->smtp_port = $account->smtp_port;
        $this->smtp_encryption = $account->smtp_encryption;
        $this->smtp_username = $account->smtp_username;
        $this->smtp_password = '';
        $this->imap_host = $account->imap_host;
        $this->imap_port = $account->imap_port;
        $this->imap_encryption = $account->imap_encryption;
        $this->imap_username = $account->imap_username;
        $this->imap_password = '';
        $this->imap_folder = $account->imap_folder;
        $this->daily_limit = $account->daily_limit;
        $this->per_minute_limit = $account->per_minute_limit;
        $this->max_concurrency = $account->max_concurrency;
        $this->is_active = $account->is_active;
        $this->is_default = $account->is_default;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editing = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize($this->editing ? 'update' : 'create', $this->editing ?? EmailAccount::class);

        $passwordRequired = $this->editing === null ? 'required' : 'nullable';

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', \Illuminate\Validation\Rule::unique('email_accounts', 'email')->ignore($this->editing?->id)],
            'from_name' => ['required', 'string', 'max:120'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'smtp_host' => ['required', 'string', 'max:190'],
            'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', \Illuminate\Validation\Rule::in(['tls', 'ssl', 'none'])],
            'smtp_username' => ['required', 'string', 'max:190'],
            'smtp_password' => [$passwordRequired, 'string', 'max:500'],
            'imap_host' => ['required', 'string', 'max:190'],
            'imap_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'imap_encryption' => ['required', \Illuminate\Validation\Rule::in(['tls', 'ssl', 'none'])],
            'imap_username' => ['required', 'string', 'max:190'],
            'imap_password' => [$passwordRequired, 'string', 'max:500'],
            'imap_folder' => ['required', 'string', 'max:120'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:100000'],
            'per_minute_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'max_concurrency' => ['required', 'integer', 'min:1', 'max:10'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
        ]);

        if ($this->is_default) {
            EmailAccount::query()->whereKeyNot($this->editing?->id ?? 0)->update(['is_default' => false]);
        }

        if ($this->editing) {
            $values = collect($validated)->except(['smtp_password', 'imap_password'])->all();

            if ($this->smtp_password !== '') {
                $values['smtp_password'] = $this->smtp_password;
            }

            if ($this->imap_password !== '') {
                $values['imap_password'] = $this->imap_password;
            }

            $old = $this->editing->only(array_keys($values));
            $this->editing->update($values);
            app(AuditLogger::class)->log('email_account.updated', $this->editing, $old, $this->editing->only(array_keys($old)));
            $message = 'Sending account updated.';
        } else {
            $account = EmailAccount::query()->create([
                ...$validated,
                'smtp_status' => null,
                'imap_status' => null,
            ]);

            app(AuditLogger::class)->log('email_account.created', $account, newValues: $account->only(['name', 'email', 'smtp_host', 'imap_host']));
            $message = 'Sending account created. Test both connections before launching a campaign.';
        }

        $this->showForm = false;
        $this->editing = null;
        $this->dispatch('notify', type: 'success', message: $message);
    }

    public function testSmtp(int $accountId, SmtpMailer $mailer): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('test', $account);

        try {
            $mailer->verify($account);
            $account->forceFill([
                'last_smtp_tested_at' => now(),
                'smtp_status' => 'connected',
                'smtp_error' => null,
            ])->save();

            app(AuditLogger::class)->log('email_account.smtp_tested', $account, newValues: ['status' => 'connected']);
            $this->dispatch('notify', type: 'success', message: 'SMTP connection succeeded for '.$account->name.'.');
        } catch (\Throwable $exception) {
            $account->forceFill([
                'last_smtp_tested_at' => now(),
                'smtp_status' => 'failed',
                'smtp_error' => str($exception->getMessage())->limit(900),
            ])->save();

            app(AuditLogger::class)->log('email_account.smtp_tested', $account, newValues: ['status' => 'failed']);
            $this->dispatch('notify', type: 'danger', message: 'SMTP connection failed: '.str($exception->getMessage())->limit(180));
        }
    }

    public function testImap(int $accountId, ImapSyncService $imap): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('test', $account);

        try {
            $imap->verify($account);
            $account->forceFill([
                'imap_status' => 'connected',
                'imap_error' => null,
            ])->save();

            app(AuditLogger::class)->log('email_account.imap_tested', $account, newValues: ['status' => 'connected']);
            $this->dispatch('notify', type: 'success', message: 'IMAP connection succeeded for '.$account->name.'.');
        } catch (\Throwable $exception) {
            $account->forceFill([
                'imap_status' => 'failed',
                'imap_error' => str($exception->getMessage())->limit(900),
            ])->save();

            app(AuditLogger::class)->log('email_account.imap_tested', $account, newValues: ['status' => 'failed']);
            $this->dispatch('notify', type: 'danger', message: 'IMAP connection failed: '.str($exception->getMessage())->limit(180));
        }
    }

    public function syncNow(int $accountId, ImapSyncService $imap): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('test', $account);

        $lookback = app(\App\Services\ApplicationSettingsService::class)->integer('automation.imap_lookback_days', 3);

        try {
            $result = $imap->sync($account, $lookback);
        } catch (\Throwable $exception) {
            $this->dispatch('notify', type: 'danger', message: 'Mailbox sync failed: '.str($exception->getMessage())->limit(180));

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'Mailbox synced: '.$result['imported'].' imported, '.$result['matched'].' matched, '.$result['review'].' need review.');
    }

    public function toggleActive(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('update', $account);

        $account->update(['is_active' => ! $account->is_active]);
        app(AuditLogger::class)->log('email_account.status_changed', $account, newValues: ['is_active' => $account->is_active]);
        $this->dispatch('notify', type: 'success', message: $account->is_active ? 'Account activated.' : 'Account disabled.');
    }

    public function delete(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('delete', $account);

        app(AuditLogger::class)->log('email_account.deleted', $account, $account->only(['name', 'email']));
        $account->delete();
        $this->dispatch('notify', type: 'success', message: 'Sending account deleted.');
    }

    public function render()
    {
        return view('livewire.email-accounts.index', [
            'accounts' => EmailAccount::query()->orderByDesc('is_default')->orderBy('name')->get(),
        ]);
    }
}
