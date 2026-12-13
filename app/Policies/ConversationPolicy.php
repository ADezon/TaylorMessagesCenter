<?php

namespace App\Policies;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use App\Models\User;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): bool
    {
        if ($user->isAdmin() || $user->isSupervisor()) {
            return true;
        }

        if ($conversation->assigned_operator_id === $user->id) {
            return true;
        }

        return $user->isOperator()
            && ! $conversation->isAssigned()
            && ! $conversation->isClosed()
            && ($conversation->status === ConversationStatus::Pending || $conversation->out_of_hours);
    }

    public function take(User $user, Conversation $conversation): bool
    {
        if (! $user->isOperator() && ! $user->isAdmin() && ! $user->isSupervisor()) {
            return false;
        }

        if ($conversation->isClosed()) {
            return false;
        }

        if ($conversation->isAssigned()) {
            return false;
        }

        return true;
    }

    public function markLanguage(User $user, Conversation $conversation): bool
    {
        return ! $conversation->isClosed() && $conversation->assigned_operator_id === $user->id;
    }

    public function editTitle(User $user, Conversation $conversation): bool
    {
        return $user->isAdmin() || $user->isSupervisor() || $conversation->assigned_operator_id === $user->id;
    }

    public function editTags(User $user, Conversation $conversation): bool
    {
        return $this->markLanguage($user, $conversation);
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        if ($conversation->isClosed()) {
            return false;
        }

        if ($user->isAdmin() || $user->isSupervisor()) {
            return true;
        }

        return $conversation->assigned_operator_id === $user->id;
    }

    public function reopen(User $user, Conversation $conversation): bool
    {
        return $conversation->startedOutOfHours() && $this->markLanguage($user, $conversation);
    }

    public function reopenClosed(User $user, Conversation $conversation): bool
    {
        return $conversation->isClosed()
            && ($user->isAdmin() || $user->isSupervisor() || $conversation->assigned_operator_id === $user->id);
    }

    public function close(User $user, Conversation $conversation): bool
    {
        if ($conversation->isClosed()) {
            return false;
        }

        if ($user->isAdmin() || $user->isSupervisor()) {
            return true;
        }

        return $conversation->assigned_operator_id === $user->id;
    }

    public function release(User $user, Conversation $conversation): bool
    {
        return ! $conversation->isClosed() && $conversation->assigned_operator_id === $user->id;
    }
}
