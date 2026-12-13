<?php

use App\Enums\ConversationLanguage;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\OperatorStatus;
use App\Enums\UserRole;
use App\Jobs\CheckUnassignedConversationTimeout;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Jobs\SendOutOfHoursAutoReply;
use App\Models\AutoReplyRule;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\Conversations\ConversationAssignmentService;
use App\Services\Conversations\ConversationService;
use App\Services\Dashboard\DashboardMetrics;
use App\Services\Dashboard\OperatorPresence;
use App\Services\Messages\MessageService;
use App\Services\WhatsApp\WhatsAppWebhookParser;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    // Seed 24/7 business hours so conversation lifecycle tests work at any time
    for ($day = 1; $day <= 7; $day++) {
        BusinessHour::updateOrCreate(
            ['weekday' => $day],
            ['is_open' => true, 'opens_at' => '00:00', 'closes_at' => '23:59'],
        );
    }
});

function webhookPayloadForPhone(string $phone, string $messageId = 'wamid.test123', string $body = 'Hola desde test'): array
{
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [
            [
                'id' => '123',
                'changes' => [
                    [
                        'value' => [
                            'messaging_product' => 'whatsapp',
                            'metadata' => [
                                'display_phone_number' => '123456',
                                'phone_number_id' => '789',
                            ],
                            'messages' => [
                                [
                                    'from' => $phone,
                                    'id' => $messageId,
                                    'text' => ['body' => $body],
                                    'type' => 'text',
                                    'timestamp' => (string) now()->timestamp,
                                ],
                            ],
                        ],
                        'field' => 'messages',
                    ],
                ],
            ],
        ],
    ];
}

test('processing a webhook creates a contact', function () {
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone('34600000000')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    expect(Contact::where('phone_number', '34600000000')->exists())->toBeTrue();
});

test('processing a webhook creates a conversation with pending status', function () {
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone('34600000001')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    $contact = Contact::where('phone_number', '34600000001')->first();
    $conversation = Conversation::where('contact_id', $contact->id)->first();

    expect($conversation)->not->toBeNull();
    expect($conversation->status)->toBe(ConversationStatus::Pending);
});

test('processing a webhook creates a message', function () {
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone('34600000002', 'wamid.msg001', 'Hola mundo')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    $message = Message::where('whatsapp_message_id', 'wamid.msg001')->first();

    expect($message)->not->toBeNull();
    expect($message->body)->toBe('Hola mundo');
    expect($message->direction)->toBe(MessageDirection::Inbound);
    expect($message->origin)->toBe(MessageOrigin::Customer);
    expect($message->status)->toBe(MessageStatus::Received);
});

test('duplicate whatsapp_message_id does not create duplicate message', function () {
    $contact = Contact::factory()->create(['phone_number' => '34600000003']);
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);

    Message::create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
        'direction' => MessageDirection::Inbound,
        'origin' => MessageOrigin::Customer,
        'type' => MessageType::Text,
        'body' => 'Original message',
        'whatsapp_message_id' => 'wamid.duplicate001',
        'status' => MessageStatus::Received,
    ]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone('34600000003', 'wamid.duplicate001', 'Intento duplicado')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    expect(Message::where('whatsapp_message_id', 'wamid.duplicate001')->count())->toBe(1);
});

test('new message to same contact goes to existing open conversation', function () {
    $contact = Contact::factory()->create(['phone_number' => '34600000004']);
    $conversation = Conversation::factory()->pending()->create(['contact_id' => $contact->id]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone('34600000004', 'wamid.msg002', 'Segundo mensaje')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    expect(Conversation::where('contact_id', $contact->id)->count())->toBe(1);

    $message = Message::where('whatsapp_message_id', 'wamid.msg002')->first();
    expect($message->conversation_id)->toBe($conversation->id);
});

test('message to closed conversation reuses its thread', function () {
    $contact = Contact::factory()->create(['phone_number' => '34600000005']);
    $closed = Conversation::factory()->closed()->create(['contact_id' => $contact->id]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone('34600000005', 'wamid.msg003', 'Reabriendo')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    expect($contact->conversations()->sole()->id)->toBe($closed->id);
    expect($closed->messages()->sole()->body)->toBe('Reabriendo');
    $this->assertDatabaseHas('conversation_periods', ['conversation_id' => $closed->id]);
    expect(Conversation::where('contact_id', $contact->id)->where('status', '!=', ConversationStatus::Closed->value)->exists())->toBeTrue();
});

test('webhook event is marked as processed after handling', function () {
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone('34600000006')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    $event->refresh();
    expect($event->isProcessed())->toBeTrue();
});

test('contact is updated with profile name from payload', function () {
    $payload = webhookPayloadForPhone('34600000007', 'wamid.msg004', 'Hola');

    $payload['entry'][0]['changes'][0]['value']['contacts'] = [
        [
            'wa_id' => '34600000007',
            'profile' => ['name' => 'John Doe'],
        ],
    ];

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode($payload),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    $contact = Contact::where('phone_number', '34600000007')->first();
    expect($contact->profile_name)->toBe('John Doe');
});

test('scheduled closure uses the configured inactivity limit', function (int $hours) {
    $this->freezeSecond();
    Setting::create(['key' => 'conversation_auto_close_hours', 'value' => (string) $hours, 'type' => 'integer']);

    $inactive = Conversation::factory()->pending()->create(['last_message_at' => now()->subHours($hours)->subSecond()]);
    $onTheLimit = Conversation::factory()->pending()->create(['last_message_at' => now()->subHours($hours)]);
    $recentlyReopened = Conversation::factory()->pending()->create([
        'last_message_at' => now()->subDays(3),
        'reopened_at' => now()->subHour(),
    ]);
    $previouslyReopened = Conversation::factory()->pending()->create([
        'last_message_at' => now()->subDays(3),
        'reopened_at' => now()->subHours($hours)->subSecond(),
    ]);

    $scheduledClosure = collect(app(Schedule::class)->events())
        ->firstWhere('description', 'Close inactive conversations');
    $scheduledClosure->run(app());

    expect($inactive->fresh()->status)->toBe(ConversationStatus::Closed);
    expect($onTheLimit->fresh()->status)->toBe(ConversationStatus::Pending);
    expect($recentlyReopened->fresh()->status)->toBe(ConversationStatus::Pending);
    expect($previouslyReopened->fresh()->status)->toBe(ConversationStatus::Closed);
})->with([12, 48]);

test('an inbound message during opening hours moves an unassigned out-of-hours chat to pending', function () {
    $this->travelTo(now()->startOfDay()->addHours(12));

    $contact = Contact::factory()->create(['phone_number' => '34600000088']);
    $conversation = Conversation::factory()->for($contact)->create([
        'status' => ConversationStatus::OutOfHours,
        'out_of_hours' => true,
    ]);
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone($contact->phone_number, 'wamid.return-during-hours')),
    ]);

    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Pending);
    expect($conversation->fresh()->out_of_hours)->toBeFalse();
    expect($conversation->messages()->where('whatsapp_message_id', 'wamid.return-during-hours')->exists())->toBeTrue();
});

