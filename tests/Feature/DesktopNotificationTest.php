<?php

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\UserRole;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

test('desktop notifications require authentication', function () {
    $this->get(route('conversations.desktop-notifications'))->assertRedirect(route('login'));
});

test('enabling desktop notifications starts after messages already stored', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $existing = Message::factory()->create(['whatsapp_message_id' => 'wamid.existing']);

    $this->actingAs($operator)->getJson(route('conversations.desktop-notifications'))
        ->assertOk()
        ->assertExactJson(['cursor' => $existing->id, 'messages' => []]);
});

test('desktop notifications return only new inbound WhatsApp messages visible to the operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $colleague = User::factory()->withRole(UserRole::Operator)->create();
    $pending = Conversation::factory()->pending()->create();
    $mine = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Assigned,
    ]);
    $restricted = Conversation::factory()->create([
        'assigned_operator_id' => $colleague->id,
        'status' => ConversationStatus::Assigned,
    ]);
    $attributes = ['direction' => MessageDirection::Inbound, 'origin' => MessageOrigin::Customer];
    $previous = Message::factory()->for($pending)->create($attributes + ['whatsapp_message_id' => 'wamid.previous']);
    $first = Message::factory()->for($pending)->create($attributes + ['whatsapp_message_id' => 'wamid.pending']);
    $second = Message::factory()->for($mine)->create($attributes + ['whatsapp_message_id' => 'wamid.assigned']);
    Message::factory()->for($mine)->create([
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::Operator,
        'whatsapp_message_id' => 'wamid.outbound',
    ]);
    $hidden = Message::factory()->for($restricted)->create($attributes + ['whatsapp_message_id' => 'wamid.restricted']);

    $this->actingAs($operator)->getJson(route('conversations.desktop-notifications', ['after' => $previous->id]))
        ->assertOk()
        ->assertExactJson([
            'cursor' => $hidden->id,
            'messages' => [
                ['id' => $first->id, 'url' => route('conversations.show', $pending, absolute: false)],
                ['id' => $second->id, 'url' => route('conversations.show', $mine, absolute: false)],
            ],
        ]);
});

test('desktop notifications exclude other assignments and closed chats even for supervisors', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $unassigned = Conversation::factory()->pending()->create();
    $mine = Conversation::factory()->create(['assigned_operator_id' => $supervisor->id]);
    $other = Conversation::factory()->create(['assigned_operator_id' => $operator->id]);
    $closed = Conversation::factory()->closed()->create(['assigned_operator_id' => $supervisor->id]);

    $pendingMessage = Message::factory()->for($unassigned)->create(['whatsapp_message_id' => 'wamid.supervisor.pending']);
    $assignedMessage = Message::factory()->for($mine)->create(['whatsapp_message_id' => 'wamid.supervisor.assigned']);
    Message::factory()->for($other)->create(['whatsapp_message_id' => 'wamid.supervisor.other']);
    $last = Message::factory()->for($closed)->create(['whatsapp_message_id' => 'wamid.supervisor.closed']);

    $this->actingAs($supervisor)->getJson(route('conversations.desktop-notifications', ['after' => 0]))
        ->assertOk()
        ->assertExactJson([
            'cursor' => $last->id,
            'messages' => [
                ['id' => $pendingMessage->id, 'url' => route('conversations.show', $unassigned, absolute: false)],
                ['id' => $assignedMessage->id, 'url' => route('conversations.show', $mine, absolute: false)],
            ],
        ]);
});
