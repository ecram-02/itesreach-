<?php

namespace App\Livewire\Users;

use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Services\AuditLogger;
use App\Services\SystemMailConfigurator;
use App\Services\UserInviter;
use App\Support\Access\RoleCatalogue;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

    public string $display_name = '';

    public string $email = '';

    public string $job_title = '';

    public string $phone = '';

    public string $timezone = 'Africa/Blantyre';

    public bool $is_active = true;

    public string $userRole = RoleCatalogue::OUTREACH_OFFICER;

    public string $password = '';

    public string $password_confirmation = '';

    public bool $showInvite = false;

    public string $inviteEmails = '';

    public string $inviteRole = RoleCatalogue::OUTREACH_OFFICER;

    public int $inviteExpiry = 120;

    /** @var array{sent: array<int, array{email: string, existing: bool}>, failed: array<int, array{email: string, reason: string}>} */
    public array $inviteResults = [];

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

    public function updatedName(mixed $value): void
    {
        if (trim($this->display_name) === '') {
            $this->display_name = (string) $value;
        }
    }

    public function openCreate(): void
    {
        $this->authorize('create', User::class);
        $this->resetValidation();
        $this->editing = null;
        $this->reset('name', 'display_name', 'email', 'job_title', 'phone', 'password', 'password_confirmation');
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
        $this->display_name = $user->displayName();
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

    public function openInvite(): void
    {
        $this->authorize('create', User::class);

        $this->resetValidation();
        $this->inviteEmails = '';
        $this->inviteRole = RoleCatalogue::OUTREACH_OFFICER;
        $this->inviteExpiry = max(15, min(10080, app(ApplicationSettingsService::class)->integer('users.invite_expiry_minutes', 120)));
        $this->inviteResults = [];
        $this->showInvite = true;
    }

    public function closeInvite(): void
    {
        $this->showInvite = false;
        $this->inviteResults = [];
        $this->resetValidation();
    }

    public function sendInvites(UserInviter $inviter, SystemMailConfigurator $systemMail): void
    {
        $this->authorize('create', User::class);

        if (! $systemMail->configured()) {
            $this->addError('inviteEmails', 'Configure the system sender under Settings > System email before inviting colleagues.');

            return;
        }

        $this->validate([
            'inviteEmails' => ['required', 'string', 'max:5000'],
            'inviteRole' => ['required', 'string', Rule::in(RoleCatalogue::names())],
            'inviteExpiry' => ['required', 'integer', 'min:15', 'max:10080'],
        ], [
            'inviteEmails.required' => 'Paste at least one email address.',
            'inviteExpiry.min' => 'The link must stay valid for at least 15 minutes.',
            'inviteExpiry.max' => 'The link cannot stay valid for more than 10080 minutes (7 days).',
        ]);

        $emails = collect(preg_split('/[\s,;]+/', $this->inviteEmails) ?: [])
            ->map(fn (string $email): string => Str::lower(trim($email)))
            ->filter()
            ->unique()
            ->values();

        if ($emails->isEmpty()) {
            $this->addError('inviteEmails', 'Paste at least one email address.');

            return;
        }

        if ($emails->count() > 25) {
            $this->addError('inviteEmails', 'Invite up to 25 colleagues at a time.');

            return;
        }

        $invalid = $emails->filter(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) === false);

        if ($invalid->isNotEmpty()) {
            $this->addError('inviteEmails', 'Check these addresses: '.$invalid->take(5)->implode(', ').($invalid->count() > 5 ? '…' : ''));

            return;
        }

        $results = $inviter->invite($emails->all(), $this->inviteRole, $this->inviteExpiry, auth()->user());
        $sent = count($results['sent']);
        $failed = count($results['failed']);

        $this->inviteResults = $results;

        if ($failed === 0) {
            $this->showInvite = false;
            $this->inviteEmails = '';
            $this->dispatch('notify', type: 'success', message: $sent === 1
                ? "Invitation sent. The link expires in {$this->inviteExpiry} minutes."
                : "{$sent} invitations sent. Each link expires in {$this->inviteExpiry} minutes.");

            return;
        }

        $this->dispatch('notify', type: 'warning', message: $sent === 0
            ? 'No invitations were sent. Review the addresses and try again.'
            : "{$sent} sent, {$failed} not sent. Review the details in the dialog.");
    }

    public function save(): void
    {
        $this->authorize($this->editing ? 'update' : 'create', $this->editing ?? User::class);

        $passwordRule = $this->editing ? ['nullable', 'string', 'min:12', 'confirmed'] : ['required', 'string', 'min:12', 'confirmed'];

        if (trim($this->display_name) === '') {
            $this->display_name = $this->name;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'display_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($this->editing?->id)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
            'is_active' => ['boolean'],
            'userRole' => ['required', 'string', Rule::in(RoleCatalogue::names())],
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
            app(AuditLogger::class)->log('user.created', $user, newValues: $user->only(['name', 'display_name', 'email', 'job_title', 'is_active']) + ['role' => $role->name]);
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
            ->with(['roles', 'latestInvitation'])
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('display_name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('job_title', 'like', $term));
            })
            ->when($this->role !== '', fn ($query) => $query->whereHas('roles', fn ($roleQuery) => $roleQuery->where('name', $this->role)))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.users.index', [
            'users' => $users,
            'roles' => RoleCatalogue::names(),
            'systemMailReady' => app(SystemMailConfigurator::class)->configured(),
        ]);
    }
}
