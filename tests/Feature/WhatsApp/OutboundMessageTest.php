<?php

use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Jobs\SendWhatsappMessage;
use App\Livewire\Conversations\MessageComposer;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppClient;
use App\Services\WhatsApp\WhatsAppMessageSender;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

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

test('an operator can send and download a WhatsApp attachment without a message body', function () {
    Bus::fake();
    Storage::fake('local');
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->active()->for($operator, 'assignedOperator')->create();
    Message::factory()->inbound()->for($conversation)->create(['contact_id' => $conversation->contact_id]);
    $content = "%PDF-1.7\n";
    $file = UploadedFile::fake()->createWithContent('plano.pdf', $content);

    $chat = Livewire::actingAs($operator)->test(MessageComposer::class, ['conversation' => $conversation])
        ->assertSee('Adjuntar archivo')
        ->set('attachment', $file);
    Bus::assertNotDispatched(SendWhatsappMessage::class);

    $chat->call('sendMessage')
        ->assertHasNoErrors()
        ->assertDispatched('message-sent')
        ->assertSet('attachment', null);

    $message = $conversation->messages()->where('type', MessageType::Document)->sole();
    $attachment = $message->attachment()->sole();

    expect($message->status)->toBe(MessageStatus::Queued)
        ->and($message->body)->toBeNull()
        ->and($attachment->mime_type)->toBe('application/pdf')
        ->and(Storage::disk('local')->get($attachment->path))->toBe($content);
    Bus::assertDispatched(SendWhatsappMessage::class, fn (SendWhatsappMessage $job): bool => $job->messageId === $message->id);
    $this->get(route('attachments.show', $attachment))->assertDownload('plano.pdf');
});

test('the composer rejects files that WhatsApp cannot send', function (string $name, int $size, string $mimeType) {
    Bus::fake();
    Storage::fake('local');
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->active()->for($operator, 'assignedOperator')->create();
    Message::factory()->inbound()->for($conversation)->create(['contact_id' => $conversation->contact_id]);

    Livewire::actingAs($operator)->test(MessageComposer::class, ['conversation' => $conversation])
        ->set('attachment', UploadedFile::fake()->create($name, $size, $mimeType))
        ->call('sendMessage')
        ->assertHasErrors('attachment');

    Bus::assertNotDispatched(SendWhatsappMessage::class);
    expect(Storage::disk('local')->allFiles('whatsapp/outbound'))->toBeEmpty();
})->with([
    'unsupported file' => ['adjunto.zip', 2, 'application/zip'],
    'oversized image' => ['foto.png', 5121, 'image/png'],
    'empty file' => ['datos.txt', 0, 'text/plain'],
]);

test('the outbound job uploads a private document and sends it with its caption', function () {
    Bus::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/*/media' => Http::response(['id' => 'meta-media-1']),
        'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.document']]]),
    ]);

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create();
    $file = UploadedFile::fake()->createWithContent('plano.pdf', "%PDF-1.7\n");
    $message = app(WhatsAppMessageSender::class)->queueOutboundAttachment(
        $conversation, $file, MessageType::Document, 'Plano de la vivienda', $operator->id,
    );

    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/media')
        && $request->hasHeader('Authorization')
        && $request->hasFile('file', filename: 'plano.pdf'));
    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages')
        && $request['to'] === ltrim($conversation->contact->phone_number, '+')
        && $request['type'] === 'document'
        && $request['document'] === ['id' => 'meta-media-1', 'caption' => 'Plano de la vivienda', 'filename' => 'plano.pdf']);
    expect($message->refresh()->status)->toBe(MessageStatus::Sent)
        ->and($message->whatsapp_message_id)->toBe('wamid.document')
        ->and($message->whatsapp_media_id)->toBe('meta-media-1')
        ->and($message->attachment->whatsapp_media_id)->toBe('meta-media-1');
});

test('the outbound job stops when Meta rejects the attachment upload', function () {
    Bus::fake();
    Storage::fake('local');
    Http::preventStrayRequests();
    Http::fake(['graph.facebook.com/*/media' => Http::response(['error' => ['message' => 'Invalid media']], 400)]);
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create();
    $message = app(WhatsAppMessageSender::class)->queueOutboundAttachment(
        $conversation, UploadedFile::fake()->create('plano.pdf', 2, 'application/pdf'), MessageType::Document, '', $operator->id,
    );

    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

    Http::assertSentCount(1);
    expect($message->refresh()->status)->toBe(MessageStatus::Failed)
        ->and($message->whatsapp_message_id)->toBeNull();
    Storage::disk('local')->assertExists($message->attachment->path);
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

    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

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
    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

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

    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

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

    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

    Http::assertNothingSent();
    $message->refresh();
    expect($message->status)->toBe(MessageStatus::Sent);
});
