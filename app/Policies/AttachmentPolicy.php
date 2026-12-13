<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        $message = $attachment->message;

        if (! $message) {
            return false;
        }

        $conversation = $message->conversation;

        if (! $conversation) {
            return false;
        }

        if ($user->isAdmin() || $user->isSupervisor()) {
            return true;
        }

        return $conversation->assigned_operator_id === $user->id;
    }
}
