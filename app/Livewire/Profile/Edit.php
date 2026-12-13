<?php

namespace App\Livewire\Profile;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('My profile')]
class Edit extends Component
{
    public string $name = '';

    public string $display_name = '';

    public string $email = '';

    public string $job_title = '';

    public string $phone = '';

    public string $timezone = 'Africa/Blantyre';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = auth()->user();

        $this->fill([
            'name' => $user->name,
            'display_name' => $user->displayName(),
            'email' => $user->email,
            'job_title' => (string) $user->job_title,
            'phone' => (string) $user->phone,
            'timezone' => $user->timezone ?: 'Africa/Blantyre',
        ]);
    }

    public function updateProfile(): void
    {
        $user = auth()->user();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'display_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'timezone' => ['required', 'string', Rule::in(timezone_identifiers_list())],
        ]);

        $old = $user->only(['name', 'display_name', 'email', 'job_title', 'phone', 'timezone']);
        $user->update($validated);

        app(AuditLogger::class)->log('profile.updated', $user, $old, $user->only(array_keys($old)));

        $this->dispatch('notify', type: 'success', message: 'Your profile details have been saved.');
    }

    public function updatePassword(): void
    {
        $validated = $this->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()],
        ]);

        $user = auth()->user();
        $user->forceFill(['password' => Hash::make($validated['password'])])->save();

        $this->reset('current_password', 'password', 'password_confirmation');

        app(AuditLogger::class)->log('profile.password_changed', $user);

        $this->dispatch('notify', type: 'success', message: 'Your password has been changed.');
    }

    public function render()
    {
        return view('livewire.profile.edit', [
            'timezones' => timezone_identifiers_list(),
        ]);
    }
}
