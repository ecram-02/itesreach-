<div>
    <x-page-header
        eyebrow="Administration"
        title="Roles & permissions"
        description="Grant the minimum access each team needs. Changes take effect on the next request for signed-in users. The System Administrator role always retains full access."
    />

    <div class="stat-grid stat-grid-compact" style="margin-bottom: 16px;">
        @foreach ($roles as $role)
            <x-panel wire:key="role-summary-{{ $role->name }}" class="role-summary">
                <div class="inline" style="justify-content: space-between; width: 100%; align-items: flex-start;">
                    <div style="min-width: 0;">
                        <strong style="font-size: 12.5px; color: var(--ink);">{{ $role->name }}</strong>
                        @if ($role->locked)
                            <span class="badge badge-navy" style="margin-left: 5px;">Full access</span>
                        @endif
                        <p class="muted-small" style="margin: 4px 0 0;">{{ $role->description }}</p>
                    </div>
                </div>
                <div class="role-summary-footer">
                    <span class="muted-small"><strong style="color: var(--ink);">{{ $role->users }}</strong> {{ Str::plural('user', $role->users) }}</span>
                    <span class="muted-small"><strong style="color: var(--ink);">{{ $role->locked ? $totalPermissions : $role->permissions }}</strong> / {{ $totalPermissions }} permissions</span>
                    @unless ($role->locked)
                        <button type="button" class="button button-secondary button-small" wire:click="edit('{{ $role->name }}')">
                            <x-icon name="edit" :size="13" />
                            Edit
                        </button>
                    @endunless
                </div>
            </x-panel>
        @endforeach
    </div>

    <x-panel title="Permission reference" description="The complete permission catalogue. Roles are editable above; permissions map directly to navigation and actions." flush>
        <div class="table-wrap">
            <table class="data-table" data-no-normalize>
                <thead>
                    <tr><th>Group</th><th>Permissions</th></tr>
                </thead>
                <tbody>
                    @foreach ($groups as $group => $groupPermissionList)
                        <tr>
                            <td style="vertical-align: top; white-space: nowrap;"><span class="cell-title">{{ $group }}</span></td>
                            <td class="mobile-show">
                                <span class="mobile-label">Permissions</span>
                                <div class="permission-tags">
                                    @foreach ($groupPermissionList as $key => $label)
                                        <span class="badge" title="{{ $key }}">{{ $label }}</span>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-panel>

    <x-modal :show="$showEditor" close="closeEditor" :title="'Edit '.$selected" description="Toggle the permissions this role should have. Changes are audited." size="wide">
        @php $locked = $selected === \App\Support\Access\RoleCatalogue::SYSTEM_ADMINISTRATOR; @endphp

        @if ($locked)
            <div class="alert alert-info">
                <x-icon name="shield" :size="15" />
                <div>The System Administrator role holds every permission by design and cannot be restricted. Create a different role for limited access.</div>
            </div>
        @else
            <div class="stack" style="gap: 14px;">
                @foreach ($groups as $group => $groupPermissions)
                    @php
                        $groupKeys = array_keys($groupPermissions);
                        $checkedCount = count(array_intersect($groupKeys, $permissions));
                    @endphp
                    <div class="permission-group" wire:key="group-{{ Str::slug($group) }}">
                        <div class="inline" style="justify-content: space-between; width: 100%;">
                            <strong style="font-size: 11.5px; color: var(--ink);">{{ $group }}</strong>
                            <div class="inline" style="gap: 6px;">
                                <span class="muted-small">{{ $checkedCount }}/{{ count($groupKeys) }}</span>
                                @if ($checkedCount === count($groupKeys))
                                    <button type="button" class="link-button" wire:click="toggleGroup('{{ $group }}', false)">Clear all</button>
                                @else
                                    <button type="button" class="link-button" wire:click="toggleGroup('{{ $group }}', true)">Select all</button>
                                @endif
                            </div>
                        </div>
                        <div class="permission-grid">
                            @foreach ($groupPermissions as $key => $label)
                                <label class="form-check form-check-compact">
                                    <input type="checkbox" value="{{ $key }}" wire:model="permissions">
                                    <span class="form-check-copy">
                                        <strong>{{ $label }}</strong>
                                        <small>{{ $key }}</small>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
            @error('permissions.*') <p class="field-error">{{ $message }}</p> @enderror
        @endif

        <x-slot:footer>
            <button type="button" class="button button-secondary" wire:click="closeEditor">Cancel</button>
            @unless ($locked)
                <button type="button" class="button button-primary" wire:click="save" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="save" class="inline"><x-icon name="check" :size="14" /> Save permissions</span>
                    <span wire:loading wire:target="save" class="inline"><span class="spinner" style="border-color:rgba(255,255,255,.45);border-top-color:#fff;"></span> Saving…</span>
                </button>
            @endunless
        </x-slot:footer>
    </x-modal>
</div>
