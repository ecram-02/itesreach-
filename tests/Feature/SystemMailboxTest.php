<?php

namespace Tests\Feature;

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Settings\Index as SettingsIndex;
use App\Models\ApplicationSetting;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Support\Access\RoleCatalogue;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SystemMailboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_administrator_can_configure_the_system_mailbox(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        Livewire::actingAs($admin)
            ->test(SettingsIndex::class)
            ->set('values.mail_smtp_host', 'mail.itesmw.com')
            ->set('values.mail_smtp_port', '587')
            ->set('values.mail_smtp_encryption', 'tls')
            ->set('values.mail_system_email', 'info@itesmw.com')
            ->set('values.mail_system_name', 'ITES')
            ->set('values.mail_system_password', 'system-secret')
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(ApplicationSettingsService::class);

        $this->assertSame('info@itesmw.com', $settings->get('mail.system_email'));
        $this->assertSame('ITES', $settings->get('mail.system_name'));
        $this->assertSame('system-secret', $settings->secret('mail.system_password'));

        $raw = ApplicationSetting::query()->where('key', 'mail.system_password')->value('value');
        $this->assertNotSame('system-secret', $raw);
    }

    public function test_new_settings_are_visible_when_the_cached_records_are_stale(): void
    {
        Cache::put(ApplicationSettingsService::CACHE_KEY, [], now()->addDay());

        $settings = app(ApplicationSettingsService::class);

        $this->assertArrayHasKey('mail.system_email', $settings->all());
        $this->assertSame('', $settings->get('mail.system_email'));
    }

    public function test_password_resets_use_the_system_mailbox(): void
    {
        $this->configureSystemMail();

        $user = User::factory()->create(['is_active' => true]);

        Notification::fake();

        Livewire::test(ForgotPassword::class)
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasNoErrors();

        Notification::assertSentTo($user, ResetPasswordNotification::class);

        $this->assertSame('system', config('mail.default'));
        $this->assertSame('info@itesmw.com', config('mail.from.address'));
        $this->assertSame('info@itesmw.com', config('mail.mailers.system.username'));
    }

    public function test_password_resets_are_blocked_until_the_system_mailbox_is_configured(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        Notification::fake();

        Livewire::test(ForgotPassword::class)
            ->set('email', $user->email)
            ->call('sendResetLink')
            ->assertHasErrors('email');

        Notification::assertNothingSent();
    }

    private function configureSystemMail(): void
    {
        app(ApplicationSettingsService::class)->update([
            'mail.smtp_host' => 'mail.itesmw.com',
            'mail.smtp_port' => 587,
            'mail.smtp_encryption' => 'tls',
            'mail.imap_host' => 'mail.itesmw.com',
            'mail.imap_port' => 993,
            'mail.imap_encryption' => 'ssl',
            'mail.imap_folder' => 'INBOX',
            'mail.system_email' => 'info@itesmw.com',
            'mail.system_name' => 'ITES',
            'mail.system_password' => 'system-secret',
        ]);
    }
}
