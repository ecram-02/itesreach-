<?php

namespace App\Livewire\Campaigns;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\FollowUpRule;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use App\Services\CampaignSendingService;
use App\Support\EmailBody;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Campaign')]
class Form extends Component
{
    use WithPagination;

    public ?Campaign $campaign = null;

    public string $name = '';

    public string $description = '';

    public string $objective = '';

    public string $subject = '';

    public string $body_html = '';

    public ?int $email_account_id = null;

    public string $sender_channel = 'personal';

    public ?int $follow_up_rule_id = null;

    public ?int $owner_id = null;

    public ?string $start_date = null;

    public bool $follow_up_enabled = true;

    public ?int $max_follow_ups = null;

    public string $sending_window_start = '08:00';

    public string $sending_window_end = '17:00';

    public string $timezone = 'Africa/Blantyre';

    public bool $tracking_opens = false;

    public bool $tracking_clicks = false;

    public ?int $daily_limit_override = null;

    public bool $isEditing = false;

    public int $step = 1;

    public string $contactSearch = '';

    public string $recipientCategory = '';

    /** @var array<int, string|int> */
    public array $selectedContacts = [];

    public function mount(?Campaign $campaign = null): void
    {
        $user = auth()->user();
        $settings = app(ApplicationSettingsService::class);

        if ($campaign?->exists) {
            $this->authorize('update', $campaign);
            $campaign->loadMissing(['template', 'emailAccount']);
            $this->campaign = $campaign;
            $this->isEditing = true;

            $this->fill([
                'name' => $campaign->name,
                'description' => (string) $campaign->description,
                'objective' => (string) $campaign->objective,
                'subject' => $campaign->subject,
                'body_html' => (string) ($campaign->body_html ?: $campaign->template?->body_html ?? ''),
                'email_account_id' => $campaign->email_account_id,
                'follow_up_rule_id' => $campaign->follow_up_rule_id,
                'owner_id' => $campaign->owner_id,
                'start_date' => $campaign->start_date?->toDateString(),
                'follow_up_enabled' => $campaign->follow_up_enabled,
                'max_follow_ups' => $campaign->max_follow_ups,
                'sending_window_start' => $campaign->sending_window_start,
                'sending_window_end' => $campaign->sending_window_end,
                'timezone' => $campaign->timezone,
                'tracking_opens' => $campaign->tracking_opens,
                'tracking_clicks' => $campaign->tracking_clicks,
                'daily_limit_override' => $campaign->daily_limit_override,
            ]);

            $this->sender_channel = $campaign->emailAccount?->is_central ? 'central' : 'personal';

            return;
        }

        $this->authorize('create', Campaign::class);
        $this->owner_id = $user->id;
        $this->start_date = now($settings->timezone())->toDateString();
        $this->timezone = $settings->timezone();
        $this->sending_window_start = (string) $settings->get('sending.window_start', '08:00');
        $this->sending_window_end = (string) $settings->get('sending.window_end', '17:00');
        $this->max_follow_ups = $settings->integer('followups.global_max', 3);

        $accounts = EmailAccount::query()
            ->availableTo($user)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $selectedAccount = $accounts->firstWhere('user_id', $user->id)
            ?? $accounts->firstWhere('is_central', true)
            ?? $accounts->first();

        $this->email_account_id = $selectedAccount?->id;
        $this->sender_channel = $selectedAccount?->is_central ? 'central' : 'personal';

        $this->follow_up_rule_id = FollowUpRule::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->value('id');
    }

    public function updatedContactSearch(): void
    {
        $this->resetPage('wizardContacts');
    }

    public function updatedRecipientCategory(): void
    {
        $this->resetPage('wizardContacts');
    }

    public function nextStep(): void
    {
        if ($this->isEditing) {
            return;
        }

        if ($this->step === 1) {
            $this->validateDetails();
            $this->resetValidation();
            $this->step = 2;

            return;
        }

        if ($this->step === 2) {
            $this->validatedSelection();
            $this->resetValidation();
            $this->step = 3;
        }
    }

    public function previousStep(): void
    {
        $this->resetValidation();
        $this->step = max(1, $this->step - 1);
    }

    public function updatedSenderChannel(string $value): void
    {
        $this->resetValidation('email_account_id');

        $accounts = EmailAccount::query()
            ->availableTo(auth()->user())
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        if ($value === 'central') {
            $centralId = $accounts->firstWhere('is_central', true)?->id;

            if ($centralId !== null) {
                $this->email_account_id = $centralId;
            }

            return;
        }

        $current = $accounts->firstWhere('id', $this->email_account_id);

        if ($current === null || $current->is_central) {
            $this->email_account_id = $accounts->firstWhere('user_id', auth()->id())?->id
                ?? $accounts->firstWhere('is_central', false)?->id;
        }
    }

    public function selectCurrentPage(): void
    {
        $ids = $this->availableContactsQuery()
            ->forPage($this->getPage('wizardContacts'), 12)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $this->selectedContacts = array_values(array_unique([
            ...array_filter($this->selectedContacts, fn ($id) => $id !== ''),
            ...$ids,
        ]));
    }

