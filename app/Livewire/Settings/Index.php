<?php

namespace App\Livewire\Settings;

use App\Models\ApplicationSetting;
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
            $this->values[$this->fieldKey($key)] = $setting['type'] === 'password' ? '' : $setting['value'];
        }
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('settings.manage'), 403);

        $definitions = ApplicationSettingsService::definitions();

        $rules = [];

        foreach ($definitions as $key => $definition) {
            $label = 'values.'.$this->fieldKey($key);

            if (str_starts_with($key, 'mail.')) {
                $rules[$label] = match (true) {
                    $key === 'mail.system_email' => ['nullable', 'email', 'max:190'],
                    str_ends_with($key, 'port') => ['required', 'integer', 'min:1', 'max:65535'],
                    str_ends_with($key, 'encryption') => ['required', 'string', Rule::in(['tls', 'ssl', 'none'])],
                    str_ends_with($key, 'password') => ['nullable', 'string', 'max:500'],
                    default => ['nullable', 'string', 'max:190'],
                };

                continue;
            }

            if ($key === 'users.invite_expiry_minutes') {
                $rules[$label] = ['required', 'integer', 'min:15', 'max:10080'];

                continue;
            }

            $rules[$label] = match ($definition['type']) {
                'boolean' => ['boolean'],
                'integer' => ['required', 'integer', 'min:0', 'max:1000000'],
                'time' => ['required', 'date_format:H:i'],
                'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
                'select' => ['required', 'string', Rule::in(array_keys(ApplicationSettingsService::weekdayOptions()))],
                default => ['nullable', 'string', 'max:500'],
            };
        }

        if ($this->values[$this->fieldKey('app.timezone')] ?? false) {
            $start = 'values.'.$this->fieldKey('sending.window_start');
            $rules['values.'.$this->fieldKey('sending.window_end')] = ['required', 'date_format:H:i', 'after:'.$start];
        }

        $this->validate($rules);

        $systemEmail = trim((string) ($this->values[$this->fieldKey('mail.system_email')] ?? ''));
        $systemPassword = (string) ($this->values[$this->fieldKey('mail.system_password')] ?? '');

        if ($systemEmail !== '' && blank($systemPassword) && blank(app(ApplicationSettingsService::class)->secret('mail.system_password'))) {
            $this->addError('values.'.$this->fieldKey('mail.system_password'), 'Enter the password or app password for the system mailbox.');

            return;
        }

        $values = [];

        foreach ($definitions as $key => $definition) {
            $formKey = $this->fieldKey($key);

            if (! array_key_exists($formKey, $this->values)) {
                continue;
            }

            if (($definition['type'] ?? null) === 'password' && blank($this->values[$formKey])) {
                continue;
            }

            $values[$key] = $this->values[$formKey];
        }

        $old = app(ApplicationSettingsService::class)->all();
        app(ApplicationSettingsService::class)->update($values, auth()->id());

        foreach ($definitions as $key => $definition) {
            if (($definition['type'] ?? null) === 'password') {
                $this->values[$this->fieldKey($key)] = '';
            }
        }

        app(AuditLogger::class)->log('settings.updated', ApplicationSetting::class, newValues: [
            'keys' => array_keys($this->values),
        ]);

        $this->dispatch('notify', type: 'success', message: 'Application settings saved.');
        app(ApplicationSettingsService::class)->flush();
    }

    public function render()
    {
        $all = app(ApplicationSettingsService::class)->all();

        foreach ($all as $key => $setting) {
            if ($setting['type'] === 'password') {
                $all[$key]['configured'] = (bool) ($setting['has_secret'] ?? false);
                $all[$key]['value'] = '';
            }
        }

        $grouped = collect($all)->groupBy('group', true);

        return view('livewire.settings.index', [
            'grouped' => $grouped,
            'weekdays' => ApplicationSettingsService::weekdayOptions(),
        ]);
    }

    private function fieldKey(string $key): string
    {
        return str_replace('.', '_', $key);
    }
}
