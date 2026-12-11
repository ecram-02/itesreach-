<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

class ContactPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('contacts.view.all') || $user->can('contacts.view.assigned');
    }

    public function view(User $user, Contact $contact): bool
    {
        if ($user->can('contacts.view.all')) {
            return true;
        }

        return $user->can('contacts.view.assigned') && $contact->assigned_officer_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->can('contacts.create');
    }

    public function update(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact) && $user->can('contacts.update');
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $this->view($user, $contact) && $user->can('contacts.delete');
    }

    public function import(User $user): bool
    {
        return $user->can('contacts.import');
    }

    public function export(User $user): bool
    {
        return $user->can('contacts.export');
    }
}
