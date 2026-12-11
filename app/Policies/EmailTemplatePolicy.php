<?php

namespace App\Policies;

use App\Models\User;
use App\Models\EmailTemplate;

class EmailTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('templates.view');
    }

    public function view(User $user, EmailTemplate $template): bool
    {
        return $user->can('templates.view');
    }

    public function create(User $user): bool
    {
        return $user->can('templates.create');
    }

    public function update(User $user, EmailTemplate $template): bool
    {
        return $user->can('templates.update');
    }

    public function delete(User $user, EmailTemplate $template): bool
    {
        return $user->can('templates.delete') && $template->campaigns()->doesntExist();
    }
}
