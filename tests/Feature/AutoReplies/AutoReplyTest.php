<?php

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Jobs\CheckUnassignedConversationTimeout;
use App\Jobs\SendBusyOperatorsAutoReply;
use App\Jobs\SendOutOfHoursAutoReply;
use App\Jobs\SendWhatsappMessage;
use App\Models\AutoReplyRule;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use App\Services\AutoReplies\AutoReplyService;
use App\Services\Conversations\ConversationService;
use Illuminate\Support\Facades\Bus;

beforeEach(function () {
    Bus::fake();

    AutoReplyRule::updateOrCreate(
        ['key' => 'out_of_hours'],
        [
            'enabled' => true,
            'message_body' => 'Estamos fuera de horario.',
            'delay_seconds' => null,
        ],
    );

    AutoReplyRule::updateOrCreate(
        ['key' => 'operators_busy'],
        [
            'enabled' => true,
            'message_body' => 'Operadores ocupados.',
            'delay_seconds' => 300,
        ],
    );

    // Default: all days open
    for ($day = 1; $day <= 7; $day++) {
        BusinessHour::updateOrCreate(
            ['weekday' => $day],
            ['is_open' => true, 'opens_at' => '00:00', 'closes_at' => '23:59'],
        );
    }
});

test('AutoReplyService sends out of hours reply with idempotency', function () {
    $conversation = Conversation::factory()->create();

    $service = app(AutoReplyService::class);
    $message = $service->sendOutOfHoursReply($conversation);

    expect($message)->not->toBeNull();
    expect($message->origin)->toBe(MessageOrigin::System);
    expect($message->direction)->toBe(MessageDirection::Outbound);
    expect($message->status)->toBe(MessageStatus::Queued);

    // Second call should be idempotent
    $second = $service->sendOutOfHoursReply($conversation);
    expect($second)->toBeNull();
});

test('AutoReplyService sends busy operators reply with idempotency', function () {
    $conversation = Conversation::factory()->create();

    $service = app(AutoReplyService::class);
    $message = $service->sendBusyOperatorsReply($conversation);

    expect($message)->not->toBeNull();
    expect($message->origin)->toBe(MessageOrigin::System);

    // Second call should be idempotent
    $second = $service->sendBusyOperatorsReply($conversation);
    expect($second)->toBeNull();
});

test('SendOutOfHoursAutoReply job calls service', function () {
    $conversation = Conversation::factory()->create();

    (new SendOutOfHoursAutoReply($conversation->id))->handle(app(AutoReplyService::class));

    Bus::assertDispatched(SendWhatsappMessage::class);
});

test('CheckUnassignedConversationTimeout dispatches busy reply for pending conversation', function () {
    $conversation = Conversation::factory()->pending()->create();

    (new CheckUnassignedConversationTimeout($conversation->id))->handle(app(AutoReplyService::class));

    Bus::assertDispatched(SendBusyOperatorsAutoReply::class);
});

test('CheckUnassignedConversationTimeout does not dispatch for assigned conversation', function () {
    $operator = User::factory()->create();
    $conversation = Conversation::factory()->create([
        'status' => ConversationStatus::Assigned,
        'assigned_operator_id' => $operator->id,
    ]);

    (new CheckUnassignedConversationTimeout($conversation->id))->handle(app(AutoReplyService::class));

    Bus::assertNotDispatched(SendBusyOperatorsAutoReply::class);
});

test('SendBusyOperatorsAutoReply does not send if already assigned', function () {
    $operator = User::factory()->create();
    $conversation = Conversation::factory()->create([
        'status' => ConversationStatus::Assigned,
        'assigned_operator_id' => $operator->id,
    ]);

    (new SendBusyOperatorsAutoReply($conversation->id))->handle(app(AutoReplyService::class));

    Bus::assertNotDispatched(SendWhatsappMessage::class);
});

test('outside-hours replies and pending timeouts wait for the conversation commit', function () {
    $service = app(ConversationService::class);
    $this->travelTo(now()->startOfDay()->addHours(12));

    $pending = $service->resolveConversation(Contact::factory()->create());
    BusinessHour::query()->update(['is_open' => false]);
    $outsideHours = $service->resolveConversation(Contact::factory()->create());

    Bus::assertDispatched(
        CheckUnassignedConversationTimeout::class,
        fn (CheckUnassignedConversationTimeout $job): bool => $job->conversationId === $pending->id && $job->afterCommit === true,
    );
    Bus::assertDispatched(
        SendOutOfHoursAutoReply::class,
        fn (SendOutOfHoursAutoReply $job): bool => $job->conversationId === $outsideHours->id && $job->afterCommit === true,
    );
});
