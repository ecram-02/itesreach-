<?php

namespace App\Livewire\EmailAccounts;

use App\Models\EmailAccount;
use App\Models\MailboxGuideImage;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use App\Services\ImapSyncService;
use App\Services\SmtpMailer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('components.layouts.app')]
#[Title('Sending accounts')]
class Index extends Component
{
    use WithFileUploads;

    public bool $showForm = false;

    public ?EmailAccount $editing = null;

    public ?int $user_id = null;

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

    public string $mailbox_password = '';

    public string $imap_folder = 'INBOX';

    public int $daily_limit = 500;

    public int $per_minute_limit = 30;

    public int $max_concurrency = 1;

    public bool $is_active = true;

    public bool $is_default = false;

    public bool $is_central = false;

    public bool $showWebmailGuide = false;

    public bool $showGuideImages = false;

    /** @var array<string, mixed> */
    public array $guideUploads = [];

    public bool $canManageServer = false;

    public function mount(): void
    {
        $this->authorize('viewAny', EmailAccount::class);
        $this->canManageServer = auth()->user()->can('email_accounts.manage');

        if (! $this->canManageServer
            && (request()->boolean('onboarding') || auth()->user()->mailbox_setup_required)
            && auth()->user()->can('create', EmailAccount::class)) {
            $this->openCreate();
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', EmailAccount::class);
        $this->resetValidation();
        $this->editing = null;
        $this->user_id = null;
        $this->reset('name', 'email', 'from_name', 'reply_to', 'smtp_host', 'smtp_username', 'smtp_password', 'imap_host', 'imap_username', 'imap_password', 'mailbox_password', 'imap_folder');
        $this->smtp_port = 587;
        $this->smtp_encryption = 'tls';
        $this->imap_port = 993;
        $this->imap_encryption = 'ssl';
        $this->imap_folder = 'INBOX';
        $this->daily_limit = 500;
        $this->per_minute_limit = 30;
        $this->max_concurrency = 1;
        $this->is_active = true;
        $this->is_central = false;
        $this->is_default = EmailAccount::query()->doesntExist();
        $this->showWebmailGuide = ! $this->canManageServer;

        if (! $this->canManageServer) {
            $settings = app(ApplicationSettingsService::class);

            $this->name = auth()->user()->name;
            $this->email = auth()->user()->email;
            $this->from_name = auth()->user()->name;
            $this->daily_limit = max(1, $settings->integer('sending.daily_limit', 500));
            $this->per_minute_limit = max(1, $settings->integer('sending.per_minute_limit', 30));
            $this->is_default = false;
        }

        $this->showForm = true;
    }

    public function openEdit(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('update', $account);

        $this->resetValidation();
        $this->editing = $account;
        $this->user_id = $account->user_id;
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
        $this->mailbox_password = '';
        $this->imap_folder = $account->imap_folder;
        $this->daily_limit = $account->daily_limit;
        $this->per_minute_limit = $account->per_minute_limit;
        $this->max_concurrency = $account->max_concurrency;
        $this->is_active = $account->is_active;
        $this->is_default = $account->is_default;
        $this->is_central = $account->is_central;
        $this->showWebmailGuide = false;
        $this->showForm = true;
    }

    public function continueToIdentityForm(): void
    {
        $this->showWebmailGuide = false;
    }

    /**
     * Keep the setup form ready for a colleague who leaves to create an app
     * password in webmail. The link still opens webmail in a new tab; this
     * method only advances the page underneath it.
     */
    public function openWebmailSetup(): void
    {
        if ($this->canManageServer || ! auth()->user()->can('create', EmailAccount::class)) {
            return;
        }

        if (! $this->showForm) {
            $this->openCreate();
        }

        $this->showWebmailGuide = false;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editing = null;
        $this->showWebmailGuide = false;
        $this->resetValidation();
    }

    public function openGuideImages(): void
    {
        abort_unless(auth()->user()->can('email_accounts.guides'), 403);

        $this->reset('guideUploads');
        $this->resetValidation();
        $this->showGuideImages = true;
    }

    public function closeGuideImages(): void
    {
        $this->showGuideImages = false;
        $this->reset('guideUploads');
        $this->resetValidation();
    }

    public function uploadGuide(string $slot): void
    {
        abort_unless(auth()->user()->can('email_accounts.guides'), 403);
        abort_unless(array_key_exists($slot, MailboxGuideImage::SLOTS), 404);

        $this->validate([
            'guideUploads.'.$slot => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'guideUploads.'.$slot.'.required' => 'Choose an image to upload.',
            'guideUploads.'.$slot.'.image' => 'Upload a PNG, JPG or WebP image.',
            'guideUploads.'.$slot.'.mimes' => 'Upload a PNG, JPG or WebP image.',
            'guideUploads.'.$slot.'.max' => 'The image must be 4 MB or smaller.',
        ]);

        $upload = $this->guideUploads[$slot];
        $path = $upload->store('mailbox-guides', 'public');

        $image = MailboxGuideImage::query()->firstOrNew(['slot' => $slot]);

        if ($image->exists && $image->path !== $path) {
            Storage::disk('public')->delete($image->path);
        }

        $image->fill([
            'path' => $path,
            'original_name' => $upload->getClientOriginalName(),
            'uploaded_by_id' => auth()->id(),
        ])->save();

        unset($this->guideUploads[$slot]);

        app(AuditLogger::class)->log('mailbox_guide.uploaded', $image, newValues: ['slot' => $slot]);

        $this->dispatch('notify', type: 'success', message: 'Guide image updated. Colleagues will see it on their setup screen.');
    }

    public function removeGuide(string $slot): void
    {
        abort_unless(auth()->user()->can('email_accounts.guides'), 403);

        $image = MailboxGuideImage::query()->where('slot', $slot)->first();

        if ($image === null) {
            return;
        }

        Storage::disk('public')->delete($image->path);
        app(AuditLogger::class)->log('mailbox_guide.removed', $image, ['slot' => $slot]);
        $image->delete();

        $this->dispatch('notify', type: 'success', message: 'Guide image removed.');
    }

    public function save(): void
    {
        $this->authorize($this->editing ? 'update' : 'create', $this->editing ?? EmailAccount::class);

        if (! $this->canManageServer) {
            $this->saveOwnIdentity();

            return;
        }

        $this->saveManagedAccount();
    }

    private function saveManagedAccount(): void
    {
        $passwordRequired = $this->editing === null ? 'required' : 'nullable';

        $validated = $this->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('email_accounts', 'email')->ignore($this->editing?->id)],
            'from_name' => ['required', 'string', 'max:120'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'smtp_host' => ['required', 'string', 'max:190'],
            'smtp_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'smtp_username' => ['required', 'string', 'max:190'],
            'smtp_password' => [$passwordRequired, 'string', 'max:500'],
            'imap_host' => ['required', 'string', 'max:190'],
            'imap_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'imap_encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'imap_username' => ['required', 'string', 'max:190'],
            'imap_password' => [$passwordRequired, 'string', 'max:500'],
            'imap_folder' => ['required', 'string', 'max:120'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:100000'],
            'per_minute_limit' => ['required', 'integer', 'min:1', 'max:1000'],
            'max_concurrency' => ['required', 'integer', 'min:1', 'max:10'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'is_central' => ['boolean'],
        ]);

        if ($this->is_central && $this->user_id !== null) {
            $this->addError('user_id', 'A central channel belongs to the whole team, so it cannot also be assigned to one colleague. Leave “Assigned to” blank.');

            return;
        }

        if ($this->user_id !== null
            && (strcasecmp($validated['smtp_username'], $validated['email']) !== 0
                || strcasecmp($validated['imap_username'], $validated['email']) !== 0)) {
            $this->addError('smtp_username', 'For a colleague’s identity, the SMTP and IMAP usernames must match their sender email. Otherwise the mailbox is not truly theirs and replies will not be tracked.');

            return;
        }

        if ($this->is_default) {
            EmailAccount::query()->whereKeyNot($this->editing?->id ?? 0)->update(['is_default' => false]);
        }

        if ($this->is_central) {
            EmailAccount::query()
                ->whereKeyNot($this->editing?->id ?? 0)
                ->where('is_central', true)
                ->update(['is_central' => false]);
        }

        if ($this->editing) {
            $values = collect($validated)->except(['smtp_password', 'imap_password'])->all();

            if ($this->smtp_password !== '') {
                $values['smtp_password'] = $this->smtp_password;
            }

            if ($this->imap_password !== '') {
                $values['imap_password'] = $this->imap_password;
            }

            $auditKeys = array_values(array_diff(array_keys($values), ['smtp_password', 'imap_password']));
            $old = $this->editing->only($auditKeys);
            $this->editing->update($values);
            app(AuditLogger::class)->log('email_account.updated', $this->editing, $old, $this->editing->only($auditKeys));
            $message = 'Sending account updated.';
        } else {
            $account = EmailAccount::query()->create([
                ...$validated,
                'credential_source' => 'own',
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

    private function saveOwnIdentity(): void
    {
        $settings = app(ApplicationSettingsService::class);
        $defaults = $settings->centralServerDefaults();

        if ($defaults === null) {
            $this->addError('email', 'Your administrator has not connected the central mail server yet. Ask them to complete Settings > Mail server before adding a sender identity.');

            return;
        }

        $passwordRequired = $this->editing === null
            || $this->editing->credential_source === 'shared'
            || strcasecmp($this->email, $this->editing->email) !== 0;

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('email_accounts', 'email')->ignore($this->editing?->id)],
            'from_name' => ['required', 'string', 'max:120'],
            'reply_to' => ['nullable', 'email', 'max:190'],
            'mailbox_password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ], [
            'mailbox_password.required' => 'Enter the password for your mailbox. This is used to send as you and read replies from your inbox.',
        ]);

        $values = [
            'name' => $validated['name'],
            'email' => trim($validated['email']),
            'from_name' => $validated['from_name'],
            'reply_to' => $validated['reply_to'] ?: null,
            'is_active' => (bool) $validated['is_active'],
            'credential_source' => 'own',
            'is_central' => false,
            'smtp_host' => $defaults['smtp_host'],
            'smtp_port' => $defaults['smtp_port'],
            'smtp_encryption' => $defaults['smtp_encryption'],
            'smtp_username' => trim($validated['email']),
            'imap_host' => $defaults['imap_host'],
            'imap_port' => $defaults['imap_port'],
            'imap_encryption' => $defaults['imap_encryption'],
            'imap_username' => trim($validated['email']),
            'imap_folder' => $defaults['imap_folder'],
        ];

        if ($this->mailbox_password !== '') {
            $values['smtp_password'] = $this->mailbox_password;
            $values['imap_password'] = $this->mailbox_password;
            $values['smtp_status'] = null;
            $values['imap_status'] = null;
            $values['smtp_error'] = null;
            $values['imap_error'] = null;
        }

        $auditKeys = array_values(array_diff(array_keys($values), ['smtp_password', 'imap_password']));

        if ($this->editing) {
            $old = $this->editing->only($auditKeys);
            $this->editing->update($values);
            app(AuditLogger::class)->log('email_account.identity_updated', $this->editing, $old, $this->editing->only($auditKeys));
            $message = 'Sender identity updated. Test SMTP and IMAP again after changing your mailbox.';
        } else {
            $account = EmailAccount::query()->create([
                'user_id' => auth()->id(),
                'daily_limit' => max(1, $settings->integer('sending.daily_limit', 500)),
                'per_minute_limit' => max(1, $settings->integer('sending.per_minute_limit', 30)),
                'max_concurrency' => 1,
                'is_default' => false,
                'smtp_status' => null,
                'imap_status' => null,
                ...$values,
            ]);

            app(AuditLogger::class)->log('email_account.identity_created', $account, newValues: [
                'email' => $account->email,
                'user_id' => $account->user_id,
                'credential_source' => $account->credential_source,
            ]);

            if (auth()->user()->mailbox_setup_required) {
                auth()->user()->forceFill(['mailbox_setup_required' => false])->save();

                $this->showForm = false;
                $this->editing = null;
                $this->mailbox_password = '';
                $this->dispatch('notify', type: 'success', message: 'Mailbox saved. Test SMTP and IMAP below before sending your first campaign.');
                $this->redirect(route('email-accounts.index'), navigate: true);

                return;
            }

            $message = 'Sender identity created. Email will be sent from '.$account->email.'. Test SMTP and IMAP before using it in a campaign.';
        }

        $this->showForm = false;
        $this->editing = null;
        $this->mailbox_password = '';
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

        $lookback = app(ApplicationSettingsService::class)->integer('automation.imap_lookback_days', 3);

        try {
            $result = $imap->sync($account, $lookback);
        } catch (\Throwable $exception) {
            $this->dispatch('notify', type: 'danger', message: 'Mailbox sync failed: '.str($exception->getMessage())->limit(180));

            return;
        }

        $this->dispatch('notify', type: 'success', message: 'Mailbox synced: '.$result['imported'].' imported, '.$result['matched'].' matched, '.$result['review'].' need review, '.$result['ignored'].' unrelated ignored.');
    }

    public function toggleActive(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('update', $account);

        $account->update(['is_active' => ! $account->is_active]);
        app(AuditLogger::class)->log('email_account.status_changed', $account, newValues: ['is_active' => $account->is_active]);
        $this->dispatch('notify', type: 'success', message: $account->is_active ? 'Account activated.' : 'Account disabled.');
    }

    public function toggleCentralChannel(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        abort_unless(auth()->user()->can('email_accounts.manage'), 403);

        if ($account->is_central) {
            $account->update(['is_central' => false]);
            app(AuditLogger::class)->log('email_account.central_channel_disabled', $account);

            $this->dispatch('notify', type: 'success', message: 'The central channel is switched off. Colleagues can no longer choose '.$account->email.' as a sender.');

            return;
        }

        if (! $account->is_active) {
            $this->dispatch('notify', type: 'warning', message: 'Activate this account before offering it to colleagues as the central channel.');

            return;
        }

        if ($account->user_id !== null) {
            $this->dispatch('notify', type: 'warning', message: 'This mailbox belongs to one colleague. Remove the assignment first if it should become the shared central channel.');

            return;
        }

        EmailAccount::query()
            ->whereKeyNot($account->id)
            ->where('is_central', true)
            ->update(['is_central' => false]);

        $account->update(['is_central' => true, 'user_id' => null]);
        app(AuditLogger::class)->log('email_account.central_channel_enabled', $account);

        $this->dispatch('notify', type: 'success', message: $account->email.' is now the central channel. Every colleague can choose it when sending a campaign.');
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
        $settings = app(ApplicationSettingsService::class);
        $mailDefaults = $settings->centralServerDefaults();

        return view('livewire.email-accounts.index', [
            'accounts' => EmailAccount::query()
                ->manageableBy(auth()->user())
                ->with('user')
                ->orderByDesc('is_central')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
            'mailServerReady' => $mailDefaults !== null,
            'mailDefaults' => $mailDefaults,
            'webmailUrl' => $settings->webmailUrl(),
            'guideImages' => MailboxGuideImage::query()->get()->keyBy('slot'),
            'canManageGuides' => auth()->user()->can('email_accounts.guides'),
            'users' => $this->canManageServer
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email'])
                : collect(),
        ]);
    }
}
