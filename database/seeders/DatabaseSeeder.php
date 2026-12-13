<?php

namespace Database\Seeders;

use App\Models\ApplicationSetting;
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
        $this->seedFollowUpRule();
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

        $name = (string) env('ITES_ADMIN_NAME', 'ITES Administrator');

        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'display_name' => $name,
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

    private function seedFollowUpRule(): void
    {
        $rule = FollowUpRule::query()->firstOrCreate(
            ['name' => 'Standard three-step repeat schedule'],
            [
                'description' => 'A measured, business-hours sequence that resends the campaign message until a reply is received.',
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
            1 => ['delay_days' => 3],
            2 => ['delay_days' => 4],
            3 => ['delay_days' => 7],
        ];

        foreach ($steps as $sequence => $step) {
            $rule->steps()->firstOrCreate(
                ['sequence' => $sequence],
                $step,
            );
        }
    }
}
