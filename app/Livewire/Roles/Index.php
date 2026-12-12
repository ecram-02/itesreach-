<?php

namespace App\Livewire\Roles;

use App\Services\AuditLogger;
use App\Support\Access\PermissionCatalogue;
use App\Support\Access\RoleCatalogue;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

#[Layout('components.layouts.app')]
#[Title('Roles & permissions')]
class Index extends Component
{
    public string $selected = RoleCatalogue::OUTREACH_MANAGER;

    /** @var array<int, string> */
    public array $permissions = [];

    public bool $showEditor = false;

    public function mount(): void
    {
        abort_unless(auth()->user()->can('roles.manage'), 403);
        $this->loadPermissions($this->selected);
    }

    public function edit(string $roleName): void
    {
        abort_unless(auth()->user()->can('roles.manage'), 403);

        if (! in_array($roleName, RoleCatalogue::names(), true)) {
            abort(404);
        }

        $this->selected = $roleName;
        $this->loadPermissions($roleName);
        $this->showEditor = true;
    }

    public function closeEditor(): void
    {
        $this->showEditor = false;
        $this->resetValidation();
    }

    public function toggleGroup(string $group, bool $state): void
    {
        $groupPermissions = array_keys(PermissionCatalogue::groups()[$group] ?? []);

        if ($state) {
            $this->permissions = array_values(array_unique([...$this->permissions, ...$groupPermissions]));
        } else {
            $this->permissions = array_values(array_diff($this->permissions, $groupPermissions));
        }
    }

    public function save(): void
    {
        abort_unless(auth()->user()->can('roles.manage'), 403);

        $this->permissions = array_values(array_intersect(
            $this->permissions,
            array_keys(PermissionCatalogue::all()),
        ));

        $validated = $this->validate([
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_keys(PermissionCatalogue::all()))],
        ]);

        if ($this->selected === RoleCatalogue::SYSTEM_ADMINISTRATOR) {
            $this->dispatch('notify', type: 'warning', message: 'The System Administrator role always has every permission and cannot be restricted.');

            return;
        }

        $role = Role::findByName($this->selected, 'web');
        $old = $role->permissions->pluck('name')->all();

        foreach ($validated['permissions'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $role->syncPermissions($validated['permissions']);

        app(AuditLogger::class)->log('role.permissions_updated', $role, ['permissions' => $old], ['permissions' => $validated['permissions']]);
        $this->showEditor = false;
        $this->dispatch('notify', type: 'success', message: 'Permissions updated for '.$this->selected.'.');
    }

    private function loadPermissions(string $roleName): void
    {
        $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

        $this->permissions = $role
            ? $role->permissions
                ->pluck('name')
                ->filter(fn (string $name): bool => array_key_exists($name, PermissionCatalogue::all()))
                ->sort()
                ->values()
                ->all()
            : RoleCatalogue::permissions()[$roleName] ?? [];
    }

    public function render()
    {
        $roles = collect(RoleCatalogue::names())->map(function (string $name) {
            $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();

            return (object) [
                'name' => $name,
                'description' => RoleCatalogue::descriptions()[$name] ?? null,
                'users' => $role?->users()->count() ?? 0,
                'permissions' => $role?->permissions()->count() ?? 0,
                'locked' => $name === RoleCatalogue::SYSTEM_ADMINISTRATOR,
            ];
        });

        return view('livewire.roles.index', [
            'roles' => $roles,
            'groups' => PermissionCatalogue::groups(),
            'totalPermissions' => count(PermissionCatalogue::all()),
        ]);
    }
}
