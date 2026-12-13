<?php

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\UserRole;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Jobs\SendWhatsappMessage;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\Conversations\ConversationAssignmentService;
use App\Services\Conversations\ConversationService;
use App\Services\Messages\MessageService;
use App\Services\WhatsApp\WhatsAppClient;
use App\Services\WhatsApp\WhatsAppMessageSender;
use App\Services\WhatsApp\WhatsAppWebhookParser;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Bus::fake();
    config()->set('services.whatsapp.app_secret', 'test_secret');

    for ($day = 1; $day <= 7; $day++) {
        BusinessHour::updateOrCreate(
            ['weekday' => $day],
            ['is_open' => true, 'opens_at' => '00:00', 'closes_at' => '23:59'],
        );
    }
});

function signedMvpWhatsAppHeaders(array $payload): array
{
    $encodedPayload = json_encode($payload);

    return [
        'X-Hub-Signature-256' => 'sha256='.hash_hmac('sha256', (string) $encodedPayload, 'test_secret'),
    ];
}

function inboundTextPayload(string $phone, string $messageId, string $body): array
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
                            'contacts' => [
                                [
                                    'wa_id' => $phone,
                                    'profile' => ['name' => 'Test Customer'],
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

test('MVP full lifecycle: webhook → processing → assignment → reply → close', function () {
    // 1. RECEPTION: Simulate POST webhook
    $payload = inboundTextPayload('+34600111222', 'wamid.mvp001', 'Hola, necesito ayuda con mi pedido');

    $response = $this->postJson('/webhooks/whatsapp', $payload, signedMvpWhatsAppHeaders($payload));

    $response->assertStatus(200);
    $response->assertJson(['status' => 'ok']);

    // Verify raw event stored
    expect(WhatsAppWebhookEvent::count())->toBe(1);
    $webhookEvent = WhatsAppWebhookEvent::first();
    expect($webhookEvent->event_type)->toBe('message');

    // 2. PROCESSING: Execute the queued job
    (new ProcessWhatsappWebhookEvent($webhookEvent->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );

    // Verify contact created
    $contact = Contact::where('phone_number', '+34600111222')->first();
    expect($contact)->not->toBeNull();
    expect($contact->profile_name)->toBe('Test Customer');

    // Verify conversation created
    $conversation = Conversation::where('contact_id', $contact->id)->first();
    expect($conversation)->not->toBeNull();
    expect($conversation->status)->toBe(ConversationStatus::Pending);

    // Verify message created
    $message = Message::where('whatsapp_message_id', 'wamid.mvp001')->first();
    expect($message)->not->toBeNull();
    expect($message->body)->toBe('Hola, necesito ayuda con mi pedido');
    expect($message->direction)->toBe(MessageDirection::Inbound);
    expect($message->origin)->toBe(MessageOrigin::Customer);
    expect($message->status)->toBe(MessageStatus::Received);

    // 3. ASSIGNMENT: Operator takes the conversation
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $this->actingAs($operator);

    app(ConversationAssignmentService::class)->take($operator, $conversation->id);

    $conversation->refresh();
    expect($conversation->assigned_operator_id)->toBe($operator->id);
    expect($conversation->status)->toBe(ConversationStatus::Assigned);

    // Verify assignment record
    expect(ConversationAssignment::where('conversation_id', $conversation->id)
        ->where('operator_id', $operator->id)
        ->exists())->toBeTrue();

    // 4. REPLY: Operator sends a message
    Http::fake([
        'graph.facebook.com/*' => Http::response([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => 'wamid.meta.reply001']],
        ], 200),
    ]);

    $sender = app(WhatsAppMessageSender::class);
    $outboundMessage = $sender->queueOutboundMessage($conversation, 'Hola, ¿en qué puedo ayudarte?', $operator->id);

    expect($outboundMessage->status)->toBe(MessageStatus::Queued);
    expect($outboundMessage->body)->toBe('Hola, ¿en qué puedo ayudarte?');
    expect($outboundMessage->direction)->toBe(MessageDirection::Outbound);

    // Execute the outbound job
    $sendJob = new SendWhatsappMessage($outboundMessage->id);
    $sendJob->handle(app(WhatsAppClient::class));

    $outboundMessage->refresh();
    expect($outboundMessage->status)->toBe(MessageStatus::Sent);
    expect($outboundMessage->whatsapp_message_id)->toBe('wamid.meta.reply001');

    // 5. CLOSE: Close the conversation
    app(ConversationAssignmentService::class)->close($conversation, $operator);

    $conversation->refresh();
    expect($conversation->status)->toBe(ConversationStatus::Closed);
    expect($conversation->closed_by)->toBe($operator->id);
    expect($conversation->closed_at)->not->toBeNull();

    // Verify isProcessed
    $webhookEvent->refresh();
    expect($webhookEvent->isProcessed())->toBeTrue();
});
