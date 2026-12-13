<?php

use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppWebhookEvent;

beforeEach(function () {
    for ($day = 1; $day <= 7; $day++) {
        BusinessHour::updateOrCreate(
            ['weekday' => $day],
            ['is_open' => true, 'opens_at' => '00:00', 'closes_at' => '23:59'],
        );
    }
});

function statusWebhookPayload(string $messageId, string $status): array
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
                            'statuses' => [
                                [
                                    'id' => $messageId,
                                    'status' => $status,
                                    'timestamp' => (string) now()->timestamp,
                                    'recipient_id' => '34600000000',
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

test('status webhook marks message as delivered', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::Operator,
        'type' => MessageType::Text,
        'body' => 'Hola',
        'whatsapp_message_id' => 'wamid.status001',
        'status' => MessageStatus::Sent,
    ]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'status',
        'payload_json' => json_encode(statusWebhookPayload('wamid.status001', 'delivered')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(\App\Services\WhatsApp\WhatsAppWebhookParser::class),
        app(\App\Services\Conversations\ConversationService::class),
        app(\App\Services\Messages\MessageService::class),
    );

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Delivered);
    expect($message->delivered_at)->not->toBeNull();
});

test('status webhook marks message as read', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::Operator,
        'type' => MessageType::Text,
        'body' => 'Hola',
        'whatsapp_message_id' => 'wamid.status002',
        'status' => MessageStatus::Delivered,
        'delivered_at' => now()->subMinute(),
    ]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'status',
        'payload_json' => json_encode(statusWebhookPayload('wamid.status002', 'read')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(\App\Services\WhatsApp\WhatsAppWebhookParser::class),
        app(\App\Services\Conversations\ConversationService::class),
        app(\App\Services\Messages\MessageService::class),
    );

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Read);
    expect($message->read_at)->not->toBeNull();
});

test('status webhook marks message as failed', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::Operator,
        'type' => MessageType::Text,
        'body' => 'Hola',
        'whatsapp_message_id' => 'wamid.status003',
        'status' => MessageStatus::Sent,
    ]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'status',
        'payload_json' => json_encode(statusWebhookPayload('wamid.status003', 'failed')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(\App\Services\WhatsApp\WhatsAppWebhookParser::class),
        app(\App\Services\Conversations\ConversationService::class),
        app(\App\Services\Messages\MessageService::class),
    );

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Failed);
    expect($message->failed_at)->not->toBeNull();
});

test('status webhook does not downgrade from read to delivered', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::Operator,
        'type' => MessageType::Text,
        'body' => 'Hola',
        'whatsapp_message_id' => 'wamid.status004',
        'status' => MessageStatus::Read,
        'read_at' => now(),
    ]);

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'status',
        'payload_json' => json_encode(statusWebhookPayload('wamid.status004', 'delivered')),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(\App\Services\WhatsApp\WhatsAppWebhookParser::class),
        app(\App\Services\Conversations\ConversationService::class),
        app(\App\Services\Messages\MessageService::class),
    );

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Read);
});
