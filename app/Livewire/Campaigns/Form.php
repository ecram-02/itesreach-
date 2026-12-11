<?php

namespace App\Livewire\Campaigns;

use App\Models\Campaign;
use App\Models\EmailAccount;
use App\Models\EmailTemplate;
use App\Models\FollowUpRule;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Campaign')]
class Form extends Component
{
    public ?Campaign $campaign = null;

    public string $name = '';

    public string $description = '';

    public string $objective = '';

    public string $subject = '';

    public ?int $email_account_id = null;

    public ?int $email_template_id = null;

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

    public function mount(?Campaign $campaign = null): void
    {
        $user = auth()->user();
        $settings = app(ApplicationSettingsService::class);

        if ($campaign?->exists) {
            $this->authorize('update', $campaign);
            $this->campaign = $campaign;
            $this->isEditing = true;

            $this->fill([
                'name' => $campaign->name,
                'description' => (string) $campaign->description,
                'objective' => (string) $campaign->objective,
                'subject' => $campaign->subject,
                'email_account_id' => $campaign->email_account_id,
                'email_template_id' => $campaign->email_template_id,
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

            return;
        }

        $this->authorize('create', Campaign::class);
        $this->owner_id = $user->id;
        $this->start_date = now($settings->timezone())->toDateString();
        $this->timezone = $settings->timezone();
        $this->sending_window_start = (string) $settings->get('sending.window_start', '08:00');
        $this->sending_window_end = (string) $settings->get('sending.window_end', '17:00');
        $this->max_follow_ups = $settings->integer('followups.global_max', 3);

        $this->email_account_id = EmailAccount::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->value('id');

        $this->follow_up_rule_id = FollowUpRule::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->value('id');

        $template = EmailTemplate::query()
            ->where('is_active', true)
            ->where('type', EmailTemplate::TYPE_INITIAL)
            ->orderBy('name')
            ->first();

        if ($template) {
            $this->email_template_id = $template->id;
            $this->subject = $template->subject;
        }
    }

    public function updatedEmailTemplateId(): void
    {
        if (! $this->email_template_id) {
            return;
        }

        $template = EmailTemplate::query()->find($this->email_template_id);

        if ($template && trim($this->subject) === '') {
            $this->subject = $template->subject;
        }
    }

    public function save(): void
    {
        $settings = app(ApplicationSettingsService::class);
        $globalMax = max(0, $settings->integer('followups.global_max', 3));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'objective' => ['nullable', 'string', 'max:1000'],
            'subject' => ['required', 'string', 'max:255'],
            'email_account_id' => ['required', 'integer', Rule::exists('email_accounts', 'id')->where('is_active', true)],
            'email_template_id' => ['nullable', 'integer', Rule::exists('email_templates', 'id')],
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
        ]);

        if ($this->follow_up_enabled && ! $validated['follow_up_rule_id']) {
            $this->addError('follow_up_rule_id', 'Choose a follow-up rule or turn automated follow-ups off.');

            return;
        }

        if ($this->isEditing) {
            $campaign = $this->campaign;
            $old = $campaign->only(array_keys($validated));
            $campaign->update($validated);
            app(AuditLogger::class)->log('campaign.updated', $campaign, $old, $campaign->only(array_keys($old)));

            $this->dispatch('notify', type: 'success', message: 'Campaign details saved.');

            $this->redirect(route('campaigns.show', $campaign), navigate: true);

            return;
        }

        $campaign = Campaign::query()->create([
            ...$validated,
            'status' => Campaign::STATUS_DRAFT,
        ]);

        app(AuditLogger::class)->log('campaign.created', $campaign, newValues: $campaign->only(array_keys($validated)));

        $this->dispatch('notify', type: 'success', message: 'Campaign created. Add recipients before launching.');

        $this->redirect(route('campaigns.show', $campaign), navigate: true);
    }

    public function render()
    {
        return view('livewire.campaigns.form', [
            'accounts' => EmailAccount::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(),
            'templates' => EmailTemplate::query()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
            'rules' => FollowUpRule::query()->where('is_active', true)->with('steps')->orderByDesc('is_default')->orderBy('name')->get(),
            'owners' => auth()->user()->can('campaigns.view.all')
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : User::query()->whereKey(auth()->id())->get(['id', 'name']),
            'globalMax' => max(0, app(ApplicationSettingsService::class)->integer('followups.global_max', 3)),
            'selectedTemplate' => $this->email_template_id ? EmailTemplate::query()->find($this->email_template_id) : null,
        ]);
    }
}
