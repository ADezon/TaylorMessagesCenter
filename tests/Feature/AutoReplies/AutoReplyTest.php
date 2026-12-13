<?php

use App\Enums\ConversationLanguage;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\UserRole;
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
use App\Services\Conversations\ConversationAssignmentService;
use App\Services\Conversations\ConversationService;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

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

test('a reopened chat ignores delayed automatic replies from its previous period', function () {
    Http::fake();
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $chat = Conversation::factory()->pending()->create();
    $service = app(AutoReplyService::class);
    $message = $service->sendBusyOperatorsReply($chat);
    $assignments = app(ConversationAssignmentService::class);
    $assignments->close($chat, $admin);
    $assignments->reopenClosed($chat, $admin);
    (new CheckUnassignedConversationTimeout($chat->id))->handle($service);
    (new SendBusyOperatorsAutoReply($chat->id))->handle($service);
    (new SendOutOfHoursAutoReply($chat->id))->handle($service);
    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

    Bus::assertNotDispatched(SendBusyOperatorsAutoReply::class);
    Http::assertNothingSent();
    expect($chat->messages()->sole()->error_code)->toBe('period_ended');
});

test('an assigned chat receives just one automatic reply during an entire weekend', function () {
    BusinessHour::query()->update(['opens_at' => '09:00', 'closes_at' => '18:00']);
    BusinessHour::whereIn('weekday', [6, 7])->update(['is_open' => false]);
    $operator = User::factory()->create();
    $chat = Conversation::factory()->active()->for($operator, 'assignedOperator')->create();
    $service = app(ConversationService::class);
    $this->travelTo(now()->parse('2026-12-11 19:00:00', 'Europe/Madrid')->utc());
    $service->resolveConversation($chat->contact);
    $job = Bus::dispatched(SendOutOfHoursAutoReply::class)->sole();
    app()->call([$job, 'handle']);
    app()->call([$job, 'handle']);

    $this->travelTo(now()->parse('2026-12-12 12:00:00', 'Europe/Madrid')->utc());
    $service->resolveConversation($chat->contact);
    app(ConversationAssignmentService::class)->close($chat, $operator);
    $service->resolveConversation($chat->contact);
    Bus::assertDispatchedTimes(SendOutOfHoursAutoReply::class, 1);
    expect($chat->messages()->count())->toBe(1);

    $this->travelTo(now()->parse('2026-12-14 18:00:00', 'Europe/Madrid')->utc());
    $service->resolveConversation($chat->contact);
    $next = Bus::dispatched(SendOutOfHoursAutoReply::class)->last();
    app()->call([$next, 'handle']);
    expect($chat->messages()->count())->toBe(2);
});

test('busy replies use the configured language or the triggering text and fall back to English', function (?string $configured, ?string $detected, string $expected) {
    $this->travelTo(now()->startOfDay()->addHours(12));
    $rule = AutoReplyRule::where('key', 'operators_busy')->sole();
    $rule->update(['message_body' => 'Please wait.']);
    $rule->saveTranslation(ConversationLanguage::French, 'Un instant.');
    $contact = Contact::factory()->create(['language' => $configured]);
    $service = app(AutoReplyService::class);
    $chat = app(ConversationService::class)->resolveConversation($contact, now(), ConversationLanguage::tryFrom($detected ?? ''));
    Bus::dispatched(CheckUnassignedConversationTimeout::class)->sole()->handle($service);
    Bus::dispatched(SendBusyOperatorsAutoReply::class)->sole()->handle($service);
    expect($chat->messages()->sole()->body)->toBe($expected);
})->with([
    ['fr', 'es', 'Un instant.'],
    [null, 'fr', 'Un instant.'],
    ['de', 'fr', 'Please wait.'],
    [null, null, 'Please wait.'],
]);