test('returning customers are routed by presence, availability and opening hours', function (bool $online, OperatorStatus $availability, bool $open, ConversationStatus $expected) {
    Queue::fake();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $operator->operatorStatus()->updateOrCreate([], ['status' => $availability]);
    if ($online) {
        app(OperatorPresence::class)->report($operator->id, 'session', 'tab', true);
    }
    if (! $open) {
        BusinessHour::query()->update(['is_open' => false]);
    }
    $closed = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create([
        'title' => 'Sitges', 'busy_auto_reply_sent_at' => now(),
    ]);
    $thread = app(ConversationService::class)->resolveConversation($closed->contact, now()->setTimezone(Setting::businessTimezone())->setTime(12, 0));
    expect($thread->id)->toBe($closed->id)
        ->and($thread->title)->toBe('Sitges')
        ->and($thread->status)->toBe($expected)
        ->and($thread->closed_at)->toBeNull()
        ->and($thread->busy_auto_reply_sent_at)->toBeNull()
        ->and($thread->out_of_hours_auto_reply_sent_at)->toBeNull()
        ->and($thread->assigned_operator_id)->toBe($expected === ConversationStatus::Assigned ? $operator->id : null);

    if ($expected === ConversationStatus::Assigned) {
        expect($thread->assignments()->sole()->operator_id)->toBe($operator->id);
        Queue::assertNotPushed(CheckUnassignedConversationTimeout::class);
    } elseif ($open) {
        Queue::assertPushed(CheckUnassignedConversationTimeout::class, fn ($job) => $job->periodNumber === 2);
    } else {
        Queue::assertPushed(SendOutOfHoursAutoReply::class);
    }
})->with([
    'available' => [true, OperatorStatus::Available, true, ConversationStatus::Assigned],
    'away' => [true, OperatorStatus::Away, true, ConversationStatus::Pending],
    'busy' => [true, OperatorStatus::Busy, true, ConversationStatus::Pending],
    'offline' => [false, OperatorStatus::Available, true, ConversationStatus::Pending],
    'outside hours' => [true, OperatorStatus::Available, false, ConversationStatus::OutOfHours],
]);

test('first reply times are calculated separately for each period of one thread', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $thread = Conversation::factory()->active()->for($operator, 'assignedOperator')->create(['started_at' => now()->subMinutes(5)]);
    $reply = Message::factory()->outbound()->for($thread, 'conversation')->state(['contact_id' => $thread->contact_id, 'operator_id' => $operator->id]);
    $reply->create(['sent_at' => now()->subMinutes(4)]);
    $assignments = app(ConversationAssignmentService::class);
    $assignments->close($thread, $operator);
    $assignments->reopenClosed($thread, $operator);
    $reply->create(['sent_at' => now()->addSeconds(30)]);

    $team = app(DashboardMetrics::class)->team($operator, true, 7);
    expect($team->firstWhere('id', $operator->id)['response'])->toBe(45);
});

test('outside-hours webhook selects the response using the profile and current text, never the phone prefix', function (?string $configured, ?string $detected, string $expected) {
    Queue::fake();
    BusinessHour::query()->update(['is_open' => false]);
    config(['services.language_detector.url' => 'http://detector.test']);
    Http::fake(['http://detector.test/detect' => Http::response(['language' => $detected])]);
    $rule = AutoReplyRule::create(['key' => 'out_of_hours', 'message_body' => 'Closed', 'enabled' => true]);
    $rule->saveTranslation(ConversationLanguage::Spanish, 'Cerrado');
    $rule->saveTranslation(ConversationLanguage::French, 'Fermé');
    $phone = '34600000092';
    if ($configured !== null) {
        Contact::factory()->create(['phone_number' => $phone, 'language' => $configured]);
    }
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(webhookPayloadForPhone($phone, 'wamid.autoreply', 'Bonjour'), JSON_THROW_ON_ERROR),
    ]);
    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);
    $job = Queue::pushed(SendOutOfHoursAutoReply::class)->sole();
    app()->call([$job, 'handle']);
    expect(Message::where('origin', MessageOrigin::System)->sole()->body)->toBe($expected);
})->with([
    [null, 'fr', 'Fermé'],
    ['es', 'fr', 'Cerrado'],
    [null, null, 'Closed'],
    ['sv', 'es', 'Closed'],
]);
