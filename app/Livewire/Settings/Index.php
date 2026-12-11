<?php

namespace App\Livewire\Settings;

use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Application settings')]
class Index extends Component
{
    /** @var array<string, mixed> */
    public array $values = [];

    public function mount(): void
    {
        abort_unless(auth()->user()->can('settings.view'), 403);

        foreach (app(ApplicationSettingsService::class)->all() as $key => $setting) {
            $this->values[$key] = $setting['value'];
        }
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('settings.manage'), 403);

        $definitions = ApplicationSettingsService::definitions();

        $rules = [];

        foreach ($definitions as $key => $definition) {
            $label = 'values.'.$key;

            $rules[$label] = match ($definition['type']) {
                'boolean' => ['boolean'],
                'integer' => ['required', 'integer', 'min:0', 'max:1000000'],
                'time' => ['required', 'date_format:H:i'],
                'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
                'select' => ['required', 'string', Rule::in(array_keys(ApplicationSettingsService::weekdayOptions()))],
                default => ['nullable', 'string', 'max:500'],
            };
        }

        if ($this->values['app.timezone'] ?? false) {
            $rules['values.sending.window_end'] = ['required', 'date_format:H:i', 'after:values.sending.window_start'];
        }

        $this->validate($rules);

        $old = app(ApplicationSettingsService::class)->all();
        app(ApplicationSettingsService::class)->update($this->values, auth()->id());

        app(AuditLogger::class)->log('settings.updated', \App\Models\ApplicationSetting::class, newValues: [
            'keys' => array_keys($this->values),
        ]);

        $this->dispatch('notify', type: 'success', message: 'Application settings saved.');
        app(ApplicationSettingsService::class)->flush();
    }

    public function render()
    {
        $grouped = collect(app(ApplicationSettingsService::class)->all())->groupBy('group');

        return view('livewire.settings.index', [
            'grouped' => $grouped,
            'weekdays' => ApplicationSettingsService::weekdayOptions(),
        ]);
    }
}
