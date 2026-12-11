<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.auth')]
#[Title('Reset your password')]
class ForgotPassword extends Component
{
    public string $email = '';

    public bool $sent = false;

    public function sendResetLink(): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        Password::sendResetLink(['email' => strtolower($this->email)]);

        $this->sent = true;
        $this->dispatch('notify', type: 'success', message: 'If the address is registered, a reset link is on its way.');
    }

    public function render()
    {
        return view('livewire.auth.forgot-password');
    }
}
