<?php

namespace App\Livewire\FollowUps;

use App\Jobs\DispatchDueFollowUps;
use App\Models\Campaign;
use App\Models\EmailTemplate;
use App\Models\FollowUpRule;
use App\Models\ScheduledFollowUp;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Repeat emails')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: 'rules')]
    public string $tab = 'rules';

    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public bool $showForm = false;

    public ?FollowUpRule $editing = null;

    public string $name = '';

    public string $description = '';

    public bool $is_active = true;

    public bool $is_default = false;

    public bool $use_working_days = true;

    public int $max_follow_ups = 3;

    public string $sending_window_start = '08:00';

    public string $sending_window_end = '17:00';

    public string $timezone = 'Africa/Blantyre';

    /** @var array<int, array{delay_days: int|string, email_template_id: int|string}> */
    public array $steps = [];

    public function mount(): void
    {
        $this->authorize('viewAny', FollowUpRule::class);
        $this->timezone = app(ApplicationSettingsService::class)->timezone();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage('scheduledPage');
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = $tab === 'scheduled' ? 'scheduled' : 'rules';
        $this->resetPage('scheduledPage');
    }

    public function openCreate(): void
    {
        $this->authorize('create', FollowUpRule::class);

        $this->resetValidation();
        $this->editing = null;
        $this->name = '';
        $this->description = '';
        $this->is_active = true;
        $this->is_default = false;
        $this->use_working_days = true;
        $this->max_follow_ups = app(ApplicationSettingsService::class)->integer('followups.global_max', 3);
        $this->sending_window_start = '08:00';
        $this->sending_window_end = '17:00';
        $this->timezone = app(ApplicationSettingsService::class)->timezone();
        $this->steps = [
            ['delay_days' => 3, 'email_template_id' => ''],
        ];
        $this->showForm = true;
    }

    public function openEdit(int $ruleId): void
    {
        $rule = FollowUpRule::query()->with('steps')->findOrFail($ruleId);
        $this->authorize('update', $rule);

        $this->resetValidation();
        $this->editing = $rule;
        $this->name = $rule->name;
        $this->description = (string) $rule->description;
        $this->is_active = $rule->is_active;
        $this->is_default = $rule->is_default;
        $this->use_working_days = $rule->use_working_days;
        $this->max_follow_ups = $rule->max_follow_ups;
        $this->sending_window_start = $rule->sending_window_start;
        $this->sending_window_end = $rule->sending_window_end;
        $this->timezone = $rule->timezone ?: app(ApplicationSettingsService::class)->timezone();
        $this->steps = $rule->steps->map(fn ($step) => [
            'delay_days' => $step->delay_days,
            'email_template_id' => $step->email_template_id,
        ])->values()->all();

        if ($this->steps === []) {
            $this->addStep();
        }

        $this->showForm = true;
    }

    public function addStep(): void
    {
        if (count($this->steps) >= 10) {
            return;
        }

        $this->steps[] = ['delay_days' => 3, 'email_template_id' => ''];
    }

    public function removeStep(int $index): void
    {
        unset($this->steps[$index]);
        $this->steps = array_values($this->steps);
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editing = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize($this->editing ? 'update' : 'create', $this->editing ?? FollowUpRule::class);

        $globalMax = max(1, app(ApplicationSettingsService::class)->integer('followups.global_max', 3));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150', \Illuminate\Validation\Rule::unique('follow_up_rules', 'name')->ignore($this->editing?->id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'use_working_days' => ['boolean'],
            'max_follow_ups' => ['required', 'integer', 'min:1', 'max:'.$globalMax],
            'sending_window_start' => ['required', 'date_format:H:i'],
            'sending_window_end' => ['required', 'date_format:H:i', 'after:sending_window_start'],
            'timezone' => ['required', 'string', \Illuminate\Validation\Rule::in(timezone_identifiers_list())],
            'steps' => ['required', 'array', 'min:1', 'max:10'],
            'steps.*.delay_days' => ['required', 'integer', 'min:1', 'max:60'],
            'steps.*.email_template_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('email_templates', 'id')],
        ]);

        $validated['max_follow_ups'] = min($validated['max_follow_ups'], count($validated['steps']));

        \Illuminate\Support\Facades\DB::transaction(function () use ($validated) {
            $rule = $this->editing ?? new FollowUpRule();
            $values = collect($validated)->except('steps')->all();

            if ($this->is_default) {
                FollowUpRule::query()->whereKeyNot($rule->id ?? 0)->update(['is_default' => false]);
            }

            if ($this->editing) {
                $old = $rule->only(array_keys($values));
                $rule->update($values);
                app(AuditLogger::class)->log('follow_up_rule.updated', $rule, $old, $rule->only(array_keys($old)));
            } else {
                $rule->fill([...$values, 'created_by' => auth()->id()])->save();
                app(AuditLogger::class)->log('follow_up_rule.created', $rule, newValues: $values);
            }

            $rule->steps()->delete();

            foreach ($validated['steps'] as $index => $step) {
                $rule->steps()->create([
                    'sequence' => $index + 1,
                    'delay_days' => (int) $step['delay_days'],
                    'email_template_id' => filled($step['email_template_id'] ?? null) ? (int) $step['email_template_id'] : null,
                ]);
            }
        });

        $this->showForm = false;
        $this->editing = null;
        $this->dispatch('notify', type: 'success', message: 'Repeat email rule saved. New campaign schedules use the latest steps.');
    }

    public function makeDefault(int $ruleId): void
    {
        $rule = FollowUpRule::query()->findOrFail($ruleId);
        $this->authorize('update', $rule);

        \Illuminate\Support\Facades\DB::transaction(function () use ($rule) {
            FollowUpRule::query()->whereKeyNot($rule->id)->update(['is_default' => false]);
            $rule->update(['is_default' => true, 'is_active' => true]);
            app(AuditLogger::class)->log('follow_up_rule.default', $rule);
        });

        $this->dispatch('notify', type: 'success', message: 'Default repeat email rule updated.');
    }

    public function delete(int $ruleId): void
    {
        $rule = FollowUpRule::query()->findOrFail($ruleId);
        $this->authorize('delete', $rule);

        app(AuditLogger::class)->log('follow_up_rule.deleted', $rule, $rule->only(['name']));
        $rule->delete();

        $this->dispatch('notify', type: 'success', message: 'Repeat email rule deleted.');
    }

    public function cancelScheduled(int $scheduledId): void
    {
        $followUp = ScheduledFollowUp::query()->findOrFail($scheduledId);
        $this->authorize('manage', FollowUpRule::class);

        if (! in_array($followUp->status, [ScheduledFollowUp::STATUS_PENDING, ScheduledFollowUp::STATUS_QUEUED], true)) {
            $this->dispatch('notify', type: 'warning', message: 'This repeat email has already been processed.');

            return;
        }

        $followUp->forceFill([
            'status' => ScheduledFollowUp::STATUS_CANCELLED,
            'cancelled_at' => now(),
            'reason' => 'cancelled_by_user',
        ])->save();

        app(AuditLogger::class)->log('scheduled_follow_up.cancelled', $followUp);
        $this->dispatch('notify', type: 'success', message: 'Scheduled repeat email cancelled.');
    }

    public function dispatchDue(): void
    {
        $this->authorize('dispatch', FollowUpRule::class);

        $due = ScheduledFollowUp::query()
            ->where('status', ScheduledFollowUp::STATUS_PENDING)
            ->where('scheduled_for', '<=', now())
            ->count();

        if ($due === 0) {
            $this->dispatch('notify', type: 'info', message: 'There are no due repeat emails to dispatch.');

            return;
        }

        DispatchDueFollowUps::dispatch();

        $this->dispatch('notify', type: 'success', message: $due.' due '.str('repeat email')->plural($due).' queued for dispatch. Sending rules and suppression checks are applied before each send.');
    }

    public function render()
    {
        $rules = FollowUpRule::query()
            ->with(['steps.template'])
            ->withCount('campaigns')
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('description', 'like', $term));
            })
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $scheduled = ScheduledFollowUp::query()
            ->with(['campaign', 'contact', 'step.template'])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->search !== '' && $this->tab === 'scheduled', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->whereHas('contact', fn ($contact) => $contact->where('first_name', 'like', $term)->orWhere('last_name', 'like', $term)->orWhere('email', 'like', $term))
                    ->orWhereHas('campaign', fn ($campaign) => $campaign->where('name', 'like', $term)));
            })
            ->orderBy('scheduled_for')
            ->paginate(20, pageName: 'scheduledPage');

        return view('livewire.follow-ups.index', [
            'rules' => $rules,
            'scheduled' => $scheduled,
            'templates' => EmailTemplate::query()->where('is_active', true)->orderBy('type')->orderBy('name')->get(),
            'globalMax' => max(1, app(ApplicationSettingsService::class)->integer('followups.global_max', 3)),
            'statuses' => [
                ScheduledFollowUp::STATUS_PENDING => 'Pending',
                ScheduledFollowUp::STATUS_QUEUED => 'Queued',
                ScheduledFollowUp::STATUS_SENT => 'Sent',
                ScheduledFollowUp::STATUS_CANCELLED => 'Cancelled',
                ScheduledFollowUp::STATUS_FAILED => 'Failed',
            ],
            'dueCount' => ScheduledFollowUp::query()->where('status', ScheduledFollowUp::STATUS_PENDING)->where('scheduled_for', '<=', now())->count(),
        ]);
    }
}
