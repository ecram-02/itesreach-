<?php

namespace App\Policies;

use App\Models\User;

class SuppressionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('suppressions.view');
    }

    public function create(User $user): bool
    {
        return $user->can('suppressions.manage');
    }

    public function delete(User $user): bool
    {
        return $user->can('suppressions.manage');
    }
}
