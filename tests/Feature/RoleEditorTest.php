<?php

namespace Tests\Feature;

use App\Livewire\Roles\Index as RolesIndex;
use App\Models\User;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_retired_permissions_are_hidden_from_the_role_editor_and_removed_on_save(): void
    {
        $role = Role::findByName(RoleCatalogue::OUTREACH_MANAGER, 'web');

        $role->givePermissionTo([
            Permission::findOrCreate('organisations.view', 'web'),
            Permission::findOrCreate('organisations.manage', 'web'),
        ]);

        $component = Livewire::actingAs($this->admin())
            ->test(RolesIndex::class)
            ->call('edit', RoleCatalogue::OUTREACH_MANAGER)
            ->assertSet('showEditor', true)
            ->assertSee('1/1')
            ->assertSee('6/7');

        $this->assertNotContains('organisations.view', $component->get('permissions'));
        $this->assertNotContains('organisations.manage', $component->get('permissions'));
        $this->assertContains('dashboard.view', $component->get('permissions'));

        $component
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showEditor', false);

        $role->refresh();

        $this->assertFalse($role->hasPermissionTo('organisations.view'));
        $this->assertFalse($role->hasPermissionTo('organisations.manage'));
        $this->assertTrue($role->hasPermissionTo('dashboard.view'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.permissions_updated']);
    }

    public function test_unknown_permissions_submitted_by_a_stale_browser_are_ignored(): void
    {
        $role = Role::findByName(RoleCatalogue::OUTREACH_MANAGER, 'web');

        $role->givePermissionTo(Permission::findOrCreate('organisations.manage', 'web'));

        Livewire::actingAs($this->admin())
            ->test(RolesIndex::class)
            ->call('edit', RoleCatalogue::OUTREACH_MANAGER)
            ->set('permissions', ['dashboard.view', 'organisations.manage'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showEditor', false);

        $role->refresh();

        $this->assertTrue($role->hasPermissionTo('dashboard.view'));
        $this->assertFalse($role->hasPermissionTo('organisations.manage'));
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        return $admin;
    }
}
