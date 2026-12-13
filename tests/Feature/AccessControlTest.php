<?php

namespace Tests\Feature;

use App\Livewire\Auth\ForgotPassword;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_outreach_officer_cannot_reach_administration_pages_but_can_manage_own_sending_identity(): void
    {
        $officer = User::factory()->create(['is_active' => true]);
        $officer->assignRole(RoleCatalogue::OUTREACH_OFFICER);

        $this->actingAs($officer)->get('/campaigns')->assertOk();
        $this->actingAs($officer)->get('/campaigns/create')->assertOk();
        $this->actingAs($officer)->get('/email-accounts')->assertOk();

        foreach (['/users', '/roles', '/settings', '/audit-log'] as $path) {
            $this->actingAs($officer)->get($path)->assertForbidden();
        }
    }

    public function test_report_viewer_can_view_reports_but_not_manage_contacts(): void
    {
        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->assignRole(RoleCatalogue::REPORT_VIEWER);

        $this->actingAs($viewer)->get('/reports')->assertOk();
        $this->actingAs($viewer)->get('/analytics')->assertOk();
        $this->actingAs($viewer)->get('/contacts')->assertOk();
        $this->actingAs($viewer)->get('/contacts/create')->assertForbidden();
        $this->actingAs($viewer)->get('/campaigns/create')->assertForbidden();
    }

    public function test_system_administrator_can_reach_administration_pages(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        foreach (['/users', '/roles', '/settings', '/audit-log', '/email-accounts'] as $path) {
            $this->actingAs($admin)->get($path)->assertOk();
        }
    }

    public function test_web_responses_carry_hardening_headers(): void
    {
        $response = $this->get('/login');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
    }

    public function test_password_reset_requests_are_rate_limited(): void
    {
        app(ApplicationSettingsService::class)->update([
            'mail.smtp_host' => 'mail.itesmw.com',
            'mail.smtp_port' => 587,
            'mail.smtp_encryption' => 'tls',
            'mail.system_email' => 'info@itesmw.com',
            'mail.system_password' => 'system-secret',
        ]);

        $email = 'rate-limit-'.Str::lower(Str::random(10)).'@example.test';

        $component = Livewire::test(ForgotPassword::class)->set('email', $email);

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $component->call('sendResetLink')->assertHasNoErrors();
        }

        $component->call('sendResetLink')->assertHasErrors('email');
    }

    public function test_inactive_user_is_signed_out_and_redirected(): void
    {
        $inactive = User::factory()->create(['is_active' => false]);
        $inactive->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        $this->actingAs($inactive)
            ->get('/dashboard')
            ->assertRedirect('/login');

        $this->assertGuest();
    }
}
