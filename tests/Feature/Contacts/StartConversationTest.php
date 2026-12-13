<?php

use App\Enums\ConversationStatus;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Jobs\SendWhatsappMessage;
use App\Livewire\Conversations\MessageComposer;
use App\Livewire\Conversations\StartConversation;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationStarterTemplate;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

test('a contact can be opened as a new chat without creating a conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create();

    $this->actingAs($operator)->get(route('contacts.index'))
        ->assertOk()
        ->assertSee(route('contacts.chat', $contact))
        ->assertSee('Iniciar chat');

    $this->get(route('contacts.chat', $contact))
        ->assertOk()
        ->assertSee('general_info (en)')
        ->assertSee('Enviar plantilla');

    expect($contact->conversations()->count())->toBe(0);
});

test('starting a conversation queues the registered Meta template and a stale draft cannot send it again', function () {
    Queue::fake([SendWhatsappMessage::class]);
    Http::preventStrayRequests();
    config()->set('services.whatsapp.phone_number_id', '123456');
    config()->set('services.whatsapp.access_token', 'test-token');
    $endpoint = 'https://graph.facebook.com/'.config('services.whatsapp.graph_api_version').'/123456/messages';
    Http::fake([$endpoint => Http::response(['messages' => [['id' => 'wamid.general-info']]])]);

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create(['phone_number' => '+34600000001']);
    $template = ConversationStarterTemplate::where('name', 'general_info')->where('language', 'en')->sole();

    $firstDraft = Livewire::actingAs($operator)->test(StartConversation::class, ['contact' => $contact]);
    $staleDraft = Livewire::test(StartConversation::class, ['contact' => $contact]);

    $firstDraft->call('sendTemplate')->assertHasErrors('templateId');
    expect($contact->conversations()->count())->toBe(0);

    $firstDraft->set('templateId', $template->id)->call('sendTemplate')->assertHasNoErrors();

    $conversation = $contact->conversations()->sole();
    $firstDraft->assertRedirect(route('conversations.show', $conversation));
    expect($conversation->assigned_operator_id)->toBe($operator->id);
    expect($conversation->status)->toBe(ConversationStatus::Assigned);
    expect($conversation->assignments()->sole()->operator_id)->toBe($operator->id);

    $staleDraft->set('templateId', $template->id)->call('sendTemplate')
        ->assertRedirect(route('conversations.show', $conversation));

    $message = $conversation->messages()->sole();
    expect($message->type)->toBe(MessageType::Template);
    Queue::assertPushed(SendWhatsappMessage::class, 1);

    $template->delete();
    $job = new SendWhatsappMessage($message->id);
    $job->handle(app(WhatsAppClient::class));
    $job->handle(app(WhatsAppClient::class));

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->url() === $endpoint
        && $request['to'] === '34600000001'
        && $request['type'] === 'template'
        && $request['template'] === ['name' => 'general_info', 'language' => ['code' => 'en']]);
    expect($message->fresh()->status)->toBe(MessageStatus::Sent);
    expect($message->fresh()->whatsapp_message_id)->toBe('wamid.general-info');
});

test('opening a contact with an existing chat honors its permissions without creating another', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->active()->create(['assigned_operator_id' => $operator->id]);

    $this->actingAs($operator)->get(route('contacts.chat', $conversation->contact))
        ->assertRedirect(route('conversations.show', $conversation));

    $this->actingAs($otherOperator)->get(route('contacts.chat', $conversation->contact))
        ->assertOk()
        ->assertSee('No tienes acceso a ella.')
        ->assertDontSee('Enviar plantilla');

    expect($conversation->contact->conversations()->count())->toBe(1);
});

