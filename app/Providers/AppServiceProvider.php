<?php

namespace App\Providers;

use App\Services\ApplicationSettingsService;
use App\Support\MailThreading;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\Mime\Email;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        ResetPassword::toMailUsing(function ($notifiable, string $token): MailMessage {
            $settings = app(ApplicationSettingsService::class);
            $companyName = trim((string) $settings->get('app.company_name', 'ITES')) ?: 'ITES';
            $supportEmail = trim((string) $settings->get('app.support_email', '')) ?: null;
            $broker = config('auth.defaults.passwords', 'users');
            $expiresInMinutes = (int) config("auth.passwords.{$broker}.expire", 60);

            return (new MailMessage)
                ->subject('Reset your '.config('app.name').' password')
                ->view(['html' => 'emails.reset-password', 'text' => 'emails.reset-password-text'], [
                    'user' => $notifiable,
                    'url' => route('password.reset', [
                        'token' => $token,
                        'email' => $notifiable->getEmailForPasswordReset(),
                    ]),
                    'expiresInMinutes' => $expiresInMinutes,
                    'companyName' => $companyName,
                    'supportEmail' => $supportEmail,
                ])
                ->withSymfonyMessage(fn (Email $message) => MailThreading::apply($message));
        });
    }
}
