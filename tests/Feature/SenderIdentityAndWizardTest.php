<?php

namespace Tests\Feature;

use App\Jobs\QueueCampaignEmails;
use App\Livewire\Campaigns\Form as CampaignForm;
use App\Livewire\Contacts\Index as ContactsIndex;
use App\Livewire\EmailAccounts\Index as EmailAccountsIndex;
use App\Livewire\Reports\Index as ReportsIndex;
use App\Livewire\Users\Index;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class SenderIdentityAndWizardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_team_member_cannot_add_identity_until_the_central_server_is_configured(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);

        Livewire::actingAs($manager)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('canManageServer', false)
            ->assertSet('email', $manager->email)
            ->set('from_name', 'Outreach Manager')
            ->set('mailbox_password', 'personal-secret')
            ->call('save')
            ->assertHasErrors('email');

        $this->assertDatabaseCount('email_accounts', 0);
    }

    public function test_team_member_adds_their_own_mailbox_and_sends_with_personal_credentials(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $manager->update(['display_name' => 'Outreach Manager']);

        app(ApplicationSettingsService::class)->update([
            'mail.smtp_host' => 'mail.ites.mw',
            'mail.smtp_port' => 587,
            'mail.smtp_encryption' => 'tls',
            'mail.imap_host' => 'mail.ites.mw',
            'mail.imap_port' => 993,
            'mail.imap_encryption' => 'ssl',
            'mail.imap_folder' => 'INBOX',
            'mail.smtp_username' => 'central@ites.mw',
            'mail.smtp_password' => 'central-smtp-secret',
            'mail.imap_username' => 'central@ites.mw',
            'mail.imap_password' => 'central-imap-secret',
        ]);

        Livewire::actingAs($manager)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('email', $manager->email)
            ->assertSet('from_name', 'Outreach Manager')
            ->set('email', 'manager@ites.mw')
            ->set('mailbox_password', 'personal-secret')
            ->call('save')
            ->assertHasNoErrors();

        $account = EmailAccount::query()->sole();

        $this->assertSame($manager->id, $account->user_id);
        $this->assertSame('own', $account->credential_source);
        $this->assertSame('Outreach Manager', $account->from_name);
        $this->assertSame('manager@ites.mw', $account->email);
        $this->assertSame('manager@ites.mw', $account->smtp_username);
        $this->assertSame('personal-secret', $account->smtp_password);
        $this->assertSame('manager@ites.mw', $account->imap_username);
        $this->assertSame('personal-secret', $account->imap_password);
        $this->assertSame('mail.ites.mw', $account->smtp_host);
        $this->assertSame('mail.ites.mw', $account->imap_host);
        $this->assertFalse($account->is_default);

        // Rotating the administrator's fallback mailbox must never overwrite
        // the colleague's personal mailbox credentials.
        app(ApplicationSettingsService::class)->update([
            'mail.smtp_password' => 'rotated-central-secret',
            'mail.imap_password' => 'rotated-central-secret',
        ]);

        $this->assertSame('personal-secret', $account->fresh()->smtp_password);
        $this->assertSame('personal-secret', $account->fresh()->imap_password);
    }

    public function test_team_members_only_see_their_own_sender_identity(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $other = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);

        $own = $this->sharedAccount($manager);
        $another = $this->sharedAccount($other);
        $shared = $this->sharedAccount();

        $visible = EmailAccount::query()->availableTo($manager)->pluck('id');

        $this->assertTrue($visible->contains($own->id));
        $this->assertFalse($visible->contains($another->id));
        $this->assertFalse($visible->contains($shared->id));

        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $this->assertFalse(EmailAccount::query()->availableTo($admin)->pluck('id')->contains($another->id));
    }

    public function test_account_management_does_not_unlock_other_peoples_mailboxes_for_sending(): void
    {
        $officer = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $officer->givePermissionTo('email_accounts.manage');

        $other = $this->userWithRole(RoleCatalogue::REPORT_VIEWER);
        $another = $this->sharedAccount($other);
        $unassigned = $this->sharedAccount();

        $visible = EmailAccount::query()->availableTo($officer)->pluck('id');

        $this->assertTrue($officer->can('email_accounts.manage'));
        $this->assertFalse($visible->contains($another->id));
        $this->assertFalse($visible->contains($unassigned->id));
    }

    public function test_wizard_prefers_the_administrators_own_mailbox_over_a_default_shared_account(): void
    {
        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $own = $this->sharedAccount($admin);
        $shared = $this->sharedAccount();
        $shared->update(['is_default' => true]);

        Livewire::actingAs($admin)
            ->test(CampaignForm::class)
            ->assertSet('email_account_id', $own->id)
            ->assertSet('sender_channel', 'personal');
    }

    public function test_wizard_explains_when_a_colleague_has_no_mailbox_connected(): void
    {
        $officer = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $this->sharedAccount();

        Livewire::actingAs($officer)
            ->test(CampaignForm::class)
            ->assertSet('email_account_id', null)
            ->assertSee('No sending channel is available.')
            ->assertSee('No mailbox is connected yet.')
            ->set('name', 'No mailbox campaign')
            ->set('subject', 'Cannot send yet')
            ->set('body_html', '<p>Cannot send yet.</p>')
            ->call('nextStep')
            ->assertHasErrors('email_account_id')
            ->assertSet('step', 1);
    }

    public function test_a_team_member_cannot_edit_another_users_sender_identity(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $other = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);

        $account = EmailAccount::query()->create([
            'user_id' => $other->id,
            'name' => 'Other identity',
            'email' => 'other@ites.mw',
            'from_name' => 'Other Person',
            'smtp_host' => 'mail.ites.mw',
            'smtp_username' => 'other@ites.mw',
            'smtp_password' => 'secret',
            'imap_host' => 'mail.ites.mw',
            'imap_username' => 'other@ites.mw',
            'imap_password' => 'secret',
            'is_active' => true,
        ]);

        $this->assertFalse($manager->can('update', $account));
        $this->assertFalse($manager->can('view', $account));
        $this->assertTrue($other->can('update', $account));
        $this->assertTrue($other->can('view', $account));

        $shared = $this->sharedAccount();

        $this->assertFalse($manager->can('view', $shared));
        $this->assertFalse($manager->can('test', $shared));
    }

    public function test_campaign_wizard_requires_recipients_before_creating_a_draft(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $account = $this->sharedAccount($manager);
        $contact = Contact::query()->create([
            'first_name' => 'Wizard',
            'last_name' => 'Recipient',
            'email' => 'wizard.recipient@example.test',
            'assigned_officer_id' => $manager->id,
            'status' => Contact::STATUS_NEW,
        ]);

        $component = Livewire::actingAs($manager)
            ->test(CampaignForm::class)
            ->assertSet('step', 1)
            ->set('name', 'Wizard campaign')
            ->set('subject', 'A campaign from the wizard')
            ->set('body_html', '<p>Hello from the wizard.</p>')
            ->set('email_account_id', $account->id)
            ->set('owner_id', $manager->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        $component
            ->call('nextStep')
            ->assertHasErrors('selectedContacts')
            ->assertSet('step', 2);

        $component
            ->set('selectedContacts', [(string) $contact->id])
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 3)
            ->call('createCampaign')
            ->assertHasNoErrors();

        $campaign = Campaign::query()->sole();

        $this->assertSame('Wizard campaign', $campaign->name);
        $this->assertSame(Campaign::STATUS_DRAFT, $campaign->status);
        $this->assertSame($account->id, $campaign->email_account_id);
        $this->assertDatabaseHas('campaign_contacts', [
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'status' => CampaignContact::STATUS_PENDING,
        ]);
        $this->assertSame(1, $campaign->fresh()->total_recipients);
    }

    public function test_campaign_wizard_rejects_an_account_owned_by_another_team_member(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $other = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $account = $this->sharedAccount($other);

        Livewire::actingAs($manager)
            ->test(CampaignForm::class)
            ->set('name', 'Unauthorised sender')
            ->set('subject', 'Should not save')
            ->set('body_html', '<p>Should not save.</p>')
            ->set('email_account_id', $account->id)
            ->set('owner_id', $manager->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasErrors('email_account_id')
            ->assertSet('step', 1);

        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_campaign_wizard_can_create_and_send_to_every_recipient_immediately(): void
    {
        Queue::fake();

        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $account = $this->sharedAccount($manager);
        $contacts = collect(range(1, 3))->map(fn (int $index) => Contact::query()->create([
            'first_name' => 'Recipient '.$index,
            'email' => 'recipient'.$index.'@example.test',
            'category' => 'Schools',
            'assigned_officer_id' => $manager->id,
            'status' => Contact::STATUS_NEW,
        ]));

        Livewire::actingAs($manager)
            ->test(CampaignForm::class)
            ->set('name', 'Send immediately')
            ->set('subject', 'Hello {{first_name}}')
            ->set('body_html', '<p>Dear {{first_name}},</p><p>This is a pasted message.</p>')
            ->set('email_account_id', $account->id)
            ->set('owner_id', $manager->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->set('selectedContacts', $contacts->pluck('id')->map(fn ($id) => (string) $id)->all())
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 3)
            ->call('createAndSend')
            ->assertHasNoErrors();

        $campaign = Campaign::query()->sole();

        $this->assertSame(Campaign::STATUS_ACTIVE, $campaign->status);
        $this->assertNotNull($campaign->launched_at);
        $this->assertSame(3, $campaign->fresh()->total_recipients);
        $this->assertSame(3, $campaign->campaignContacts()->where('status', CampaignContact::STATUS_PENDING)->count());

        Queue::assertPushed(QueueCampaignEmails::class, fn (QueueCampaignEmails $job) => $job->campaignId === $campaign->id);
    }

    public function test_campaign_wizard_sanitises_a_pasted_email_body(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $account = $this->sharedAccount($manager);
        $contact = Contact::query()->create([
            'first_name' => 'Pasted',
            'last_name' => 'Recipient',
            'email' => 'pasted.recipient@example.test',
            'assigned_officer_id' => $manager->id,
            'status' => Contact::STATUS_NEW,
        ]);

        Livewire::actingAs($manager)
            ->test(CampaignForm::class)
            ->set('name', 'Pasted message campaign')
            ->set('subject', 'A pasted message')
            ->set('body_html', '<p>Hello {{first_name}}</p><script>alert("x")</script><p>Second paragraph.</p>')
            ->set('email_account_id', $account->id)
            ->set('owner_id', $manager->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasNoErrors()
            ->set('selectedContacts', [(string) $contact->id])
            ->call('nextStep')
            ->assertHasNoErrors()
            ->call('createCampaign')
            ->assertHasNoErrors();

        $campaign = Campaign::query()->sole();

        $this->assertStringContainsString('Hello {{first_name}}', (string) $campaign->body_html);
        $this->assertStringContainsString('Second paragraph.', (string) $campaign->body_html);
        $this->assertStringNotContainsString('<script', (string) $campaign->body_html);
    }

    public function test_outreach_officer_cannot_assign_a_campaign_to_another_user(): void
    {
        $officer = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $other = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $account = $this->sharedAccount($officer);

        Livewire::actingAs($officer)
            ->test(CampaignForm::class)
            ->set('name', 'Ownership test')
            ->set('subject', 'Hello')
            ->set('body_html', '<p>Hello</p>')
            ->set('email_account_id', $account->id)
            ->set('owner_id', $other->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasErrors(['owner_id']);

        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_contact_import_places_every_row_in_the_category_chosen_in_the_wizard(): void
    {
        Storage::fake('local');

        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);

        $csv = <<<'CSV'
first_name,last_name,email,category
Alpha,One,alpha@example.test,Old category
Beta,Two,beta@example.test,
CSV;

        Livewire::actingAs($manager)
            ->test(ContactsIndex::class)
            ->call('openImport')
            ->set('importCategory', 'Schools Blantyre')
            ->set('importFile', UploadedFile::fake()->createWithContent('contacts.csv', $csv))
            ->call('import')
            ->assertHasNoErrors()
            ->assertSet('importSummary.created', 2);

        $this->assertSame(2, Contact::query()->where('category', 'Schools Blantyre')->count());
        $this->assertDatabaseHas('contacts', [
            'email' => 'alpha@example.test',
            'category' => 'Schools Blantyre',
        ]);
        $this->assertDatabaseHas('contacts', [
            'email' => 'beta@example.test',
            'category' => 'Schools Blantyre',
        ]);
    }

    public function test_template_page_opens_the_requested_template_for_editing(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $template = EmailTemplate::query()->create([
            'name' => 'Partnership introduction',
            'type' => EmailTemplate::TYPE_INITIAL,
            'subject' => 'Hello',
            'body_html' => '<p>Hello</p>',
            'is_active' => true,
            'created_by' => $manager->id,
        ]);

        $this->actingAs($manager)
            ->get(route('templates.index', ['edit' => $template->id]))
            ->assertOk()
            ->assertSee('Edit template')
            ->assertSee('Partnership introduction');

        $this->actingAs($manager)
            ->get(route('templates.index'))
            ->assertOk()
            ->assertDontSee('Edit template');
    }

    public function test_campaign_report_is_linked_to_live_data_and_downloads_as_pdf(): void
    {
        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $account = $this->sharedAccount($admin);

        $campaign = Campaign::query()->create([
            'name' => 'Live report campaign',
            'subject' => 'A campaign with replies',
            'email_account_id' => $account->id,
            'owner_id' => $admin->id,
            'status' => Campaign::STATUS_ACTIVE,
            'follow_up_enabled' => false,
            'sending_window_start' => '08:00',
            'sending_window_end' => '17:00',
            'timezone' => 'Africa/Blantyre',
            'launched_at' => now()->subDay(),
        ]);

        $responded = Contact::query()->create([
            'first_name' => 'Rita',
            'last_name' => 'Responded',
            'email' => 'rita.responded@example.test',
            'assigned_officer_id' => $admin->id,
            'status' => Contact::STATUS_RESPONDED,
        ]);

        $awaiting = Contact::query()->create([
            'first_name' => 'Alan',
            'last_name' => 'Awaiting',
            'email' => 'alan.awaiting@example.test',
            'assigned_officer_id' => $admin->id,
            'status' => Contact::STATUS_AWAITING,
        ]);

        CampaignContact::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $responded->id,
            'assigned_officer_id' => $admin->id,
            'status' => CampaignContact::STATUS_RESPONDED,
            'initial_sent_at' => now()->subHours(5),
            'last_contacted_at' => now()->subHours(5),
            'responded_at' => now()->subHours(2),
        ]);

        CampaignContact::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $awaiting->id,
            'assigned_officer_id' => $admin->id,
            'status' => CampaignContact::STATUS_AWAITING,
            'initial_sent_at' => now()->subHours(4),
            'last_contacted_at' => now()->subHours(4),
        ]);

        Livewire::actingAs($admin)
            ->test(ReportsIndex::class)
            ->assertSee('Live campaign performance')
            ->assertSee('Live report campaign')
            ->assertSee('Download PDF report for Live report campaign', false);

        $response = $this->actingAs($admin)->get(route('reports.campaign.pdf', $campaign));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'campaign.report_exported',
            'auditable_id' => $campaign->id,
        ]);
    }

    public function test_administrator_can_prepare_a_colleagues_mailbox_identity(): void
    {
        $this->configureMailServer();

        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $officer = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $officer->update(['display_name' => 'Officer Public Name']);

        Livewire::actingAs($admin)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('canManageServer', true)
            ->set('user_id', $officer->id)
            ->set('email', 'officer@ites.mw')
            ->assertSet('from_name', 'Officer Public Name')
            ->set('mailbox_password', 'officer-secret')
            ->call('save')
            ->assertHasNoErrors();

        $account = EmailAccount::query()->sole();

        $this->assertSame($officer->id, $account->user_id);
        $this->assertSame($officer->name, $account->name);
        $this->assertSame('Officer Public Name', $account->from_name);
        $this->assertSame('own', $account->credential_source);
        $this->assertSame('officer@ites.mw', $account->email);
        $this->assertSame('officer@ites.mw', $account->smtp_username);
        $this->assertSame('officer@ites.mw', $account->imap_username);
        $this->assertSame('officer-secret', $account->smtp_password);
        $this->assertSame('officer-secret', $account->imap_password);
        $this->assertSame('mail.ites.mw', $account->smtp_host);
        $this->assertSame('mail.ites.mw', $account->imap_host);
    }

    public function test_administrator_can_edit_a_colleagues_mailbox_without_retyping_the_password(): void
    {
        $this->configureMailServer();

        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $officer = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $officer->update(['display_name' => 'Officer Public Name']);
        $account = $this->sharedAccount($officer);
        $account->update(['credential_source' => 'own']);

        Livewire::actingAs($admin)
            ->test(EmailAccountsIndex::class)
            ->call('openEdit', $account->id)
            ->assertSet('email', $account->email)
            ->assertSet('from_name', 'Officer Public Name')
            ->assertSet('mailbox_password', '')
            ->call('save')
            ->assertHasNoErrors();

        $account->refresh();

        $this->assertSame('Officer Public Name', $account->from_name);
        $this->assertSame('secret', $account->smtp_password);
        $this->assertSame('secret', $account->imap_password);
        $this->assertSame($officer->id, $account->user_id);
    }

    public function test_changing_a_users_display_name_updates_their_sending_identity(): void
    {
        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $officer = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $account = $this->sharedAccount($officer);

        Livewire::actingAs($admin)
            ->test(Index::class)
            ->call('openEdit', $officer->id)
            ->assertSet('display_name', $officer->displayName())
            ->set('display_name', 'Updated Public Name')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Updated Public Name', $officer->fresh()->display_name);
        $this->assertSame('Updated Public Name', $account->fresh()->from_name);
    }

    public function test_administrator_cannot_send_from_a_colleagues_mailbox(): void
    {
        $this->configureMailServer();

        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $officer = $this->userWithRole(RoleCatalogue::OUTREACH_OFFICER);
        $colleagueAccount = $this->sharedAccount($officer);
        $ownAccount = $this->sharedAccount($admin);

        $this->assertTrue(EmailAccount::query()->availableTo($admin)->whereKey($ownAccount->id)->exists());
        $this->assertFalse(EmailAccount::query()->availableTo($admin)->whereKey($colleagueAccount->id)->exists());

        Livewire::actingAs($admin)
            ->test(CampaignForm::class)
            ->set('name', 'Wrong sender')
            ->set('subject', 'Should not save')
            ->set('body_html', '<p>Should not save.</p>')
            ->set('email_account_id', $colleagueAccount->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasErrors('email_account_id')
            ->assertSet('step', 1);
    }

    public function test_campaign_records_who_created_it_and_when(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $account = $this->sharedAccount($manager);
        $contact = Contact::query()->create([
            'first_name' => 'Metadata',
            'last_name' => 'Recipient',
            'email' => 'metadata.recipient@example.test',
            'assigned_officer_id' => $manager->id,
            'status' => Contact::STATUS_NEW,
        ]);

        Livewire::actingAs($manager)
            ->test(CampaignForm::class)
            ->set('name', 'Campaign with metadata')
            ->set('subject', 'Created by test')
            ->set('body_html', '<p>Hello.</p>')
            ->set('email_account_id', $account->id)
            ->set('owner_id', $manager->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasNoErrors()
            ->set('selectedContacts', [(string) $contact->id])
            ->call('nextStep')
            ->assertHasNoErrors()
            ->call('createCampaign')
            ->assertHasNoErrors();

        $campaign = Campaign::query()->sole();

        $this->assertSame($manager->id, $campaign->created_by_id);
        $this->assertNotNull($campaign->created_at);
        $this->assertSame($manager->id, $campaign->creator?->id);
        $this->assertSame(1, $campaign->campaignContacts()->count());

        $this->actingAs($manager)
            ->get(route('campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('Created by '.$manager->name)
            ->assertSee('Audience')
            ->assertSee('Metadata Recipient');
    }

    public function test_administrator_can_add_and_switch_off_the_central_channel(): void
    {
        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        $this->configureMailServer();

        Livewire::actingAs($admin)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('canManageServer', true)
            ->set('email', 'info@itesmw.com')
            ->set('from_name', 'ITES')
            ->set('is_central', true)
            ->set('mailbox_password', 'central-secret')
            ->call('save')
            ->assertHasNoErrors();

        $central = EmailAccount::query()->where('email', 'info@itesmw.com')->sole();

        $this->assertTrue($central->is_central);
        $this->assertNull($central->user_id);

        $other = $this->sharedAccount();
        Livewire::actingAs($admin)->test(EmailAccountsIndex::class)->call('toggleCentralChannel', $other->id);

        $this->assertFalse($central->fresh()->is_central);
        $this->assertTrue($other->fresh()->is_central);

        Livewire::actingAs($admin)->test(EmailAccountsIndex::class)->call('toggleCentralChannel', $other->id);

        $this->assertFalse($other->fresh()->is_central);
    }

    public function test_team_member_can_choose_the_enabled_central_channel_for_a_campaign(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $central = $this->centralAccount();
        $contact = Contact::query()->create([
            'first_name' => 'Central',
            'last_name' => 'Recipient',
            'email' => 'central.recipient@example.test',
            'assigned_officer_id' => $manager->id,
            'status' => Contact::STATUS_NEW,
        ]);

        Livewire::actingAs($manager)
            ->test(CampaignForm::class)
            ->assertSet('sender_channel', 'central')
            ->assertSet('email_account_id', $central->id)
            ->set('name', 'Central channel campaign')
            ->set('subject', 'Sent through the central channel')
            ->set('body_html', '<p>Hello from the central channel.</p>')
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('step', 2)
            ->set('selectedContacts', [(string) $contact->id])
            ->call('nextStep')
            ->assertHasNoErrors()
            ->call('createCampaign')
            ->assertHasNoErrors();

        $campaign = Campaign::query()->sole();

        $this->assertSame($central->id, $campaign->email_account_id);
        $this->assertSame($manager->id, $campaign->created_by_id);
    }

    public function test_team_member_cannot_choose_the_central_channel_once_it_is_switched_off(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $central = $this->centralAccount();
        $central->update(['is_central' => false]);

        $this->assertFalse(EmailAccount::query()->availableTo($manager)->whereKey($central->id)->exists());

        Livewire::actingAs($manager)
            ->test(CampaignForm::class)
            ->set('name', 'No central channel')
            ->set('subject', 'Should not save')
            ->set('body_html', '<p>Should not save.</p>')
            ->set('email_account_id', $central->id)
            ->set('sender_channel', 'central')
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasErrors('email_account_id')
            ->assertSet('step', 1);

        $this->assertDatabaseCount('campaigns', 0);
    }

    public function test_team_members_cannot_manage_or_test_the_central_channel(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $central = $this->centralAccount();
        $own = $this->sharedAccount($manager);

        $this->assertFalse($manager->can('view', $central));
        $this->assertFalse($manager->can('update', $central));
        $this->assertFalse($manager->can('test', $central));
        $this->assertFalse($manager->can('delete', $central));

        $this->assertTrue($manager->can('view', $own));
        $this->assertTrue($manager->can('update', $own));
        $this->assertTrue($manager->can('test', $own));
    }

    public function test_team_member_is_guided_to_webmail_before_connecting_their_mailbox(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);

        app(ApplicationSettingsService::class)->update([
            'mail.webmail_url' => 'https://mail.itesmw.com/webmail',
        ]);

        Livewire::actingAs($manager)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('showWebmailGuide', true)
            ->assertSee('Connect your mailbox')
            ->assertSee('Open webmail')
            ->assertSee('I have my app password')
            ->assertSee('https://mail.itesmw.com/webmail')
            ->call('continueToIdentityForm')
            ->assertSet('showWebmailGuide', false)
            ->assertSee('Mailbox password');
    }

    public function test_team_member_does_not_manage_the_central_channel_from_sending_accounts(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $this->centralAccount();

        Livewire::actingAs($manager)
            ->test(EmailAccountsIndex::class)
            ->assertDontSee('info@itesmw.com')
            ->assertDontSee('Central channel');

        Livewire::actingAs($admin)
            ->test(EmailAccountsIndex::class)
            ->assertSee('info@itesmw.com')
            ->assertSee('Central channel');
    }

    public function test_campaign_and_response_pages_show_the_responder_and_their_message(): void
    {
        $admin = $this->userWithRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        $account = $this->sharedAccount($admin);

        $campaign = Campaign::query()->create([
            'name' => 'Response visibility campaign',
            'subject' => 'Tell us what you think',
            'email_account_id' => $account->id,
            'owner_id' => $admin->id,
            'status' => Campaign::STATUS_ACTIVE,
            'follow_up_enabled' => false,
            'sending_window_start' => '08:00',
            'sending_window_end' => '17:00',
            'timezone' => 'Africa/Blantyre',
            'launched_at' => now()->subDay(),
        ]);

        $responder = Contact::query()->create([
            'first_name' => 'Rita',
            'last_name' => 'Responder',
            'email' => 'rita.responder@example.test',
            'assigned_officer_id' => $admin->id,
            'status' => Contact::STATUS_RESPONDED,
        ]);

        $awaiting = Contact::query()->create([
            'first_name' => 'Noah',
            'last_name' => 'Waiting',
            'email' => 'noah.waiting@example.test',
            'assigned_officer_id' => $admin->id,
            'status' => Contact::STATUS_AWAITING,
        ]);

        $member = CampaignContact::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $responder->id,
            'assigned_officer_id' => $admin->id,
            'status' => CampaignContact::STATUS_RESPONDED,
            'initial_sent_at' => now()->subHours(3),
            'responded_at' => now()->subHours(2),
        ]);

        CampaignContact::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $awaiting->id,
            'assigned_officer_id' => $admin->id,
            'status' => CampaignContact::STATUS_AWAITING,
            'initial_sent_at' => now()->subHours(3),
        ]);

        EmailMessage::query()->create([
            'campaign_id' => $campaign->id,
            'campaign_contact_id' => $member->id,
            'contact_id' => $responder->id,
            'email_account_id' => $account->id,
            'direction' => EmailMessage::DIRECTION_INCOMING,
            'kind' => EmailMessage::KIND_REPLY,
            'status' => EmailMessage::STATUS_RECEIVED,
            'subject' => '=?utf-8?q?Re=3A_Tell_us_what_you_think?=',
            'body_text' => "We would like to meet next week to discuss the proposal.\n\nOn Friday, December 11, 2026 Ecram Mnthali wrote:\n> Original campaign text that should stay hidden.",
            'from_email' => $responder->email,
            'to_email' => $account->email,
            'received_at' => now()->subHours(2),
            'review_status' => 'matched',
        ]);

        $this->actingAs($admin)
            ->get(route('campaigns.show', $campaign))
            ->assertOk()
            ->assertSee('Recent responses')
            ->assertSee('Rita Responder')
            ->assertSee('We would like to meet next week to discuss the proposal.')
            ->assertDontSee('Original campaign text that should stay hidden.')
            ->assertSee('Re: Tell us what you think')
            ->assertDontSee('=?utf-8?q?')
            ->assertSee('No response');

        $this->actingAs($admin)
            ->get(route('responses.index'))
            ->assertOk()
            ->assertSee('Rita Responder')
            ->assertSee('We would like to meet next week to discuss the proposal.')
            ->assertDontSee('Original campaign text that should stay hidden.')
            ->assertSee('Response visibility campaign');
    }

    private function configureMailServer(): void
    {
        app(ApplicationSettingsService::class)->update([
            'mail.smtp_host' => 'mail.ites.mw',
            'mail.smtp_port' => 587,
            'mail.smtp_encryption' => 'tls',
            'mail.imap_host' => 'mail.ites.mw',
            'mail.imap_port' => 993,
            'mail.imap_encryption' => 'ssl',
            'mail.imap_folder' => 'INBOX',
            'mail.smtp_username' => 'central@ites.mw',
            'mail.smtp_password' => 'central-smtp-secret',
            'mail.imap_username' => 'central@ites.mw',
            'mail.imap_password' => 'central-imap-secret',
        ]);
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    private function sharedAccount(?User $owner = null): EmailAccount
    {
        return EmailAccount::query()->create([
            'user_id' => $owner?->id,
            'name' => 'Sender identity',
            'email' => ($owner?->id ?? 'shared').'@ites.mw',
            'from_name' => 'ITES Sender',
            'smtp_host' => 'mail.ites.mw',
            'smtp_username' => ($owner?->id ?? 'shared').'@ites.mw',
            'smtp_password' => 'secret',
            'imap_host' => 'mail.ites.mw',
            'imap_username' => ($owner?->id ?? 'shared').'@ites.mw',
            'imap_password' => 'secret',
            'daily_limit' => 500,
            'per_minute_limit' => 30,
            'is_active' => true,
            'is_default' => false,
        ]);
    }

    private function centralAccount(string $email = 'info@itesmw.com'): EmailAccount
    {
        return EmailAccount::query()->create([
            'user_id' => null,
            'credential_source' => 'own',
            'is_central' => true,
            'name' => 'ITES central channel',
            'email' => $email,
            'from_name' => 'ITES',
            'smtp_host' => 'mail.itesmw.com',
            'smtp_username' => $email,
            'smtp_password' => 'central-secret',
            'imap_host' => 'mail.itesmw.com',
            'imap_username' => $email,
            'imap_password' => 'central-secret',
            'daily_limit' => 500,
            'per_minute_limit' => 30,
            'is_active' => true,
            'is_default' => false,
        ]);
    }
}
