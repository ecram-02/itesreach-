<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
