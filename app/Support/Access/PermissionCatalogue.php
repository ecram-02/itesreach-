<?php

namespace App\Support\Access;

class PermissionCatalogue
{
    /**
     * The canonical permission list, grouped for the administration UI.
     *
     * @return array<string, array<string, string>>
     */
    public static function groups(): array
    {
        return [
            'Dashboard' => [
                'dashboard.view' => 'View dashboard',
            ],
            'Contacts' => [
                'contacts.view.all' => 'View all contacts',
                'contacts.view.assigned' => 'View assigned contacts',
                'contacts.create' => 'Create contacts',
                'contacts.update' => 'Update contacts and notes',
                'contacts.delete' => 'Delete contacts',
                'contacts.import' => 'Import contacts',
                'contacts.export' => 'Export contacts',
            ],
            'Organisations' => [
                'organisations.view' => 'View organisations',
                'organisations.manage' => 'Manage organisations',
            ],
            'Campaigns' => [
                'campaigns.view.all' => 'View all campaigns',
                'campaigns.view.assigned' => 'View assigned campaigns',
                'campaigns.create' => 'Create campaigns',
                'campaigns.update' => 'Update campaigns',
                'campaigns.delete' => 'Delete draft campaigns',
                'campaigns.launch' => 'Launch campaigns',
                'campaigns.pause' => 'Pause and cancel campaigns',
                'campaigns.manage_recipients' => 'Manage campaign recipients',
            ],
            'Email Templates' => [
                'templates.view' => 'View templates',
                'templates.create' => 'Create templates',
                'templates.update' => 'Update templates',
                'templates.delete' => 'Delete templates',
            ],
            'Email Accounts' => [
                'email_accounts.view' => 'View sending accounts',
                'email_accounts.manage' => 'Configure server and shared accounts',
                'email_accounts.use' => 'Create and use own sender identity',
                'email_accounts.test' => 'Test mail connections',
            ],
            'Follow-ups' => [
                'followups.view' => 'View follow-up automation',
                'followups.manage' => 'Configure follow-up rules',
                'followups.dispatch' => 'Dispatch due follow-ups',
            ],
            'Responses' => [
                'responses.view' => 'View responses',
                'responses.review' => 'Classify uncertain responses',
            ],
            'Reports' => [
                'reports.view' => 'View reports',
                'reports.generate' => 'Generate reports',
                'reports.regenerate' => 'Create new report versions',
                'reports.export' => 'Export reports',
            ],
            'Analytics' => [
                'analytics.view' => 'View analytics',
            ],
            'Suppressions' => [
                'suppressions.view' => 'View suppression list',
                'suppressions.manage' => 'Manage suppression list',
            ],
            'Users and Access' => [
                'users.view' => 'View users',
                'users.manage' => 'Manage users',
                'roles.manage' => 'Manage roles and permissions',
            ],
            'Application Settings' => [
                'settings.view' => 'View application settings',
                'settings.manage' => 'Update application settings',
            ],
            'Audit' => [
                'audit.view' => 'View audit logs',
            ],
        ];
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        return collect(self::groups())->flatMap(fn (array $permissions) => $permissions)->all();
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return self::all();
    }

    public static function groupFor(string $permission): string
    {
        foreach (self::groups() as $group => $permissions) {
            if (array_key_exists($permission, $permissions)) {
                return $group;
            }
        }

        return 'Other';
    }
}
