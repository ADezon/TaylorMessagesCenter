<?php

use App\Enums\ConversationStatus;
use App\Models\Attachment;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;

test('it resets meta sample webhook records so the sample can be sent again', function () {
    $operator = User::factory()->create();
    $contact = Contact::factory()->create([
        'whatsapp_id' => '16315551181',
        'phone_number' => '16315551181',
    ]);
    $conversation = Conversation::factory()->closed()->create([
        'contact_id' => $contact->id,
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Closed,
    ]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
        'whatsapp_message_id' => 'ABGGFlA5Fpa',
    ]);
    Attachment::factory()->create(['message_id' => $message->id]);
    ConversationAssignment::create([
        'conversation_id' => $conversation->id,
        'operator_id' => $operator->id,
        'assigned_by' => $operator->id,
        'assigned_at' => now(),
    ]);
    $webhookEvent = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode([
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messages' => [[
                            'id' => 'ABGGFlA5Fpa',
                            'from' => '16315551181',
                            'text' => ['body' => 'this is a text message'],
                        ]],
                    ],
                ]],
            ]],
        ]),
        'processed_at' => now(),
    ]);

    $this->artisan('whatsapp:reset-test-webhooks --force')
        ->assertSuccessful();

    expect(Contact::find($contact->id))->toBeNull();
    expect(Conversation::find($conversation->id))->toBeNull();
    expect(Message::find($message->id))->toBeNull();
    expect(Attachment::where('message_id', $message->id)->exists())->toBeFalse();
    expect(ConversationAssignment::where('conversation_id', $conversation->id)->exists())->toBeFalse();
    expect(WhatsAppWebhookEvent::find($webhookEvent->id))->toBeNull();
});

test('it does not delete non matching webhook records', function () {
    $message = Message::factory()->create(['whatsapp_message_id' => 'wamid.real-message']);
    $webhookEvent = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => '{"messages":[{"id":"wamid.real-message","from":"34999999999"}]}',
    ]);

    $this->artisan('whatsapp:reset-test-webhooks --force')
        ->assertSuccessful();

    expect(Message::find($message->id))->not->toBeNull();
    expect(WhatsAppWebhookEvent::find($webhookEvent->id))->not->toBeNull();
});
