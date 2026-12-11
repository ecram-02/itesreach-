<?php

namespace Tests\Feature;

use App\Livewire\Campaigns\Form as CampaignForm;
use App\Livewire\EmailAccounts\Index as EmailAccountsIndex;
use App\Models\ApplicationSetting;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Models\Contact;
use App\Models\EmailAccount;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_outreach_manager_creates_an_identity_using_the_shared_mail_server(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);

        app(ApplicationSettingsService::class)->update([
            'mail.smtp_host' => 'mail.ites.mw',
            'mail.smtp_port' => 587,
            'mail.smtp_encryption' => 'tls',
            'mail.imap_host' => 'mail.ites.mw',
            'mail.imap_port' => 993,
            'mail.imap_encryption' => 'ssl',
            'mail.imap_folder' => 'INBOX',
        ]);

        Livewire::actingAs($manager)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('canManageServer', false)
            ->assertSet('smtp_host', 'mail.ites.mw')
            ->assertSet('imap_host', 'mail.ites.mw')
            ->set('name', 'My outreach mailbox')
            ->set('email', 'manager@ites.mw')
            ->set('from_name', 'Outreach Manager')
            ->set('smtp_password', 'smtp-secret')
            ->set('imap_password', 'imap-secret')
            ->call('save')
            ->assertHasNoErrors();

        $account = EmailAccount::query()->sole();

        $this->assertSame($manager->id, $account->user_id);
        $this->assertSame('manager@ites.mw', $account->email);
        $this->assertSame('manager@ites.mw', $account->smtp_username);
        $this->assertSame('manager@ites.mw', $account->imap_username);
        $this->assertSame('mail.ites.mw', $account->smtp_host);
        $this->assertSame('mail.ites.mw', $account->imap_host);
        $this->assertSame('smtp-secret', $account->smtp_password);
        $this->assertSame('imap-secret', $account->imap_password);
        $this->assertFalse($account->is_default);
    }

    public function test_team_member_with_central_mailbox_only_sets_sender_email_and_display_name(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $this->configureSharedMailbox();

        Livewire::actingAs($manager)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('useSharedCredentials', true)
            ->set('name', 'My central identity')
            ->set('email', 'manager@ites.mw')
            ->set('from_name', 'Outreach Manager')
            ->call('save')
            ->assertHasNoErrors();

        $account = EmailAccount::query()->sole();

        $this->assertSame($manager->id, $account->user_id);
        $this->assertSame('shared', $account->credential_source);
        $this->assertSame('manager@ites.mw', $account->email);
        $this->assertSame('central@ites.mw', $account->smtp_username);
        $this->assertSame('central-smtp-secret', $account->smtp_password);
        $this->assertSame('central@ites.mw', $account->imap_username);
        $this->assertSame('central-imap-secret', $account->imap_password);
        $this->assertSame('mail.ites.mw', $account->smtp_host);
        $this->assertSame('mail.ites.mw', $account->imap_host);

        $record = ApplicationSetting::query()->where('key', 'mail.smtp_password')->sole();
        $this->assertTrue($record->is_encrypted);
        $this->assertNotSame('central-smtp-secret', $record->value);

        $settings = app(ApplicationSettingsService::class);
        $this->assertSame('', $settings->get('mail.smtp_password'));
        $this->assertTrue($settings->all()['mail.smtp_password']['has_secret']);
        $this->assertSame('central-smtp-secret', $settings->secret('mail.smtp_password'));

        app(ApplicationSettingsService::class)->update([
            'mail.smtp_password' => 'rotated-smtp-secret',
            'mail.imap_password' => 'rotated-imap-secret',
        ]);

        $this->assertSame('rotated-smtp-secret', $account->fresh()->smtp_password);
        $this->assertSame('rotated-imap-secret', $account->fresh()->imap_password);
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
    }

    public function test_campaign_wizard_requires_recipients_before_creating_a_draft(): void
    {
        $manager = $this->userWithRole(RoleCatalogue::OUTREACH_MANAGER);
        $account = $this->sharedAccount();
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
            ->set('email_account_id', $account->id)
            ->set('owner_id', $manager->id)
            ->set('follow_up_enabled', false)
            ->call('nextStep')
            ->assertHasErrors('email_account_id')
            ->assertSet('step', 1);

        $this->assertDatabaseCount('campaigns', 0);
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

    private function configureSharedMailbox(): void
    {
        app(ApplicationSettingsService::class)->update([
            'mail.smtp_host' => 'mail.ites.mw',
            'mail.smtp_port' => 587,
            'mail.smtp_encryption' => 'tls',
            'mail.smtp_username' => 'central@ites.mw',
            'mail.smtp_password' => 'central-smtp-secret',
            'mail.imap_host' => 'mail.ites.mw',
            'mail.imap_port' => 993,
            'mail.imap_encryption' => 'ssl',
            'mail.imap_username' => 'central@ites.mw',
            'mail.imap_password' => 'central-imap-secret',
            'mail.imap_folder' => 'INBOX',
        ]);
    }
}
