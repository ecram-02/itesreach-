<?php

namespace Database\Seeders;

use App\Models\ApplicationSetting;
use App\Models\EmailTemplate;
use App\Models\FollowUpRule;
use App\Models\User;
use App\Services\ApplicationSettingsService;
use App\Support\Access\PermissionCatalogue;
use App\Support\Access\RoleCatalogue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionCatalogue::all() as $permission => $label) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach (RoleCatalogue::names() as $roleName) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions(RoleCatalogue::permissions()[$roleName] ?? []);
        }

        $this->seedSettings();
        $templates = $this->seedTemplates();
        $this->seedFollowUpRule($templates);
        $this->seedAdministrator();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function seedAdministrator(): void
    {
        $email = strtolower((string) env('ITES_ADMIN_EMAIL', 'admin@ites.mw'));
        $password = (string) env('ITES_ADMIN_PASSWORD');

        if ($password === '') {
            $this->command?->warn('ITES_ADMIN_PASSWORD is not set. An administrator was not created.');
            return;
        }

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => (string) env('ITES_ADMIN_NAME', 'ITES Administrator'),
                'password' => Hash::make($password),
                'job_title' => 'System Administrator',
                'is_active' => true,
                'timezone' => (string) (ApplicationSettingsService::definitions()['app.timezone']['value'] ?? 'Africa/Blantyre'),
            ],
        );

        if (! $user->hasRole(RoleCatalogue::SYSTEM_ADMINISTRATOR)) {
            $user->assignRole(RoleCatalogue::SYSTEM_ADMINISTRATOR);
        }

        $this->command?->info("Administrator ready: {$email}");
    }

    private function seedSettings(): void
    {
        foreach (ApplicationSettingsService::definitions() as $key => $definition) {
            $encrypted = (bool) ($definition['encrypted'] ?? false);
            $value = (string) $definition['value'];

            ApplicationSetting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => $encrypted && $value !== '' ? Crypt::encryptString($value) : $value,
                    'type' => $definition['type'],
                    'group' => $definition['group'],
                    'label' => $definition['label'],
                    'description' => $definition['description'] ?? null,
                    'is_encrypted' => $encrypted,
                ],
            );
        }

        Cache::forget(ApplicationSettingsService::CACHE_KEY);
    }

    /**
     * @return array<string, EmailTemplate>
     */
    private function seedTemplates(): array
    {
        $admin = User::query()->where('email', strtolower((string) env('ITES_ADMIN_EMAIL', 'admin@ites.mw')))->first();
        $signature = '<p style="margin-top:28px">Kind regards,<br><strong>The ITES Outreach Team</strong><br>Information Technology &amp; Engineering Services</p>';

        $templates = [
            'initial' => [
                'name' => 'Partnership introduction',
                'type' => EmailTemplate::TYPE_INITIAL,
                'subject' => 'A closer look at {{organisation}} and ITES',
                'body_html' => '<p>Dear {{first_name}},</p><p>I hope you are well. I am reaching out from ITES because of the work {{organisation}} is doing in your sector.</p><p>We help organisations strengthen their technology, security and digital operations. I would value the opportunity to understand your priorities and explore whether there is a useful fit.</p><p>Would you be open to a short conversation in the coming days?</p>',
            ],
            'first' => [
                'name' => 'First follow-up',
                'type' => EmailTemplate::TYPE_FIRST_FOLLOW_UP,
                'subject' => 'Following up: {{organisation}}',
                'body_html' => '<p>Dear {{first_name}},</p><p>I wanted to follow up on my earlier note about how ITES may be able to support {{organisation}}.</p><p>If a brief conversation would be useful, simply reply with a time that works for you. If this is not a priority right now, let me know and I will close the loop.</p>',
            ],
            'second' => [
                'name' => 'Second follow-up',
                'type' => EmailTemplate::TYPE_SECOND_FOLLOW_UP,
                'subject' => 'One more note for {{organisation}}',
                'body_html' => '<p>Dear {{first_name}},</p><p>I am keeping this note short. We work with organisations on practical technology improvements, and I believe a brief exchange could be worthwhile for {{organisation}}.</p><p>Would it help if I shared a short overview of our work before we speak?</p>',
            ],
            'final' => [
                'name' => 'Final follow-up',
                'type' => EmailTemplate::TYPE_FINAL_FOLLOW_UP,
                'subject' => 'Closing the loop with {{organisation}}',
                'body_html' => '<p>Dear {{first_name}},</p><p>I have not heard back, so I will not keep following up. If the timing changes, feel free to reply to this email and we can reconnect.</p><p>Thank you for your time.</p>',
            ],
        ];

        $seeded = [];

        foreach ($templates as $key => $template) {
            $seeded[$key] = EmailTemplate::query()->firstOrCreate(
                ['type' => $template['type'], 'name' => $template['name']],
                [
                    'subject' => $template['subject'],
                    'body_html' => $template['body_html'],
                    'body_text' => trim(strip_tags(str_replace(['</p>', '<br>'], "\n", $template['body_html']))),
                    'signature_html' => $signature,
                    'is_active' => true,
                    'created_by' => $admin?->id,
                ],
            );
        }

        return $seeded;
    }

    /**
     * @param  array<string, EmailTemplate>  $templates
     */
    private function seedFollowUpRule(array $templates): void
    {
        $rule = FollowUpRule::query()->firstOrCreate(
            ['name' => 'Standard three-step follow-up'],
            [
                'description' => 'A measured, business-hours follow-up sequence that stops when a reply is received.',
                'is_active' => true,
                'is_default' => true,
                'use_working_days' => true,
                'max_follow_ups' => 3,
                'sending_window_start' => '08:00',
                'sending_window_end' => '17:00',
                'timezone' => 'Africa/Blantyre',
            ],
        );

        $steps = [
            1 => ['delay_days' => 3, 'email_template_id' => $templates['first']->id],
            2 => ['delay_days' => 4, 'email_template_id' => $templates['second']->id],
            3 => ['delay_days' => 7, 'email_template_id' => $templates['final']->id],
        ];

        foreach ($steps as $sequence => $step) {
            $rule->steps()->firstOrCreate(
                ['sequence' => $sequence],
                $step,
            );
        }
    }
}
