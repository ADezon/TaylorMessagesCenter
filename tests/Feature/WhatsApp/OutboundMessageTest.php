<?php

use App\Enums\MessageStatus;
use App\Enums\UserRole;
use App\Jobs\SendWhatsappMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppMessageSender;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;

test('queueOutboundMessage creates a queued message and dispatches job', function () {
    Bus::fake();

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create();

    $sender = app(WhatsAppMessageSender::class);
    $message = $sender->queueOutboundMessage($conversation, 'Hola cliente', $operator->id);

    expect($message->status)->toBe(MessageStatus::Queued);
    expect($message->body)->toBe('Hola cliente');

    Bus::assertDispatched(SendWhatsappMessage::class, function ($job) use ($message) {
        return $job->messageId === $message->id;
    });
});

test('SendWhatsappMessage job updates message on success', function () {
    Http::fake([
        'graph.facebook.com/*' => Http::response([
            'messaging_product' => 'whatsapp',
            'messages' => [['id' => 'wamid.meta123']],
        ], 200),
    ]);

    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'body' => 'Hola',
        'status' => MessageStatus::Queued,
    ]);

    (new SendWhatsappMessage($message->id))->handle(app(\App\Services\WhatsApp\WhatsAppClient::class));

    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Sent);
    expect($message->whatsapp_message_id)->toBe('wamid.meta123');
    expect($message->sent_at)->not->toBeNull();
});

test('SendWhatsappMessage job handles error responses without crashing', function () {
    Http::fake([
        'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Bad request']], 400),
    ]);

    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'body' => 'Hola',
        'status' => MessageStatus::Queued,
    ]);

    // Should not throw
    (new SendWhatsappMessage($message->id))->handle(app(\App\Services\WhatsApp\WhatsAppClient::class));

    $message->refresh();
    // After error, message is marked as failed
    expect($message->status)->toBe(MessageStatus::Failed);
});

test('SendWhatsappMessage job uses bearer token', function () {
    Http::fake();

    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'body' => 'Hola',
        'status' => MessageStatus::Queued,
    ]);

    (new SendWhatsappMessage($message->id))->handle(app(\App\Services\WhatsApp\WhatsAppClient::class));

    Http::assertSent(function ($request) {
        return $request->hasHeader('Authorization');
    });
});

test('SendWhatsappMessage skips non-queued messages', function () {
    Http::fake();

    $conversation = Conversation::factory()->create();
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'body' => 'Hola',
        'status' => MessageStatus::Sent,
    ]);

    (new SendWhatsappMessage($message->id))->handle(app(\App\Services\WhatsApp\WhatsAppClient::class));

    Http::assertNothingSent();
    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Sent);
});
