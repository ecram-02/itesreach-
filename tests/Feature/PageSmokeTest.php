<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Contact;
use App\Models\EmailAccount;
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
            $this->actingAs($admin)
                ->get(route($route))
                ->assertOk()
                ->assertSee('aria-label="Breadcrumb"', false);
        }
    }

    public function test_detail_and_form_pages_show_breadcrumb_navigation(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        $account = EmailAccount::query()->create([
            'user_id' => $admin->id,
            'name' => 'Breadcrumb mailbox',
            'email' => 'breadcrumb@example.test',
            'from_name' => 'Breadcrumb Test',
            'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'breadcrumb@example.test',
            'smtp_password' => 'secret',
            'imap_host' => 'imap.example.test',
            'imap_username' => 'breadcrumb@example.test',
            'imap_password' => 'secret',
            'is_active' => true,
            'is_default' => true,
        ]);

        $campaign = Campaign::query()->create([
            'name' => 'Breadcrumb campaign',
            'email_account_id' => $account->id,
            'owner_id' => $admin->id,
            'subject' => 'Breadcrumb navigation',
            'status' => Campaign::STATUS_DRAFT,
            'follow_up_enabled' => false,
            'sending_window_start' => '08:00',
            'sending_window_end' => '17:00',
            'timezone' => 'Africa/Blantyre',
        ]);

        $contact = Contact::query()->create([
            'first_name' => 'Breadcrumb',
            'last_name' => 'Contact',
            'email' => 'breadcrumb.contact@example.test',
            'assigned_officer_id' => $admin->id,
        ]);

        foreach ([
            route('campaigns.show', $campaign),
            route('campaigns.edit', $campaign),
            route('contacts.show', $contact),
            route('contacts.edit', $contact),
        ] as $url) {
            $this->actingAs($admin)
                ->get($url)
                ->assertOk()
                ->assertSee('aria-label="Breadcrumb"', false);
        }
    }
}
