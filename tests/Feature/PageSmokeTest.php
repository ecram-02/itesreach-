<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\User;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

    public function test_campaign_urls_use_slugs_and_legacy_ids_redirect(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        $account = EmailAccount::query()->create([
            'user_id' => $admin->id,
            'name' => 'Slug mailbox',
            'email' => 'slug@example.test',
            'from_name' => 'Slug Test',
            'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'slug@example.test',
            'smtp_password' => 'secret',
            'imap_host' => 'imap.example.test',
            'imap_username' => 'slug@example.test',
            'imap_password' => 'secret',
            'is_active' => true,
            'is_default' => true,
        ]);

        $create = fn (string $name) => Campaign::query()->create([
            'name' => $name,
            'email_account_id' => $account->id,
            'owner_id' => $admin->id,
            'subject' => 'Slug routing',
            'status' => Campaign::STATUS_DRAFT,
            'follow_up_enabled' => false,
            'sending_window_start' => '08:00',
            'sending_window_end' => '17:00',
            'timezone' => 'Africa/Blantyre',
        ]);

        $campaign = $create('School Management System – Test 01');
        $duplicate = $create('School Management System – Test 01');
        $numeric = $create('2026');
        $reserved = $create('Create');

        $this->assertSame('school-management-system-test-01', $campaign->slug);
        $this->assertSame('school-management-system-test-01-2', $duplicate->slug);
        $this->assertSame('campaign-2026', $numeric->slug);
        $this->assertSame('create-campaign', $reserved->slug);

        $this->actingAs($admin)
            ->get('/campaigns/'.$campaign->id)
            ->assertRedirect(route('campaigns.show', $campaign));

        $this->actingAs($admin)
            ->get('/campaigns/'.$campaign->id.'/edit')
            ->assertRedirect(route('campaigns.edit', $campaign));

        $this->actingAs($admin)
            ->get(route('campaigns.show', $campaign))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('campaigns.show', $numeric))
            ->assertOk();
    }

    public function test_campaign_audience_shows_four_recipients_per_page(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        $account = EmailAccount::query()->create([
            'user_id' => $admin->id,
            'name' => 'Audience mailbox',
            'email' => 'audience@example.test',
            'from_name' => 'Audience Test',
            'smtp_host' => 'smtp.example.test',
            'smtp_username' => 'audience@example.test',
            'smtp_password' => 'secret',
            'imap_host' => 'imap.example.test',
            'imap_username' => 'audience@example.test',
            'imap_password' => 'secret',
            'is_active' => true,
            'is_default' => true,
        ]);

        $campaign = Campaign::query()->create([
            'name' => 'Audience pagination campaign',
            'email_account_id' => $account->id,
            'owner_id' => $admin->id,
            'subject' => 'Audience pagination',
            'status' => Campaign::STATUS_ACTIVE,
            'follow_up_enabled' => false,
            'sending_window_start' => '08:00',
            'sending_window_end' => '17:00',
            'timezone' => 'Africa/Blantyre',
        ]);

        foreach (range(1, 7) as $index) {
            $contact = Contact::query()->create([
                'first_name' => 'Recipient',
                'last_name' => (string) $index,
                'email' => 'recipient'.$index.'@example.test',
                'assigned_officer_id' => $admin->id,
            ]);

            CampaignContact::query()->create([
                'campaign_id' => $campaign->id,
                'contact_id' => $contact->id,
                'assigned_officer_id' => $admin->id,
                'status' => CampaignContact::STATUS_PENDING,
            ]);
        }

        $this->actingAs($admin);

        Livewire::test(\App\Livewire\Campaigns\Show::class, ['campaign' => $campaign])
            ->assertViewHas('recipients', fn ($recipients) => $recipients->perPage() === 4
                && $recipients->count() === 4
                && $recipients->total() === 7);
    }
}
