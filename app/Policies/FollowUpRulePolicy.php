<?php

namespace App\Policies;

use App\Models\FollowUpRule;
use App\Models\User;

class FollowUpRulePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('followups.view');
    }

    public function view(User $user, FollowUpRule $rule): bool
    {
        return $user->can('followups.view');
    }

    public function create(User $user): bool
    {
        return $user->can('followups.manage');
    }

    public function update(User $user, FollowUpRule $rule): bool
    {
        return $user->can('followups.manage');
    }

    public function delete(User $user, FollowUpRule $rule): bool
    {
        return $user->can('followups.manage')
            && $rule->campaigns()->doesntExist()
            && ! $rule->is_default;
    }

    public function manage(User $user): bool
    {
        return $user->can('followups.manage');
    }

    public function dispatch(User $user): bool
    {
        return $user->can('followups.dispatch');
    }
}