test('replies to a contact with a plus prefix open the text composer on the same conversation', function () {
    $this->freezeTime();
    Queue::fake([SendWhatsappMessage::class]);

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create(['phone_number' => '+34600000001']);
    $template = ConversationStarterTemplate::where('name', 'general_info')->sole();
    Livewire::actingAs($operator)->test(StartConversation::class, ['contact' => $contact])
        ->set('templateId', $template->id)
        ->call('sendTemplate');

    $conversation = $contact->conversations()->sole();
    Livewire::test(MessageComposer::class, ['conversation' => $conversation])
        ->assertSee('Enviar plantilla')
        ->set('body', 'Mensaje fuera de la ventana')
        ->call('sendMessage')
        ->assertHasErrors('templateId');

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(['entry' => [['changes' => [['value' => [
            'messages' => [[
                'from' => '34600000001',
                'id' => 'wamid.customer.reply',
                'type' => 'text',
                'text' => ['body' => 'Gracias'],
                'timestamp' => (string) now()->timestamp,
            ]],
        ]]]]]]),
    ]);
    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);

    expect(Contact::count())->toBe(1);
    expect($conversation->messages()->where('whatsapp_message_id', 'wamid.customer.reply')->exists())->toBeTrue();

    Livewire::test(MessageComposer::class, ['conversation' => $conversation->fresh()])
        ->assertDontSee('Enviar plantilla')
        ->set('body', 'Quedo a tu disposición.')
        ->call('sendMessage')
        ->assertHasNoErrors();

    expect(Message::where('conversation_id', $conversation->id)
        ->where('body', 'Quedo a tu disposición.')
        ->exists())->toBeTrue();
});

test('an expired WhatsApp chat accepts a template and records a rejection from Meta', function () {
    $this->freezeTime();
    Queue::fake([SendWhatsappMessage::class]);
    Http::preventStrayRequests();
    config()->set('services.whatsapp.phone_number_id', '123456');
    config()->set('services.whatsapp.access_token', 'test-token');
    $endpoint = 'https://graph.facebook.com/'.config('services.whatsapp.graph_api_version').'/123456/messages';
    Http::fake([$endpoint => Http::response(['error' => ['message' => 'Template unavailable']], 400)]);

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->active()->create(['assigned_operator_id' => $operator->id]);
    Message::factory()->inbound()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'received_at' => now()->subHours(24),
    ]);
    $template = ConversationStarterTemplate::factory()->create(['language' => 'es_ES']);

    Livewire::actingAs($operator)->test(MessageComposer::class, ['conversation' => $conversation])
        ->set('templateId', $template->id)
        ->call('sendTemplate')
        ->assertHasNoErrors();

    $message = $conversation->messages()->where('type', MessageType::Template)->sole();
    Queue::assertPushed(SendWhatsappMessage::class, fn ($job) => $job->messageId === $message->id);

    (new SendWhatsappMessage($message->id))->handle(app(WhatsAppClient::class));

    Http::assertSent(fn (Request $request) => $request['template'] === [
        'name' => $template->name,
        'language' => ['code' => 'es_ES'],
    ]);
    expect($message->fresh()->status)->toBe(MessageStatus::Failed);
    expect($message->fresh()->error_code)->toBe('400');
});

test('sending an outbound template reuses a closed thread and protects its history', function () {
    Queue::fake();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $other = User::factory()->withRole(UserRole::Operator)->create();
    $chat = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create(['title' => 'Sitges']);
    $template = ConversationStarterTemplate::where('name', 'general_info')->where('language', 'en')->sole();

    Livewire::actingAs($other)->test(StartConversation::class, ['contact' => $chat->contact])
        ->assertDontSee('Enviar plantilla')->set('templateId', $template->id)->call('sendTemplate')->assertForbidden();

    Livewire::actingAs($operator)->test(StartConversation::class, ['contact' => $chat->contact])
        ->set('templateId', $template->id)->call('sendTemplate')->assertRedirect(route('conversations.show', $chat));

    expect($chat->contact->conversations()->sole()->title)->toBe('Sitges')
        ->and($chat->fresh()->status)->toBe(ConversationStatus::Assigned)
        ->and($chat->messages()->sole()->type)->toBe(MessageType::Template);
});