    public function selectAllMatching(): void
    {
        $ids = $this->availableContactsQuery()
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $this->selectedContacts = array_values(array_unique([
            ...array_filter($this->selectedContacts, fn ($id) => $id !== ''),
            ...$ids,
        ]));
    }

    public function clearSelection(): void
    {
        $this->selectedContacts = [];
    }

    public function createCampaign(): void
    {
        $this->authorize('create', Campaign::class);

        if ($this->isEditing) {
            return;
        }

        [$campaign, $contacts] = $this->storeCampaign();

        $this->dispatch('notify', type: 'success', message: 'Campaign created with '.$contacts->count().' '.str('recipient')->plural($contacts->count()).'. Review it and launch when ready.');

        $this->redirect(route('campaigns.show', $campaign), navigate: true);
    }

    public function createAndSend(CampaignSendingService $sender): void
    {
        $this->authorize('create', Campaign::class);

        if ($this->isEditing) {
            return;
        }

        [$campaign, $contacts] = $this->storeCampaign();

        try {
            $sender->launch($campaign);
            app(AuditLogger::class)->log('campaign.launched', $campaign);

            $this->dispatch('notify', type: 'success', message: 'Campaign created and '.$contacts->count().' '.str('email')->plural($contacts->count()).' queued for immediate sending.');
        } catch (\Throwable $exception) {
            $this->dispatch('notify', type: 'danger', message: 'Campaign saved as a draft, but sending could not start: '.$exception->getMessage());
        }

        $this->redirect(route('campaigns.show', $campaign), navigate: true);
    }

    /**
     * @return array{0: Campaign, 1: Collection<int, Contact>}
     */
    private function storeCampaign(): array
    {
        $validated = $this->validateDetails();
        $contactIds = $this->validatedSelection();

        $contacts = Contact::query()
            ->visibleTo(auth()->user())
            ->eligibleForOutreach()
            ->whereIn('id', $contactIds)
            ->get();

        if ($contacts->isEmpty()) {
            throw ValidationException::withMessages([
                'selectedContacts' => 'None of the selected contacts are still available. Go back and choose recipients again.',
            ]);
        }

        $campaign = DB::transaction(function () use ($validated, $contacts) {
            $campaign = Campaign::query()->create([
                ...$validated,
                'created_by_id' => auth()->id(),
                'status' => Campaign::STATUS_DRAFT,
            ]);

            foreach ($contacts as $contact) {
                CampaignContact::query()->create([
                    'campaign_id' => $campaign->id,
                    'contact_id' => $contact->id,
                    'assigned_officer_id' => $contact->assigned_officer_id ?? $campaign->owner_id,
                    'status' => CampaignContact::STATUS_PENDING,
                ]);
            }

            $campaign->refreshCounters();

            return $campaign;
        });

        app(AuditLogger::class)->log('campaign.created', $campaign, newValues: collect($validated)->except('body_html')->all());
        app(AuditLogger::class)->log('campaign.recipients_added', $campaign, newValues: [
            'added' => $contacts->count(),
            'contact_ids' => $contacts->pluck('id')->all(),
        ]);

        return [$campaign, $contacts];
    }

    public function save(): void
    {
        if (! $this->isEditing) {
            $this->createCampaign();

            return;
        }

        $this->authorize('update', $this->campaign);

        $validated = $this->validateDetails();
        $campaign = $this->campaign;
        $old = collect($campaign->only(array_keys($validated)))->except('body_html')->all();
        $campaign->update($validated);
        app(AuditLogger::class)->log('campaign.updated', $campaign, $old, collect($campaign->only(array_keys($old)))->except('body_html')->all());

        $this->dispatch('notify', type: 'success', message: 'Campaign details saved.');

        $this->redirect(route('campaigns.show', $campaign), navigate: true);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDetails(): array
    {
        $settings = app(ApplicationSettingsService::class);
        $globalMax = max(0, $settings->integer('followups.global_max', 3));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'objective' => ['nullable', 'string', 'max:1000'],
            'subject' => ['required', 'string', 'max:255'],
            'body_html' => ['required', 'string', 'max:200000'],
            'email_account_id' => ['required', 'integer', Rule::exists('email_accounts', 'id')->where('is_active', true)],
            'sender_channel' => ['required', Rule::in(['personal', 'central'])],
            'follow_up_rule_id' => ['nullable', 'integer', Rule::exists('follow_up_rules', 'id')],
            'owner_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'start_date' => ['nullable', 'date'],
            'follow_up_enabled' => ['boolean'],
            'max_follow_ups' => ['nullable', 'integer', 'min:0', 'max:'.$globalMax],
            'sending_window_start' => ['required', 'date_format:H:i'],
            'sending_window_end' => ['required', 'date_format:H:i', 'after:sending_window_start'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'tracking_opens' => ['boolean'],
            'tracking_clicks' => ['boolean'],
            'daily_limit_override' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ], [
            'sending_window_end.after' => 'The sending window must end after it starts.',
            'email_account_id.required' => 'Connect a sending mailbox before creating a campaign.',
        ]);

        if ($this->follow_up_enabled && ! $validated['follow_up_rule_id']) {
            throw ValidationException::withMessages([
                'follow_up_rule_id' => 'Choose a repeat email rule or turn automated repeat emails off.',
            ]);
        }

        if (! auth()->user()->can('campaigns.view.all')) {
            $expectedOwner = $this->campaign?->owner_id ?? auth()->id();

            if ((int) $validated['owner_id'] !== (int) $expectedOwner) {
                throw ValidationException::withMessages([
                    'owner_id' => 'Only an administrator can assign a campaign to another team member.',
                ]);
            }
        }

        $validated['subject'] = trim(preg_replace('/\s+/', ' ', $validated['subject']) ?? '');
        $validated['body_html'] = EmailBody::prepare($validated['body_html']);

        if ($validated['body_html'] === '') {
            $this->step = 1;

            throw ValidationException::withMessages([
                'body_html' => 'Paste the email message before continuing.',
            ]);
        }

        $accountAvailable = EmailAccount::query()
            ->availableTo(auth()->user())
            ->whereKey($validated['email_account_id'])
            ->where('is_active', true)
            ->first();

        if (! $accountAvailable) {
            throw ValidationException::withMessages([
                'email_account_id' => 'Choose an active sending account that is available to you.',
            ]);
        }

        if ((bool) $accountAvailable->is_central !== ($validated['sender_channel'] === 'central')) {
            throw ValidationException::withMessages([
                'email_account_id' => $validated['sender_channel'] === 'central'
                    ? 'The central channel is not available. Choose your own email instead, or ask an administrator to switch the central channel on.'
                    : 'Choose one of your own mailboxes, or select the central channel explicitly.',
            ]);
        }

        unset($validated['sender_channel']);

        return $validated;
    }

