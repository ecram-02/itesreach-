<?php

namespace App\Support\Navigation;

use App\Models\User;

class NavigationService
{
    /**
     * @return array<int, array{label: string, items: array<int, array{label: string, route: string, icon: string, permissions?: array<int, string>, active?: array<int, string>}>}>
     */
    public function groupsFor(User $user): array
    {
        $groups = [
            [
                'label' => 'Outreach',
                'items' => [
                    ['label' => 'Campaigns', 'route' => 'campaigns.index', 'icon' => 'campaigns', 'permissions' => ['campaigns.view.all', 'campaigns.view.assigned'], 'active' => ['campaigns.*']],
                    ['label' => 'Contacts', 'route' => 'contacts.index', 'icon' => 'users', 'permissions' => ['contacts.view.all', 'contacts.view.assigned'], 'active' => ['contacts.*']],
                    ['label' => 'Organisations', 'route' => 'organisations.index', 'icon' => 'building', 'permissions' => ['organisations.view'], 'active' => ['organisations.*']],
                    ['label' => 'Email templates', 'route' => 'templates.index', 'icon' => 'template', 'permissions' => ['templates.view'], 'active' => ['templates.*']],
                    ['label' => 'Sending accounts', 'route' => 'email-accounts.index', 'icon' => 'server', 'permissions' => ['email_accounts.view', 'email_accounts.use'], 'active' => ['email-accounts.*']],
                    ['label' => 'Follow-up automation', 'route' => 'follow-ups.index', 'icon' => 'repeat', 'permissions' => ['followups.view'], 'active' => ['follow-ups.*']],
                ],
            ],
            [
                'label' => 'Engagement',
                'items' => [
                    ['label' => 'Responses', 'route' => 'responses.index', 'icon' => 'reply', 'permissions' => ['responses.view'], 'active' => ['responses.*']],
                    ['label' => 'Suppression list', 'route' => 'suppressions.index', 'icon' => 'shield', 'permissions' => ['suppressions.view'], 'active' => ['suppressions.*']],
                ],
            ],
            [
                'label' => 'Insights',
                'items' => [
                    ['label' => 'Reports', 'route' => 'reports.index', 'icon' => 'report', 'permissions' => ['reports.view'], 'active' => ['reports.*']],
                    ['label' => 'Analytics', 'route' => 'analytics.index', 'icon' => 'chart', 'permissions' => ['analytics.view'], 'active' => ['analytics.*']],
                ],
            ],
            [
                'label' => 'Administration',
                'items' => [
                    ['label' => 'Users', 'route' => 'users.index', 'icon' => 'user', 'permissions' => ['users.view'], 'active' => ['users.*']],
                    ['label' => 'Roles & permissions', 'route' => 'roles.index', 'icon' => 'key', 'permissions' => ['roles.manage'], 'active' => ['roles.*']],
                    ['label' => 'Application settings', 'route' => 'settings.index', 'icon' => 'settings', 'permissions' => ['settings.view'], 'active' => ['settings.*']],
                    ['label' => 'Audit log', 'route' => 'audit.index', 'icon' => 'audit', 'permissions' => ['audit.view'], 'active' => ['audit.*']],
                ],
            ],
        ];

        return collect($groups)->map(function (array $group) use ($user): array {
            $group['items'] = collect($group['items'])
                ->filter(fn (array $item): bool => \Illuminate\Support\Facades\Route::has($item['route']))
                ->filter(fn (array $item): bool => collect($item['permissions'] ?? [])->contains(fn (string $permission): bool => $user->can($permission)))
                ->values()
                ->all();

            return $group;
        })->filter(fn (array $group): bool => count($group['items']) > 0)->values()->all();
    }

    public function labelForCurrentRoute(): string
    {
        return match (true) {
            request()->routeIs('campaigns.*') => 'Campaigns',
            request()->routeIs('contacts.*') => 'Contacts',
            request()->routeIs('organisations.*') => 'Organisations',
            request()->routeIs('templates.*') => 'Email templates',
            request()->routeIs('follow-ups.*') => 'Follow-up automation',
            request()->routeIs('responses.*') => 'Responses',
            request()->routeIs('suppressions.*') => 'Suppression list',
            request()->routeIs('reports.*') => 'Reports',
            request()->routeIs('analytics.*') => 'Analytics',
            request()->routeIs('email-accounts.*') => 'Sending accounts',
            request()->routeIs('users.*') => 'Users',
            request()->routeIs('roles.*') => 'Roles & permissions',
            request()->routeIs('settings.*') => 'Application settings',
            request()->routeIs('audit.*') => 'Audit log',
            request()->routeIs('profile.*') => 'My profile',
            default => 'Dashboard',
        };
    }
}
