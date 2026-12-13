<div>
    <x-page-header
        eyebrow="Administration"
        title="Application settings"
        description="Control sending limits, automation switches, reporting periods and compliance wording. Changes apply to future scheduled activity only."
    >
        <x-slot:actions>
            @can('settings.manage')
                <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="save" class="inline">
                        <x-icon name="check" :size="14" />
                        Save settings
                    </span>
                    <span wire:loading wire:target="save" class="inline">
                        <span class="spinner" style="border-color: rgba(255,255,255,.45); border-top-color:#fff;"></span>
                        Saving…
                    </span>
                </button>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <div class="alert alert-info" style="margin-bottom: 18px;">
        <x-icon name="shield" :size="15" />
        <div>
            <strong>Automation safety.</strong>
            Turning automation off stops automatic repeat email dispatch and mailbox synchronisation. Manual sends and report generation remain available.
        </div>
    </div>

    <form wire:submit="save">
        <div class="grid-two">
            @foreach ($grouped as $group => $settings)
                <x-panel :title="$group" :description="match($group) {
                    'Application' => 'Identity, locale and default contact preferences.',
                    'Access' => 'Colleague invitations and password setup links.',
                    'Automation' => 'Master switches for mailbox sync and repeat email dispatch.',
                    'Sending' => 'Global rate limits and permitted sending hours.',
                    'Mail server' => 'The mail server is configured once here. Each colleague then connects their own mailbox; campaigns are always sent from that person’s own address. The webmail address is where they create an app password.',
                    'System email' => 'One mailbox for invitations, password resets and other system messages. It is never available to colleagues as a campaign sender.',
                    'Repeat emails' => 'Caps that apply across every campaign.',
                    'Reporting' => 'When daily and weekly reports are generated.',
                    'Compliance' => 'Wording used in outreach footers.',
                    default => null,
                }">
                    <div class="form-grid" style="grid-template-columns: minmax(0, 1fr);">
                        @foreach ($settings as $key => $setting)
                            @if ($setting['type'] === 'boolean')
                                <label class="form-check">
                                    <input type="checkbox" wire:model="values.{{ str_replace('.', '_', $key) }}">
                                    <span class="form-check-copy">
                                        <strong>{{ $setting['label'] }}</strong>
                                        @if ($setting['description'])
                                            <small>{{ $setting['description'] }}</small>
                                        @endif
                                    </span>
                                </label>
                            @else
                                <x-field :label="$setting['label']" :name="'values.'.str_replace('.', '_', $key)" :hint="$setting['description']">
                                    @if ($setting['type'] === 'integer')
                                        <input type="number" min="0" class="form-control" wire:model="values.{{ str_replace('.', '_', $key) }}">
                                    @elseif ($setting['type'] === 'time')
                                        <input type="time" class="form-control" wire:model="values.{{ str_replace('.', '_', $key) }}">
                                    @elseif ($setting['type'] === 'password')
                                        <input type="password" class="form-control" wire:model="values.{{ str_replace('.', '_', $key) }}" autocomplete="new-password" placeholder="{{ ($setting['configured'] ?? false) ? 'Configured — leave blank to keep' : 'Not configured' }}">
                                    @elseif ($setting['type'] === 'timezone')
                                        <select class="form-select" wire:model="values.{{ str_replace('.', '_', $key) }}">
                                            @foreach (timezone_identifiers_list() as $zone)
                                                <option value="{{ $zone }}">{{ $zone }}</option>
                                            @endforeach
                                        </select>
                                    @elseif ($setting['type'] === 'select')
                                        <select class="form-select" wire:model="values.{{ str_replace('.', '_', $key) }}">
                                            @foreach ($weekdays as $value => $label)
                                                <option value="{{ $value }}">{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @elseif ($setting['type'] === 'text')
                                        <textarea rows="3" class="form-textarea" wire:model="values.{{ str_replace('.', '_', $key) }}"></textarea>
                                    @else
                                        <input type="text" class="form-control" wire:model="values.{{ str_replace('.', '_', $key) }}">
                                    @endif
                                </x-field>
                            @endif
                        @endforeach
                    </div>
                </x-panel>
            @endforeach
        </div>

        @can('settings.manage')
            <div class="form-actions" style="margin-top: 18px;">
                <span class="muted-small">Settings are cached and applied immediately after saving.</span>
                <button type="submit" class="button button-primary">
                    <x-icon name="check" :size="14" />
                    Save settings
                </button>
            </div>
        @endcan
    </form>
</div>