    /**
     * @return array<int, int>
     */
    private function validatedSelection(): array
    {
        $ids = collect($this->selectedContacts)
            ->filter(fn ($id) => $id !== '' && $id !== null)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            throw ValidationException::withMessages([
                'selectedContacts' => 'Select at least one contact for this campaign.',
            ]);
        }

        $available = Contact::query()
            ->visibleTo(auth()->user())
            ->eligibleForOutreach()
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();

        if ($available->isEmpty()) {
            throw ValidationException::withMessages([
                'selectedContacts' => 'The selected contacts are no longer available. Choose recipients again.',
            ]);
        }

        if ($available->count() !== $ids->count()) {
            $this->selectedContacts = $available->map(fn ($id) => (string) $id)->all();
        }

        return $available->all();
    }

    private function availableContactsQuery()
    {
        $term = '%'.trim($this->contactSearch).'%';

        return Contact::query()
            ->visibleTo(auth()->user())
            ->eligibleForOutreach()
            ->when($this->recipientCategory !== '', fn ($query) => $query->where('category', $this->recipientCategory))
            ->when(trim($this->contactSearch) !== '', function ($query) use ($term) {
                $query->where(function ($inner) use ($term) {
                    $inner->where('first_name', 'like', $term)
                        ->orWhere('last_name', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->orderBy('first_name')
            ->orderBy('last_name');
    }

    public function render()
    {
        $availableContacts = $this->isEditing ? null : $this->availableContactsQuery()->paginate(12, pageName: 'wizardContacts');
        $reviewContacts = collect();

        if (! $this->isEditing && $this->step === 3) {
            $ids = collect($this->selectedContacts)
                ->filter(fn ($id) => $id !== '' && $id !== null)
                ->map(fn ($id) => (int) $id)
                ->unique();

            $reviewContacts = Contact::query()
                ->visibleTo(auth()->user())
                ->eligibleForOutreach()
                ->whereIn('id', $ids)
                ->orderBy('first_name')
                ->get();
        }

        $accounts = EmailAccount::query()
            ->availableTo(auth()->user())
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('livewire.campaigns.form', [
            'accounts' => $accounts,
            'personalAccounts' => $accounts->where('is_central', false)->values(),
            'centralAccount' => $accounts->firstWhere('is_central', true),
            'previewBody' => EmailBody::prepare($this->body_html),
            'rules' => FollowUpRule::query()->where('is_active', true)->with('steps')->orderByDesc('is_default')->orderBy('name')->get(),
            'owners' => auth()->user()->can('campaigns.view.all')
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'display_name'])
                : User::query()->whereKey(auth()->id())->get(['id', 'name', 'display_name']),
            'globalMax' => max(0, app(ApplicationSettingsService::class)->integer('followups.global_max', 3)),
            'availableContacts' => $availableContacts,
            'reviewContacts' => $reviewContacts,
            'selectedCount' => count(array_filter($this->selectedContacts, fn ($id) => $id !== '' && $id !== null)),
            'recipientCategories' => Contact::query()
                ->visibleTo(auth()->user())
                ->eligibleForOutreach()
                ->whereNotNull('category')
                ->where('category', '!=', '')
                ->distinct()
                ->orderBy('category')
                ->pluck('category'),
        ]);
    }
}
