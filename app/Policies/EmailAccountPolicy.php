<?php

namespace App\Policies;

use App\Models\EmailAccount;
use App\Models\User;

class EmailAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('email_accounts.view');
    }

    public function view(User $user, EmailAccount $account): bool
    {
        return $user->can('email_accounts.view');
    }

    public function create(User $user): bool
    {
        return $user->can('email_accounts.manage');
    }

    public function update(User $user, EmailAccount $account): bool
    {
        return $user->can('email_accounts.manage');
    }

    public function delete(User $user, EmailAccount $account): bool
    {
        return $user->can('email_accounts.manage')
            && $account->campaigns()->doesntExist()
            && $account->messages()->doesntExist();
    }

    public function test(User $user, EmailAccount $account): bool
    {
        return $user->can('email_accounts.test');
    }
}
