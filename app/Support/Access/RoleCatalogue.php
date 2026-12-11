<?php

namespace App\Support\Access;

class RoleCatalogue
{
    public const SYSTEM_ADMINISTRATOR = 'System Administrator';
    public const OUTREACH_MANAGER = 'Outreach Manager';
    public const OUTREACH_OFFICER = 'Outreach Officer';
    public const REPORT_VIEWER = 'Report Viewer';

    public static function names(): array
    {
        return [
            self::SYSTEM_ADMINISTRATOR,
            self::OUTREACH_MANAGER,
            self::OUTREACH_OFFICER,
            self::REPORT_VIEWER,
        ];
    }

    public static function permissions(): array
    {
        $all = array_keys(PermissionCatalogue::all());

        return [
            self::SYSTEM_ADMINISTRATOR => $all,
            self::OUTREACH_MANAGER => [
                'dashboard.view',
                'contacts.view.all', 'contacts.create', 'contacts.update', 'contacts.delete', 'contacts.import', 'contacts.export',
                'organisations.view', 'organisations.manage',
                'campaigns.view.all', 'campaigns.create', 'campaigns.update', 'campaigns.delete', 'campaigns.launch', 'campaigns.pause', 'campaigns.manage_recipients',
                'templates.view', 'templates.create', 'templates.update', 'templates.delete',
                'email_accounts.view', 'email_accounts.use', 'email_accounts.test',
                'followups.view', 'followups.manage', 'followups.dispatch',
                'responses.view', 'responses.review',
                'reports.view', 'reports.generate', 'reports.regenerate', 'reports.export',
                'analytics.view',
                'suppressions.view', 'suppressions.manage',
            ],
            self::OUTREACH_OFFICER => [
                'dashboard.view',
                'contacts.view.assigned', 'contacts.create', 'contacts.update', 'contacts.import',
                'organisations.view',
                'campaigns.view.assigned',
                'campaigns.create', 'campaigns.update', 'campaigns.delete', 'campaigns.launch', 'campaigns.pause', 'campaigns.manage_recipients',
                'templates.view',
                'email_accounts.use', 'email_accounts.test',
                'followups.view',
                'responses.view',
                'suppressions.view',
            ],
            self::REPORT_VIEWER => [
                'dashboard.view',
                'contacts.view.all',
                'campaigns.view.all',
                'reports.view', 'reports.export',
                'analytics.view',
            ],
        ];
    }

    public static function descriptions(): array
    {
        return [
            self::SYSTEM_ADMINISTRATOR => 'Full control over configuration, access, automation and reporting.',
            self::OUTREACH_MANAGER => 'Runs campaigns, contacts, templates, follow-ups and reporting.',
            self::OUTREACH_OFFICER => 'Works with assigned campaigns and contacts, and reviews replies.',
            self::REPORT_VIEWER => 'Read-only access to performance data and authorised report downloads.',
        ];
    }
}
