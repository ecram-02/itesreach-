<?php

namespace App\Livewire\Auth;

use App\Services\SystemMailConfigurator;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.auth')]
#[Title('Reset your password')]
class ForgotPassword extends Component
{
    public string $email = '';

    public bool $sent = false;

    public function sendResetLink(SystemMailConfigurator $systemMail): void
    {
        $this->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        if (! $systemMail->apply()) {
            $this->addError('email', 'Password reset email is not configured yet. Contact an administrator.');

            return;
        }

        $key = Str::transliterate(Str::lower($this->email).'|'.request()->ip());

        if (RateLimiter::tooManyAttempts($key, 3)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Too many reset requests. Please try again in {$seconds} seconds.",
            ]);
        }

        RateLimiter::hit($key, 300);

        Password::sendResetLink(['email' => strtolower($this->email)]);

        $this->sent = true;
        $this->dispatch('notify', type: 'success', message: 'If the address is registered, a reset link is on its way.');
    }

    public function render()
    {
        return view('livewire.auth.forgot-password');
    }
}
