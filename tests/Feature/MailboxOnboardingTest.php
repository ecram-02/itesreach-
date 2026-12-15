<?php

namespace Tests\Feature;

use App\Livewire\EmailAccounts\Index as EmailAccountsIndex;
use App\Models\MailboxGuideImage;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Support\Access\RoleCatalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MailboxOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_colleagues_who_must_connect_a_mailbox_are_kept_on_the_setup_page(): void
    {
        $officer = $this->officer();

        $this->actingAs($officer)
            ->get(route('dashboard'))
            ->assertRedirect(route('email-accounts.index', ['onboarding' => 1]));

        $this->actingAs($officer)
            ->get(route('email-accounts.index'))
            ->assertOk()
            ->assertSee('Finish setting up your mailbox.')
            ->assertSee('Connect your mailbox')
            ->assertSee('Step 1 of 3', false)
            ->assertDontSee('Confirm your name');
    }

    public function test_connecting_the_first_mailbox_clears_the_setup_requirement_and_opens_the_dashboard(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->assertSet('onboardingWizard', true)
            ->assertSet('showForm', true)
            ->assertSet('setupStep', 1)
            ->assertSet('email', 'officer@itesmw.com')
            ->assertSee('Connect your mailbox')
            ->assertSee('Mailbox email')
            ->assertDontSee('Confirm your name')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 2)
            ->assertSee('Create an app password')
            ->assertSee('Open webmail')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 3)
            ->assertSee('Add your app password')
            ->assertSee('Mailbox app password')
            ->assertDontSee('Server settings are ready')
            ->set('mailbox_password', 'app-password-secret')
            ->set('signature', "Outreach Officer\nITES Outreach")
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('email-accounts.index'));

        $this->assertFalse($officer->fresh()->mailbox_setup_required);
        $this->assertSame('Outreach Officer', $officer->fresh()->display_name);
        $this->assertDatabaseHas('email_accounts', [
            'user_id' => $officer->id,
            'email' => 'officer@itesmw.com',
            'from_name' => 'Outreach Officer',
            'signature' => "Outreach Officer\nITES Outreach",
            'credential_source' => 'own',
        ]);

        $this->actingAs($officer->fresh())
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_the_setup_wizard_starts_with_the_mailbox_and_skips_name_confirmation(): void
    {
        $this->configureMailServer();

        $officer = User::factory()->create([
            'name' => 'guessed.person@itesmw.com',
            'display_name' => 'Guessed Person',
            'email' => 'guessed.person@itesmw.com',
            'is_active' => true,
            'mailbox_setup_required' => true,
        ]);
        $officer->assignRole(RoleCatalogue::OUTREACH_OFFICER);

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->assertSet('onboardingWizard', true)
            ->assertSet('setupStep', 1)
            ->assertSee('Mailbox email')
            ->assertDontSee('Confirm your name')
            ->assertDontSee('Your sender name');
    }

    public function test_the_setup_wizard_validates_each_step_before_moving_on(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->set('email', '')
            ->call('nextSetupStep')
            ->assertHasErrors('email')
            ->assertSet('setupStep', 1)
            ->set('email', 'officer@itesmw.com')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 2)
            ->call('nextSetupStep')
            ->assertSet('setupStep', 3)
            ->set('mailbox_password', '')
            ->call('save')
            ->assertHasErrors('mailbox_password')
            ->assertSet('setupStep', 3)
            ->call('previousSetupStep')
            ->assertSet('setupStep', 2)
            ->call('previousSetupStep')
            ->assertSet('setupStep', 1);
    }

    public function test_opening_webmail_advances_to_the_app_password_step(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->call('nextSetupStep')
            ->assertSet('setupStep', 2)
            ->assertSee('Open webmail')
            ->call('openWebmailSetup')
            ->assertSet('setupStep', 3)
            ->assertSee('Mailbox app password');
    }

    public function test_the_setup_wizard_loads_an_html_signature_file_and_previews_it(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();
        $html = '<p style="color: #123456; font-weight: 700">Ecram <strong>Mnthali</strong></p>'
            .'<p>ITES Outreach</p>';

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->call('nextSetupStep')
            ->call('nextSetupStep')
            ->assertSet('setupStep', 3)
            ->set('mailbox_password', 'app-password-secret')
            ->set('signatureFile', UploadedFile::fake()->createWithContent('signature.html', $html))
            ->call('loadSignatureFile')
            ->assertHasNoErrors()
            ->assertSet('signature', $html)
            ->assertSee('Signature preview')
            ->assertSeeHtml('Ecram <strong>Mnthali</strong>')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('email_accounts', [
            'user_id' => $officer->id,
            'signature' => $html,
        ]);
    }

    public function test_the_setup_wizard_rejects_signature_files_that_are_not_html_or_text(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->call('nextSetupStep')
            ->call('nextSetupStep')
            ->set('mailbox_password', 'app-password-secret')
            ->set('signatureFile', UploadedFile::fake()->createWithContent('signature.pdf', '%PDF-1.4'))
            ->call('loadSignatureFile')
            ->assertHasErrors('signatureFile');
    }

    public function test_adding_a_sending_account_uses_a_three_step_wizard(): void
    {
        $this->configureMailServer();

        $admin = $this->admin();
        $officer = User::factory()->create([
            'name' => 'Wizard Officer',
            'display_name' => 'Wizard Officer',
            'email' => 'wizard.officer@itesmw.com',
            'is_active' => true,
        ]);
        $officer->assignRole(RoleCatalogue::OUTREACH_OFFICER);

        Livewire::actingAs($admin)
            ->test(EmailAccountsIndex::class)
            ->call('openCreate')
            ->assertSet('formStep', 1)
            ->assertSee('Step 1 of 3.')
            ->assertSee('Mailbox password')
            ->assertDontSee('Signature preview')
            ->set('email', '')
            ->call('nextFormStep')
            ->assertHasErrors('email')
            ->assertSet('formStep', 1)
            ->set('user_id', $officer->id)
            ->set('email', 'wizard.officer@itesmw.com')
            ->set('mailbox_password', 'wizard-secret')
            ->call('nextFormStep')
            ->assertHasNoErrors()
            ->assertSet('formStep', 2)
            ->assertSee('Email signature')
            ->set('signature', '<p style="font-weight: 700">Wizard Officer</p><p>ITES Outreach</p>')
            ->call('nextFormStep')
            ->assertHasNoErrors()
            ->assertSet('formStep', 3)
            ->assertSee('Review')
            ->assertSee('Signature preview')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('email_accounts', [
            'user_id' => $officer->id,
            'email' => 'wizard.officer@itesmw.com',
            'signature' => '<p style="font-weight: 700">Wizard Officer</p><p>ITES Outreach</p>',
        ]);
    }

    public function test_administrators_can_upload_and_remove_guide_images(): void
    {
        Storage::fake('public');
        $this->configureMailServer();

        $admin = $this->admin();
        $file = UploadedFile::fake()->image('webmail-login.png', 800, 600);

        Livewire::actingAs($admin)
            ->test(EmailAccountsIndex::class)
            ->call('openGuideImages')
            ->assertSet('showGuideImages', true)
            ->set('guideUploads.webmail', $file)
            ->call('uploadGuide', 'webmail')
            ->assertHasNoErrors();

        $image = MailboxGuideImage::query()->where('slot', 'webmail')->firstOrFail();

        Storage::disk('public')->assertExists($image->path);
        $this->assertSame('webmail-login.png', $image->original_name);
        $this->assertSame($admin->id, $image->uploaded_by_id);

        $url = $image->url();
        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->call('nextSetupStep')
            ->assertSet('setupStep', 2)
            ->assertSee($url);

        Livewire::actingAs($admin)
            ->test(EmailAccountsIndex::class)
            ->call('removeGuide', 'webmail')
            ->assertHasNoErrors();

        Storage::disk('public')->assertMissing($image->path);
        $this->assertDatabaseMissing('mailbox_guide_images', ['slot' => 'webmail']);
    }

    public function test_only_roles_with_the_guide_permission_can_manage_the_images(): void
    {
        $officer = $this->officer();

        $this->assertFalse($officer->can('email_accounts.guides'));

        $component = Livewire::actingAs($officer)->test(EmailAccountsIndex::class);

        $component->call('openGuideImages');

        $this->assertFalse((bool) $component->get('showGuideImages'));
    }

    private function officer(): User
    {
        $officer = User::factory()->create([
            'name' => 'Outreach Officer',
            'display_name' => 'Outreach Officer',
            'email' => 'officer@itesmw.com',
            'is_active' => true,
            'mailbox_setup_required' => true,
        ]);

        $officer->assignRole(RoleCatalogue::OUTREACH_OFFICER);

        return $officer;
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);

        return $admin;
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
        ]);
    }
}
