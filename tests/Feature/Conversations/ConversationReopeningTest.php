<?php

use App\Enums\ConversationLanguage;
use App\Enums\ConversationStatus;
use App\Enums\MessageStatus;
use App\Enums\UserRole;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Jobs\SendOutOfHoursAutoReply;
use App\Jobs\SendWhatsappMessage;
use App\Livewire\Conversations\ConversationChat;
use App\Livewire\Conversations\ConversationInbox;
use App\Livewire\Conversations\MessageComposer;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationStarterTemplate;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\Conversations\ConversationAssignmentService;
use App\Services\WhatsApp\WhatsAppClient;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schedule;
use Livewire\Livewire;

function configureSpanishReopening(): void
{
    Setting::create([
        'key' => Setting::reopeningTemplateKey(ConversationLanguage::Spanish),
        'type' => 'json',
        'value' => json_encode([
            'metaLanguage' => 'es',
            'personalizedName' => 'response_es',
            'neutralName' => 'response_es_neutral',
        ], JSON_THROW_ON_ERROR),
    ]);
}

function processReopeningWebhook(string $whatsappId, CarbonInterface $receivedAt, ?string $profileName): void
{
    $value = [
        'messages' => [[
            'from' => '34600000001',
            'id' => $whatsappId,
            'type' => 'text',
            'text' => ['body' => 'Quería consultar por una promoción.'],
            'timestamp' => (string) $receivedAt->timestamp,
        ]],
        'contacts' => $profileName === null ? [] : [['wa_id' => '34600000001', 'profile' => ['name' => $profileName]]],
    ];

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(['entry' => [['changes' => [['value' => $value]]]]], JSON_THROW_ON_ERROR),
    ]);

    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);
}

test('an operator can take an expired out-of-hours chat and send its localized reopening template', function (?string $profileName, array $expectedTemplate) {
    $this->travelTo(Date::parse('2026-12-14 10:00:00', 'UTC'));
    BusinessHour::create([
        'weekday' => 1,
        'is_open' => true,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
    ]);
    Queue::fake([SendWhatsappMessage::class, SendOutOfHoursAutoReply::class]);
    Http::preventStrayRequests();
    config()->set('services.whatsapp.phone_number_id', '123456');
    config()->set('services.whatsapp.access_token', 'test-token');
    $endpoint = 'https://graph.facebook.com/'.config('services.whatsapp.graph_api_version').'/123456/messages';
    Http::fake([$endpoint => Http::response(['messages' => [['id' => 'wamid.reopened']]])]);

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create([
        'phone_number' => '+34600000001',
        'profile_name' => 'Nombre antiguo',
        'display_name' => 'Alias local',
        'language' => ConversationLanguage::Spanish,
    ]);
    processReopeningWebhook('wamid.original', now()->subHours(25), $profileName);

    $conversation = $contact->conversations()->sole();
    expect($conversation->started_out_of_hours)->toBeTrue();
    expect($conversation->messages()->sole()->whatsapp_profile_name)->toBe($profileName);
    Queue::assertNotPushed(SendOutOfHoursAutoReply::class);

    Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->call('setFilter', 'out_of_hours')
        ->assertSee('Alias local')
        ->call('openConversation', $conversation->id)
        ->assertSet('selectedConversationId', $conversation->id)
        ->call('takeConversation', $conversation->id)
        ->assertSet('filter', 'mine');

    $composer = Livewire::test(MessageComposer::class, ['conversation' => $conversation->fresh()])
        ->assertSee('Reabrir conversación')
        ->assertSee('Ventana de WhatsApp vencida')
        ->assertSee('Marca el idioma del chat')
        ->assertDontSee('Enviar plantilla')
        ->set('body', 'Mensaje libre')
        ->call('sendMessage')
        ->assertHasErrors('reopen');

    $starter = ConversationStarterTemplate::where('name', 'general_info')->sole();
    $composer->set('templateId', $starter->id)->call('sendTemplate')->assertHasErrors('reopen');
    $composer->call('reopenConversation')->assertHasErrors('reopen');

    Livewire::test(ConversationChat::class, ['conversation' => $conversation->fresh()])
        ->call('markLanguage', 'es')
        ->assertHasNoErrors();
    $composer->call('$refresh')->assertSee('Falta configurar las plantillas de reinicio');

    configureSpanishReopening();
    $composer->call('reopenConversation')->assertHasNoErrors('reopen')
        ->assertSee('Enviando la plantilla de reapertura.');
    $composer->call('reopenConversation')->assertHasErrors('reopen');

    $outbound = $conversation->messages()->whereNotNull('reopening_for_message_id')->sole();
    Queue::assertPushed(SendWhatsappMessage::class, 1);
    expect($outbound->reopening_for_message_id)->toBe($conversation->latestIncomingMessage->id);

    (new SendWhatsappMessage($outbound->id))->handle(app(WhatsAppClient::class));

    Http::assertSent(fn (Request $request) => $request->url() === $endpoint && $request['template'] === $expectedTemplate);
    expect($outbound->fresh()->status)->toBe(MessageStatus::Sent);
    $composer->call('$refresh')->assertSee('Esperando la respuesta del contacto');
    $composer->call('reopenConversation')->assertHasErrors('reopen');

    processReopeningWebhook('wamid.reply', now(), $profileName);
    $composer->call('$refresh')->assertDontSee('Reabrir conversación')
        ->set('body', 'Ya puedo responder a tu consulta.')
        ->call('sendMessage')
        ->assertHasNoErrors('body');

    expect($conversation->messages()->where('body', 'Ya puedo responder a tu consulta.')->exists())->toBeTrue();
    expect($contact->conversations()->count())->toBe(1);
})->with([
    'named profile' => ['Ana Pérez', [
        'name' => 'response_es',
        'language' => ['code' => 'es'],
        'components' => [[
            'type' => 'body',
            'parameters' => [['type' => 'text', 'parameter_name' => 'name', 'text' => 'Ana Pérez']],
        ]],
    ]],
    'missing profile' => [null, ['name' => 'response_es_neutral', 'language' => ['code' => 'es']]],
]);

