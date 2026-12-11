<?php

namespace App\Policies;

use App\Models\EmailAccount;
use App\Models\User;

class EmailAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('email_accounts.view') || $user->can('email_accounts.use');
    }

    public function view(User $user, EmailAccount $account): bool
    {
        if ($user->can('email_accounts.manage')) {
            return true;
        }

        return ($user->can('email_accounts.view') || $user->can('email_accounts.use'))
            && ($account->user_id === null || $account->user_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->can('email_accounts.manage') || $user->can('email_accounts.use');
    }

    public function update(User $user, EmailAccount $account): bool
    {
        return $user->can('email_accounts.manage')
            || ($user->can('email_accounts.use') && $account->isOwnedBy($user));
    }

    public function delete(User $user, EmailAccount $account): bool
    {
        return ($user->can('email_accounts.manage')
                || ($user->can('email_accounts.use') && $account->isOwnedBy($user)))
            && $account->campaigns()->doesntExist()
            && $account->messages()->doesntExist();
    }

    public function test(User $user, EmailAccount $account): bool
    {
        if ($user->can('email_accounts.manage')) {
            return true;
        }

        return $user->can('email_accounts.use')
            && ($account->user_id === null || $account->isOwnedBy($user));
    }
}
