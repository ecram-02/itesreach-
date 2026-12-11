<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PageSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_administrator_can_open_every_main_page(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        foreach ([
            'dashboard',
            'campaigns.index',
            'campaigns.create',
            'contacts.index',
            'contacts.create',
            'templates.index',
            'follow-ups.index',
            'responses.index',
            'suppressions.index',
            'reports.index',
            'analytics.index',
            'email-accounts.index',
            'users.index',
            'roles.index',
            'settings.index',
            'audit.index',
            'profile.edit',
        ] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
    }
}
