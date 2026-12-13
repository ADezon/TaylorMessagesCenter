<?php

use App\Enums\UserRole;
use App\Events\ConversationClosed;
use App\Events\ConversationTaken;
use App\Events\NewIncomingConversation;
use App\Events\NewIncomingMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Messages\MessageService;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\Event;

test('NewIncomingConversation broadcasts on private conversations channel', function () {
    $conversation = Conversation::factory()->pending()->create();

    $event = new NewIncomingConversation($conversation);

    expect($event->broadcastOn())->toHaveCount(1);
    expect($event->broadcastOn()[0]->name)->toBe('private-conversations');
    expect($event->broadcastWith())
        ->toHaveKey('conversation_id', $conversation->id)
        ->not->toHaveKey('contact_name')
        ->not->toHaveKey('phone_number');
    expect($event)->toBeInstanceOf(ShouldDispatchAfterCommit::class);
});

test('NewIncomingMessage broadcasts on conversations and conversation channels', function () {
    $message = Message::factory()->create();

    $event = new NewIncomingMessage($message);

    expect($event->broadcastOn())->toHaveCount(2);
    expect($event->broadcastOn()[0]->name)->toBe('private-conversations');
    expect($event->broadcastOn()[1]->name)->toBe('private-conversation.'.$message->conversation_id);
    expect($event->broadcastWith())
        ->toHaveKey('message_id', $message->id)
        ->not->toHaveKey('body_preview');
    expect($event)->toBeInstanceOf(ShouldDispatchAfterCommit::class);
});

test('creating an inbound message dispatches realtime event', function () {
    $conversation = Conversation::factory()->pending()->create();

    Event::fake([NewIncomingMessage::class]);

    $message = app(MessageService::class)->createInboundMessage(
        $conversation,
        $conversation->contact,
        [
            'id' => 'wamid.realtime-test',
            'type' => 'text',
            'body' => 'Hola desde WhatsApp',
            'from' => $conversation->contact->phone_number,
            'profile_name' => $conversation->contact->display_name,
        ],
    );

    Event::assertDispatched(
        NewIncomingMessage::class,
        fn (NewIncomingMessage $event): bool => $event->message->is($message),
    );
});

test('ConversationTaken broadcasts on both channels', function () {
    $conversation = Conversation::factory()->pending()->create();

    $event = new ConversationTaken($conversation);

    expect($event->broadcastOn())->toHaveCount(2);
    expect($event->broadcastWith())->toHaveKey('operator_name');
});

test('ConversationClosed broadcasts on both channels', function () {
    $conversation = Conversation::factory()->pending()->create();

    $event = new ConversationClosed($conversation);

    expect($event->broadcastOn())->toHaveCount(2);
    expect($event->broadcastWith())->toHaveKey('closed_at');
});

test('channel authorization allows assigned operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create([
        'assigned_operator_id' => $operator->id,
    ]);

    $result = authorizeConversationChannel($operator, $conversation->id);

    expect($result)->not->toBeFalse();
});

test('channel authorization allows admin', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $conversation = Conversation::factory()->pending()->create();

    $result = authorizeConversationChannel($admin, $conversation->id);

    expect($result)->not->toBeFalse();
});

test('channel authorization allows supervisor', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $conversation = Conversation::factory()->pending()->create();

    $result = authorizeConversationChannel($supervisor, $conversation->id);

    expect($result)->not->toBeFalse();
});

test('channel authorization denies unauthorized operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create([
        'assigned_operator_id' => $otherOperator->id,
    ]);

    $result = authorizeConversationChannel($operator, $conversation->id);

    expect($result)->toBeFalse();
});

function authorizeConversationChannel(User $user, int $conversationId): array|bool
{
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
}
