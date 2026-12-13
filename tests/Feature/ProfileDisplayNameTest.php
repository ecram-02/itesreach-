<?php

namespace Tests\Feature;

use App\Livewire\Profile\Edit as ProfileEdit;
use App\Models\EmailAccount;
use App\Models\User;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProfileDisplayNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_display_name_is_saved_and_updates_the_users_sending_identity(): void
    {
        $user = User::factory()->create([
            'name' => 'Full Legal Name',
            'display_name' => 'Old Public Name',
            'is_active' => true,
        ]);
        $user->assignRole(RoleCatalogue::OUTREACH_OFFICER);

        $account = EmailAccount::query()->create([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => 'officer@itesmw.com',
            'from_name' => 'Old Public Name',
            'smtp_host' => 'mail.ites.mw',
            'smtp_username' => 'officer@itesmw.com',
            'smtp_password' => 'secret',
            'imap_host' => 'mail.ites.mw',
            'imap_username' => 'officer@itesmw.com',
            'imap_password' => 'secret',
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(ProfileEdit::class)
            ->assertSet('name', 'Full Legal Name')
            ->assertSet('display_name', 'Old Public Name')
            ->set('display_name', 'New Public Name')
            ->call('updateProfile')
            ->assertHasNoErrors();

        $this->assertSame('New Public Name', $user->fresh()->display_name);
        $this->assertSame('New Public Name', $account->fresh()->from_name);
    }

    public function test_display_name_is_required(): void
    {
        $user = User::factory()->create([
            'display_name' => 'Public Name',
            'is_active' => true,
        ]);
        $user->assignRole(RoleCatalogue::OUTREACH_OFFICER);

        Livewire::actingAs($user)
            ->test(ProfileEdit::class)
            ->set('display_name', '')
            ->call('updateProfile')
            ->assertHasErrors('display_name');
    }
}
