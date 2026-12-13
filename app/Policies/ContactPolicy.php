<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\User;

class ContactPolicy
{
    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isSupervisor() || $user->isOperator();
    }

    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSupervisor() || $user->isOperator();
    }

    public function view(User $user, Contact $contact): bool
    {
        return $user->isAdmin() || $user->isSupervisor() || $user->isOperator();
    }

    public function update(User $user, Contact $contact): bool
    {
        return $user->isAdmin() || $user->isSupervisor() || $user->isOperator();
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $user->isAdmin() || $user->isSupervisor();
    }

    public function manageTags(User $user, ?Contact $contact = null): bool
    {
        return $user->isAdmin() || $user->isSupervisor() || $user->isOperator();
    }
}
