<?php

namespace App\Livewire\Users;

use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Access\RoleCatalogue;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

#[Layout('components.layouts.app')]
#[Title('Users')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $role = '';

    public bool $showForm = false;

    public ?User $editing = null;

    public string $name = '';

    public string $email = '';

    public string $job_title = '';

    public string $phone = '';

    public string $timezone = 'Africa/Blantyre';

    public bool $is_active = true;

    public string $userRole = RoleCatalogue::OUTREACH_OFFICER;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role'], true)) {
            $this->resetPage();
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', User::class);
        $this->resetValidation();
        $this->editing = null;
        $this->reset('name', 'email', 'job_title', 'phone', 'password', 'password_confirmation');
        $this->timezone = 'Africa/Blantyre';
        $this->is_active = true;
        $this->userRole = RoleCatalogue::OUTREACH_OFFICER;
        $this->showForm = true;
    }

    public function openEdit(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->authorize('update', $user);

        $this->resetValidation();
        $this->editing = $user;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->job_title = (string) $user->job_title;
        $this->phone = (string) $user->phone;
        $this->timezone = $user->timezone ?: 'Africa/Blantyre';
        $this->is_active = $user->is_active;
        $this->userRole = $user->roleLabel();
        $this->password = '';
        $this->password_confirmation = '';
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editing = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize($this->editing ? 'update' : 'create', $this->editing ?? User::class);

        $passwordRule = $this->editing ? ['nullable', 'string', 'min:12', 'confirmed'] : ['required', 'string', 'min:12', 'confirmed'];

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($this->editing?->id)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'timezone' => ['required', 'string', \Illuminate\Validation\Rule::in(timezone_identifiers_list())],
            'is_active' => ['boolean'],
            'userRole' => ['required', 'string', \Illuminate\Validation\Rule::in(RoleCatalogue::names())],
            'password' => $passwordRule,
        ], [
            'password.confirmed' => 'The password confirmation does not match.',
        ]);

        $role = Role::findByName($validated['userRole'], 'web');

        if ($this->editing) {
            if ($this->editing->id === auth()->id() && ! $validated['is_active']) {
                $this->addError('is_active', 'You cannot deactivate your own account.');

                return;
            }

            $values = collect($validated)->except(['userRole', 'password'])->all();

            if (! empty($validated['password'])) {
                $values['password'] = Hash::make($validated['password']);
            }

            $old = $this->editing->only(array_keys($values));
            $this->editing->update($values);
            $this->editing->syncRoles([$role->name]);

            app(AuditLogger::class)->log('user.updated', $this->editing, $old, $this->editing->only(array_keys($old)));
            $message = 'User account updated.';
        } else {
            $user = User::query()->create([
                ...collect($validated)->except(['userRole', 'password'])->all(),
                'password' => Hash::make($validated['password']),
            ]);

            $user->assignRole($role);
            app(AuditLogger::class)->log('user.created', $user, newValues: $user->only(['name', 'email', 'job_title', 'is_active']) + ['role' => $role->name]);
            $message = 'User account created. Share the password through a secure channel.';
        }

        $this->showForm = false;
        $this->editing = null;
        $this->dispatch('notify', type: 'success', message: $message);
    }

    public function toggleActive(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->authorize('update', $user);

        if ($user->id === auth()->id()) {
            $this->dispatch('notify', type: 'warning', message: 'You cannot deactivate your own account.');

            return;
        }

        $user->update(['is_active' => ! $user->is_active]);
        app(AuditLogger::class)->log('user.status_changed', $user, newValues: ['is_active' => $user->is_active]);
        $this->dispatch('notify', type: 'success', message: $user->is_active ? 'User activated.' : 'User deactivated.');
    }

    public function delete(int $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->authorize('delete', $user);

        app(AuditLogger::class)->log('user.deleted', $user, $user->only(['name', 'email']));
        $user->delete();

        $this->dispatch('notify', type: 'success', message: 'User account deleted.');
    }

    public function render()
    {
        $users = User::query()
            ->with('roles')
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('job_title', 'like', $term));
            })
            ->when($this->role !== '', fn ($query) => $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', $this->role)))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.users.index', [
            'users' => $users,
            'roles' => RoleCatalogue::names(),
        ]);
    }
}
