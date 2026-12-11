<?php

namespace App\Policies;

use App\Models\User;

class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('reports.view');
    }

    public function generate(User $user): bool
    {
        return $user->can('reports.generate');
    }

    public function regenerate(User $user): bool
    {
        return $user->can('reports.regenerate');
    }

    public function export(User $user): bool
    {
        return $user->can('reports.export');
    }
}