test('reopening requires the assigned operator and a closed WhatsApp window', function () {
    $this->freezeTime();
    configureSpanishReopening();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $conversation = Conversation::factory()->outOfHours()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Assigned,
        'manual_language' => ConversationLanguage::Spanish,
    ]);
    Message::factory()->inbound()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'received_at' => now()->subHours(2),
    ]);
    Message::factory()->inbound()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'received_at' => now()->subHours(28),
    ]);

    Livewire::actingAs($supervisor)->test(MessageComposer::class, ['conversation' => $conversation])
        ->call('reopenConversation')->assertForbidden();

    Livewire::actingAs($operator)->test(MessageComposer::class, ['conversation' => $conversation])
        ->assertDontSee('Reabrir conversación')
        ->call('reopenConversation')
        ->assertHasErrors('reopen');

    expect($conversation->messages()->whereNotNull('reopening_for_message_id')->exists())->toBeFalse();
});

test('a failed reopening can be retried, and a queued reopening is skipped after the customer replies', function () {
    $this->freezeTime();
    configureSpanishReopening();
    Queue::fake([SendWhatsappMessage::class]);
    Http::preventStrayRequests();
    config()->set('services.whatsapp.phone_number_id', '123456');
    config()->set('services.whatsapp.access_token', 'test-token');
    $endpoint = 'https://graph.facebook.com/'.config('services.whatsapp.graph_api_version').'/123456/messages';
    Http::fake([$endpoint => Http::response(['error' => ['message' => 'Template unavailable']], 400)]);

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->outOfHours()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Assigned,
        'manual_language' => ConversationLanguage::Spanish,
    ]);
    $incoming = Message::factory()->inbound()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'received_at' => now()->subHours(24),
    ]);

    $composer = Livewire::actingAs($operator)->test(MessageComposer::class, ['conversation' => $conversation]);
    $composer->call('reopenConversation')->assertHasNoErrors();
    $firstAttempt = $conversation->messages()->where('reopening_for_message_id', $incoming->id)->sole();
    (new SendWhatsappMessage($firstAttempt->id))->handle(app(WhatsAppClient::class));
    expect($firstAttempt->fresh()->status)->toBe(MessageStatus::Failed);

    $composer->call('$refresh')->assertSee('Reintentar reapertura')->call('reopenConversation')->assertHasNoErrors();
    $retry = $conversation->messages()
        ->where('reopening_for_message_id', $incoming->id)
        ->whereKeyNot($firstAttempt->id)
        ->sole();

    Message::factory()->inbound()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'received_at' => now(),
    ]);
    (new SendWhatsappMessage($retry->id))->handle(app(WhatsAppClient::class));

    Http::assertSentCount(1);
    expect($retry->fresh()->error_code)->toBe('reopening_superseded');
});

test('automatic closure keeps unattended out-of-hours chats available after a weekend', function () {
    $lastMessageAt = now()->subDays(3);
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $outside = Conversation::factory()->outOfHours()->create(['last_message_at' => $lastMessageAt]);
    $ordinary = Conversation::factory()->create(['last_message_at' => $lastMessageAt]);
    $answered = Conversation::factory()->outOfHours()->create(['last_message_at' => $lastMessageAt]);
    Message::factory()->outbound()->for($answered)->create([
        'contact_id' => $answered->contact_id,
        'sent_at' => $lastMessageAt,
    ]);

    $assignments = app(ConversationAssignmentService::class);
    $assignments->take($operator, $outside);
    $assignments->release($operator, $outside);

    collect(Schedule::events())->firstWhere('description', 'Close inactive conversations')->run(app());

    expect($outside->fresh()->isClosed())->toBeFalse();
    expect($ordinary->fresh()->isClosed())->toBeTrue();
    expect($answered->fresh()->isClosed())->toBeTrue();
});
