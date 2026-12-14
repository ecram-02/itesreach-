<?php

namespace App\Livewire\EmailAccounts;

use App\Models\EmailAccount;
use App\Models\MailboxGuideImage;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use App\Services\ImapSyncService;
use App\Services\SmtpMailer;
use App\Support\EmailSignature;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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

    public string $signature = '';

    public $signatureFile = null;

    public string $display_name = '';

    public bool $is_active = true;

    public bool $showWebmailGuide = false;

    #[Locked]
    public bool $onboardingWizard = false;

    #[Locked]
    public int $setupStep = 1;

    #[Locked]
    public int $formStep = 1;

    public bool $showGuideImages = false;

    /** @var array<string, mixed> */
    public array $guideUploads = [];

    public bool $canManageServer = false;

    public function mount(): void
    {
        $this->authorize('viewAny', EmailAccount::class);
        $this->canManageServer = auth()->user()->can('email_accounts.manage');
        $this->onboardingWizard = ! $this->canManageServer
            && auth()->user()->mailbox_setup_required;

        if ($this->onboardingWizard && auth()->user()->can('create', EmailAccount::class)) {
            $this->openCreate();
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', EmailAccount::class);
        $this->resetValidation();
        $this->editing = null;
        $this->reset('email', 'from_name', 'mailbox_password', 'signature', 'display_name', 'signatureFile');

        $this->user_id = auth()->id();
        $this->from_name = auth()->user()->displayName();
        $this->display_name = $this->from_name;

        if ($this->onboardingWizard && $this->nameWasGuessedFromEmail(auth()->user())) {
            $this->display_name = '';
        }

        $this->is_active = true;
        $this->setupStep = 1;
        $this->formStep = 1;
        $this->showWebmailGuide = ! $this->onboardingWizard && ! $this->canManageServer;

        if (! $this->canManageServer) {
            $this->email = auth()->user()->email;
        }

        $this->showForm = true;
    }

    public function updatedUserId(mixed $value): void
    {
        if (! $this->canManageServer) {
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

    public function openEdit(int $accountId): void
    {
        $account = EmailAccount::query()->findOrFail($accountId);
        $this->authorize('update', $account);

        $this->resetValidation();
        $this->editing = $account;
        $this->user_id = $account->user_id ?? auth()->id();
        $this->email = $account->email;
        $this->from_name = User::query()->find($this->user_id)?->displayName() ?? $account->from_name;
        $this->display_name = $this->from_name;
        $this->mailbox_password = '';
        $this->signature = (string) $account->signature;
        $this->signatureFile = null;
        $this->is_active = $account->is_active;
        $this->showWebmailGuide = false;
        $this->onboardingWizard = false;
        $this->setupStep = 1;
        $this->formStep = 1;
        $this->showForm = true;
    }

    public function continueToIdentityForm(): void
    {
        $this->showWebmailGuide = false;
        $this->formStep = 1;
    }

    /**
     * Older invitations used the part before @ in the email address as a
     * temporary display name. Do not present that guess as confirmed in the
     * setup wizard; ask the colleague to enter their real name instead.
     */
    private function nameWasGuessedFromEmail(User $user): bool
    {
        $name = trim($user->displayName());

        if ($name === '' || str_contains($name, '@')) {
            return true;
        }

        $localPart = Str::before($user->email, '@');
        $guessed = preg_replace('/[^a-zA-Z]+/', ' ', $localPart) ?? '';
        $guessed = trim(preg_replace('/\s+/', ' ', $guessed) ?? '');

        return $guessed !== '' && strcasecmp($name, Str::title($guessed)) === 0;
    }

    public function nextSetupStep(): void
    {
        if (! $this->onboardingWizard) {
            return;
        }

        if ($this->setupStep === 1) {
            $validated = $this->validate([
                'display_name' => ['required', 'string', 'max:120', function (string $attribute, mixed $value, $fail): void {
                    if (str_contains(trim((string) $value), '@')) {
                        $fail('Enter your real name. An email address cannot be your sender name.');
                    }
                }],
            ], [
                'display_name.required' => 'Confirm the name recipients should see before continuing.',
            ]);

            auth()->user()->forceFill([
                'display_name' => trim($validated['display_name']),
            ])->save();

            $this->from_name = auth()->user()->displayName();
            $this->setupStep = 2;

            return;
        }

        if ($this->setupStep === 2) {
            $this->validate([
                'email' => ['required', 'email', 'max:190', Rule::unique('email_accounts', 'email')->ignore($this->editing?->id)],
                'mailbox_password' => ['required', 'string', 'max:500'],
            ], [
                'mailbox_password.required' => 'Enter the app password for this mailbox.',
            ]);

            $settings = app(ApplicationSettingsService::class);

            if ($settings->mailServerDefaults() === null) {
                $this->addError('email', 'Ask an administrator to complete Settings > Mail server before connecting your mailbox.');

                return;
            }

            $systemEmail = trim((string) $settings->get('mail.system_email', ''));

            if ($systemEmail !== '' && strcasecmp(trim($this->email), $systemEmail) === 0) {
                $this->addError('email', 'This address is reserved for system email and cannot be used as a campaign sender.');

                return;
            }

            $this->setupStep = 3;
        }
    }

    public function previousSetupStep(): void
    {
        $this->setupStep = max(1, $this->setupStep - 1);
    }

    /**
     * The regular add/edit form is stepped as well so administrators do not
     * have to scroll through mailbox details, the signature and the review.
     */
    public function nextFormStep(): void
    {
        if ($this->onboardingWizard) {
            $this->nextSetupStep();

            return;
        }

        if ($this->formStep === 1) {
            if ($this->validateMailboxDetails()) {
                $this->formStep = 2;
            }

            return;
        }

        if ($this->formStep === 2) {
            $this->validate([
                'signature' => ['nullable', 'string', 'max:20000'],
            ], [
                'signature.max' => 'Keep the signature under 20,000 characters.',
            ]);

            $this->formStep = 3;
        }
    }

    public function previousFormStep(): void
    {
        $this->formStep = max(1, $this->formStep - 1);
    }

    private function validateMailboxDetails(): bool
    {
        $passwordRequired = $this->editing === null
            || blank($this->editing->smtp_password)
            || blank($this->editing->imap_password)
            || strcasecmp(trim($this->email), $this->editing->email) !== 0;

        $this->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'email' => ['required', 'email', 'max:190', Rule::unique('email_accounts', 'email')->ignore($this->editing?->id)],
            'mailbox_password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ], [
            'mailbox_password.required' => 'Enter the password for this mailbox. It is used to send email and read replies.',
        ]);

        $settings = app(ApplicationSettingsService::class);

        if ($settings->mailServerDefaults() === null) {
            $this->addError('email', 'The mail server is not connected yet. Ask an administrator to complete Settings > Mail server before adding a sender identity.');

            return false;
        }

        $systemEmail = trim((string) $settings->get('mail.system_email', ''));

        if ($systemEmail !== '' && strcasecmp(trim($this->email), $systemEmail) === 0) {
            $this->addError('email', 'This address is reserved for system email and cannot be used as a campaign sender.');

            return false;
        }

        $userId = $this->canManageServer ? (int) ($this->user_id ?: auth()->id()) : (int) auth()->id();
        $assignedUser = User::query()->find($userId);

        if ($assignedUser === null) {
            $this->addError('user_id', 'Choose the colleague who owns this mailbox.');

            return false;
        }

        $senderName = $assignedUser->displayName();

        if ($senderName === '' || str_contains($senderName, '@')) {
            $this->addError('from_name', 'The mailbox owner needs a real display name, not an email address, before this mailbox can be saved.');

            return false;
        }

        return true;
    }

    public function loadSignatureFile(): void
    {
        $this->validate([
            'signatureFile' => ['required', 'file', 'max:512', 'mimes:html,htm,txt'],
        ], [
            'signatureFile.required' => 'Choose an HTML or text file to load.',
            'signatureFile.file' => 'The signature must be uploaded as a file.',
            'signatureFile.max' => 'The signature file must be 512 KB or smaller.',
            'signatureFile.mimes' => 'Upload an .html, .htm or .txt file.',
        ]);

        $contents = trim(str_replace("\xEF\xBB\xBF", '', (string) $this->signatureFile?->get()));

        if ($contents === '') {
            $this->addError('signatureFile', 'That signature file is empty.');

            return;
        }

        if (mb_strlen($contents) > 20000) {
            $this->addError('signatureFile', 'The signature must be under 20,000 characters.');

            return;
        }

        $this->signature = $contents;
        $this->signatureFile = null;
        $this->resetValidation('signatureFile');
        $this->dispatch('notify', type: 'success', message: 'Signature loaded. Review the preview before saving.');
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
        if ($this->onboardingWizard) {
            return;
        }

        $this->showForm = false;
        $this->editing = null;
        $this->showWebmailGuide = false;
        $this->signatureFile = null;
        $this->formStep = 1;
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
        $defaults = $settings->mailServerDefaults();

        if ($defaults === null) {
            $this->formStep = 1;
            $this->addError('email', 'The mail server is not connected yet. Ask an administrator to complete Settings > Mail server before adding a sender identity.');

            return;
        }

        $userId = $this->canManageServer ? (int) ($this->user_id ?: auth()->id()) : (int) auth()->id();
        $assignedUser = User::query()->find($userId);

        if ($assignedUser === null) {
            $this->formStep = 1;
            $this->addError('user_id', 'Choose the colleague who owns this mailbox.');

            return;
        }

        $passwordRequired = $this->editing === null
            || blank($this->editing->smtp_password)
            || blank($this->editing->imap_password)
            || strcasecmp(trim($this->email), $this->editing->email) !== 0;

        $validated = $this->validate([
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'email' => ['required', 'email', 'max:190', Rule::unique('email_accounts', 'email')->ignore($this->editing?->id)],
            'mailbox_password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'max:500'],
            'signature' => ['nullable', 'string', 'max:20000'],
            'is_active' => ['boolean'],
        ], [
            'mailbox_password.required' => 'Enter the password for this mailbox. It is used to send email and read replies.',
            'signature.max' => 'Keep the signature under 20,000 characters.',
        ]);

        $email = trim($validated['email']);
        $systemEmail = trim((string) $settings->get('mail.system_email', ''));

        if ($systemEmail !== '' && strcasecmp($email, $systemEmail) === 0) {
            $this->formStep = 1;
            $this->addError('email', 'This address is reserved for system email and cannot be used as a campaign sender.');

            return;
        }

        $senderName = $assignedUser->displayName();

        if ($senderName === '' || str_contains($senderName, '@')) {
            $this->formStep = 1;
            $this->addError('from_name', 'The mailbox owner needs a real display name, not an email address, before this mailbox can be saved.');

            return;
        }

        $values = [
            'user_id' => $userId,
            'name' => $assignedUser->name,
            'email' => $email,
            'from_name' => $senderName,
            'signature' => trim((string) ($validated['signature'] ?? '')) ?: null,
            'reply_to' => $this->editing?->reply_to,
            'is_active' => (bool) $validated['is_active'],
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
        $this->signature = '';
        $this->signatureFile = null;
        $this->setupStep = 1;
        $this->formStep = 1;

        if (! $this->canManageServer && auth()->user()->mailbox_setup_required) {
            auth()->user()->forceFill(['mailbox_setup_required' => false])->save();
            $this->onboardingWizard = false;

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
        $mailDefaults = $settings->mailServerDefaults();

        return view('livewire.email-accounts.index', [
            'accounts' => EmailAccount::query()
                ->manageableBy(auth()->user())
                ->with('user')
                ->withCount(['campaigns', 'messages'])
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
            'mailServerReady' => $mailDefaults !== null,
            'mailDefaults' => $mailDefaults,
            'webmailUrl' => $settings->webmailUrl(),
            'signaturePreview' => EmailSignature::render($this->signature),
            'guideImages' => MailboxGuideImage::query()->get()->keyBy('slot'),
            'canManageGuides' => auth()->user()->can('email_accounts.guides'),
            'users' => $this->canManageServer
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'display_name', 'email'])
                : collect(),
        ]);
    }
}
