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
            ->assertSee('Confirm your name')
            ->assertSee('Step 1 of 3', false);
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
            ->assertSet('display_name', 'Outreach Officer')
            ->assertSee('Confirm your name')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 2)
            ->assertSee('Connect your mailbox')
            ->assertSee('mail.ites.mw:587')
            ->assertSee('mail.ites.mw:993')
            ->set('mailbox_password', 'app-password-secret')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 3)
            ->assertSee('Add your email signature')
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

    public function test_the_setup_wizard_does_not_prefill_a_name_guessed_from_the_email_address(): void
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
            ->assertSet('display_name', '')
            ->assertSee('It must be your real name, not your email address.')
            ->set('display_name', 'Real Colleague')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 2);

        $this->assertSame('Real Colleague', $officer->fresh()->display_name);
    }

    public function test_the_setup_wizard_validates_each_step_before_moving_on(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->set('display_name', '')
            ->call('nextSetupStep')
            ->assertHasErrors('display_name')
            ->assertSet('setupStep', 1)
            ->set('display_name', 'officer@itesmw.com')
            ->call('nextSetupStep')
            ->assertHasErrors('display_name')
            ->assertSet('setupStep', 1)
            ->set('display_name', 'Outreach Officer')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 2)
            ->set('mailbox_password', '')
            ->call('nextSetupStep')
            ->assertHasErrors('mailbox_password')
            ->assertSet('setupStep', 2)
            ->set('mailbox_password', 'app-password-secret')
            ->call('nextSetupStep')
            ->assertHasNoErrors()
            ->assertSet('setupStep', 3)
            ->call('previousSetupStep')
            ->assertSet('setupStep', 2)
            ->call('previousSetupStep')
            ->assertSet('setupStep', 1);
    }

    public function test_administrators_can_upload_and_remove_guide_images(): void
    {
        Storage::fake('public');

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
