<?php

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('conversations', function (User $user) {
    return $user->isAdmin() || $user->isSupervisor() || $user->isOperator();
});

Broadcast::channel('presence.operators', function (User $user) {
    if (! $user->isAdmin() && ! $user->isSupervisor() && ! $user->isOperator()) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
        'role' => $user->role->value,
        'status' => $user->operatorStatus?->status?->value ?? 'offline',
    ];
});

Broadcast::channel('conversation.{conversationId}', function (User $user, int $conversationId) {
    $conversation = Conversation::find($conversationId);

    if (! $conversation) {
        return false;
    }

    if ($user->isAdmin() || $user->isSupervisor()) {
        return ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value];
    }

    if ($conversation->assigned_operator_id === $user->id) {
        return ['id' => $user->id, 'name' => $user->name, 'role' => $user->role->value];
    }

    return false;
});
