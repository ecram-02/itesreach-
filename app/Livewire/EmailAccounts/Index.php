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

    public string $email = '';

    public string $from_name = '';

    public string $mailbox_password = '';

    public bool $is_active = true;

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
        $this->reset('email', 'from_name', 'mailbox_password');

        $this->user_id = auth()->id();
        $this->from_name = auth()->user()->displayName();
        $this->is_active = true;
        $this->is_central = false;
        $this->showWebmailGuide = ! $this->canManageServer;

        if (! $this->canManageServer) {
            $this->email = auth()->user()->email;
        }

        $this->showForm = true;
    }

    public function updatedUserId(mixed $value): void
    {
        if (! $this->canManageServer || $this->is_central) {
            return;
        }

        $user = User::query()->find(is_numeric($value) ? (int) $value : null);

        if ($user !== null) {
            $this->from_name = $user->displayName();

            if (trim($this->email) === '') {
                $this->email = $user->email;
            }
        }
    }

    public function updatedIsCentral(mixed $value): void
    {
        if (! $this->canManageServer) {
            $this->is_central = false;

            return;
        }

        if ((bool) $value) {
            $this->user_id = null;

            if (trim($this->from_name) === '') {
                $this->from_name = 'ITES Outreach';
            }

            return;
        }

        if ($this->user_id === null) {
            $this->user_id = auth()->id();
        }

        $this->from_name = auth()->user()->displayName();
    }

    public function openEdit(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('update', $account);

        $this->resetValidation();
        $this->editing = $account;
        $this->user_id = $account->user_id ?? ($account->is_central ? null : auth()->id());
        $this->email = $account->email;
        $this->from_name = $account->is_central
            ? $account->from_name
            : (User::query()->find($this->user_id)?->displayName() ?? $account->from_name);
        $this->mailbox_password = '';
        $this->is_active = $account->is_active;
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

        $settings = app(ApplicationSettingsService::class);
        $defaults = $settings->centralServerDefaults();

        if ($defaults === null) {
            $this->addError('email', 'The central mail server is not connected yet. Ask an administrator to complete Settings > Mail server before adding a sender identity.');

            return;
        }

        $isCentral = $this->canManageServer && (bool) $this->is_central;
        $userId = $isCentral
            ? null
            : ($this->canManageServer ? (int) ($this->user_id ?: auth()->id()) : auth()->id());
        $assignedUser = $userId !== null ? User::query()->find($userId) : null;

        if (! $isCentral && $assignedUser === null) {
            $this->addError('user_id', 'Choose the colleague who owns this mailbox.');

            return;
        }

        $passwordRequired = $this->editing === null
            || $this->editing->credential_source === 'shared'
            || blank($this->editing->smtp_password)
            || blank($this->editing->imap_password)
            || strcasecmp(trim($this->email), $this->editing->email) !== 0;

        $validated = $this->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'email' => ['required', 'email', 'max:190', Rule::unique('email_accounts', 'email')->ignore($this->editing?->id)],
            'from_name' => [$isCentral ? 'required' : 'nullable', 'string', 'max:120'],
            'mailbox_password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
            'is_central' => ['boolean'],
        ], [
            'mailbox_password.required' => 'Enter the password for this mailbox. It is used to send email and read replies.',
        ]);

        $email = trim($validated['email']);
        $senderName = $isCentral
            ? trim((string) ($validated['from_name'] ?? ''))
            : $assignedUser->displayName();

        if ($senderName === '') {
            $this->addError('from_name', 'Enter the display name recipients will see.');

            return;
        }

        $values = [
            'user_id' => $userId,
            'name' => $assignedUser?->name ?? $senderName,
            'email' => $email,
            'from_name' => $senderName,
            'reply_to' => $this->editing?->reply_to,
            'is_active' => (bool) $validated['is_active'],
            'is_central' => $isCentral,
            'credential_source' => 'own',
            'smtp_host' => $defaults['smtp_host'],
            'smtp_port' => $defaults['smtp_port'],
            'smtp_encryption' => $defaults['smtp_encryption'],
            'smtp_username' => $email,
            'imap_host' => $defaults['imap_host'],
            'imap_port' => $defaults['imap_port'],
            'imap_encryption' => $defaults['imap_encryption'],
            'imap_username' => $email,
            'imap_folder' => $defaults['imap_folder'],
        ];

        $connectionChanged = $this->editing === null
            || strcasecmp($email, $this->editing->email) !== 0
            || $this->editing->smtp_host !== $defaults['smtp_host']
            || (int) $this->editing->smtp_port !== (int) $defaults['smtp_port']
            || $this->editing->imap_host !== $defaults['imap_host']
            || (int) $this->editing->imap_port !== (int) $defaults['imap_port'];

        if ($this->editing === null) {
            $values['daily_limit'] = max(1, $settings->integer('sending.daily_limit', 500));
            $values['per_minute_limit'] = max(1, $settings->integer('sending.per_minute_limit', 30));
            $values['max_concurrency'] = 1;
            $values['is_default'] = false;
        }

        if ($connectionChanged) {
            $values['smtp_status'] = null;
            $values['imap_status'] = null;
            $values['smtp_error'] = null;
            $values['imap_error'] = null;
        }

        if ($this->mailbox_password !== '') {
            $values['smtp_password'] = $this->mailbox_password;
            $values['imap_password'] = $this->mailbox_password;
        }

        if ($isCentral) {
            EmailAccount::query()
                ->whereKeyNot($this->editing?->id ?? 0)
                ->where('is_central', true)
                ->update(['is_central' => false]);
        }

        $auditKeys = array_values(array_diff(array_keys($values), ['smtp_password', 'imap_password']));

        if ($this->editing) {
            $old = $this->editing->only($auditKeys);
            $this->editing->update($values);
            app(AuditLogger::class)->log('email_account.updated', $this->editing, $old, $this->editing->only($auditKeys));
            $message = 'Sending account updated.';
        } else {
            $account = EmailAccount::query()->create($values);

            app(AuditLogger::class)->log('email_account.created', $account, newValues: $account->only([
                'name',
                'email',
                'user_id',
                'smtp_host',
                'imap_host',
            ]));

            $message = 'Sending account created. Test SMTP and IMAP before using it in a campaign.';
        }

        $this->showForm = false;
        $this->editing = null;
        $this->mailbox_password = '';

        if (! $this->canManageServer && auth()->user()->mailbox_setup_required) {
            auth()->user()->forceFill(['mailbox_setup_required' => false])->save();

            $this->dispatch('notify', type: 'success', message: 'Mailbox saved. Test SMTP and IMAP before sending your first campaign.');
            $this->redirect(route('email-accounts.index'), navigate: true);

            return;
        }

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
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'display_name', 'email'])
                : collect(),
        ]);
    }
}
