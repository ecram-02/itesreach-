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
            ->assertSee('Connect your mailbox');
    }

    public function test_connecting_the_first_mailbox_clears_the_setup_requirement_and_opens_the_dashboard(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->assertSet('showWebmailGuide', true)
            ->call('continueToIdentityForm')
            ->assertSet('showWebmailGuide', false)
            ->assertSet('from_name', 'Outreach Officer')
            ->set('mailbox_password', 'app-password-secret')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('email-accounts.index'));

        $this->assertFalse($officer->fresh()->mailbox_setup_required);
        $this->assertDatabaseHas('email_accounts', [
            'user_id' => $officer->id,
            'email' => 'officer@itesmw.com',
            'from_name' => 'Outreach Officer',
            'credential_source' => 'own',
        ]);

        $this->actingAs($officer->fresh())
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_opening_webmail_advances_the_page_to_the_identity_form(): void
    {
        $this->configureMailServer();

        $officer = $this->officer();

        Livewire::actingAs($officer)
            ->test(EmailAccountsIndex::class)
            ->assertSet('showWebmailGuide', true)
            ->assertSee('setup form will already be open')
            ->call('openWebmailSetup')
            ->assertSet('showWebmailGuide', false)
            ->assertSet('showForm', true)
            ->assertSet('email', 'officer@itesmw.com')
            ->assertSee('mail.ites.mw:587')
            ->assertSee('mail.ites.mw:993');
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
            'mail.smtp_username' => 'central@ites.mw',
            'mail.smtp_password' => 'central-smtp-secret',
            'mail.imap_username' => 'central@ites.mw',
            'mail.imap_password' => 'central-imap-secret',
        ]);
    }
}
