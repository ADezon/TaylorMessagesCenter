<?php

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\ConversationStatus;
use App\Enums\UserRole;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\Conversations\ConversationAssignmentService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function processInboundLanguageMessage(string $id, string $sender, ?string $text): Message
{
    $message = [
        'id' => $id,
        'from' => $sender,
        'type' => $text === null ? 'audio' : 'text',
        'timestamp' => '1700000000',
    ];

    if ($text !== null) {
        $message['text'] = ['body' => $text];
    }

    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode([
            'entry' => [['changes' => [['value' => ['messages' => [$message]]]]]],
        ], JSON_THROW_ON_ERROR),
    ]);

    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);

    expect($event->fresh()->isProcessed())->toBeTrue();

    return Message::query()->where('whatsapp_message_id', $id)->sole();
}

test('reliable text corrects the prefix fallback and shorter messages keep the text language', function () {
    config()->set('services.language_detector.url', 'http://detector.test');
    Http::preventStrayRequests();
    Http::fake([
        'http://detector.test/detect' => Http::sequence()
            ->push(['language' => null])
            ->push(['language' => 'es'])
            ->push(['language' => null]),
    ]);

    $first = processInboundLanguageMessage('wamid.lang-short', '447700900111', 'Hola');
    $conversation = Conversation::query()->findOrFail($first->conversation_id);

    expect($conversation->language())->toBe(ConversationLanguage::English)
        ->and($conversation->detected_language_source)->toBe(ConversationLanguageSource::PhonePrefix);
    expect(Conversation::forLanguage(ConversationLanguage::English)->sole()->id)->toBe($conversation->id);

    $spanish = 'Buenos días, me gustaría recibir información sobre las viviendas.';
    processInboundLanguageMessage('wamid.lang-text', '447700900111', $spanish);
    processInboundLanguageMessage('wamid.lang-reply', '447700900111', 'Ok');
    processInboundLanguageMessage('wamid.lang-text', '447700900111', $spanish);
    processInboundLanguageMessage('wamid.lang-audio', '447700900111', null);

    $conversation->refresh();

    expect($conversation->language())->toBe(ConversationLanguage::Spanish)
        ->and($conversation->detected_language_source)->toBe(ConversationLanguageSource::Text)
        ->and($conversation->contact->language)->toBeNull()
        ->and($conversation->messages()->count())->toBe(4);
    expect(Conversation::forLanguage(ConversationLanguage::Spanish)->sole()->id)->toBe($conversation->id);
    expect(Conversation::forLanguage(ConversationLanguage::English)->exists())->toBeFalse();

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request) => $request->data() === [
        'text' => $spanish,
        'languages' => array_column(ConversationLanguage::cases(), 'value'),
    ]);
});

test('the operator language wins when changed during detection and subsequent messages skip the detector', function () {
    config()->set('services.language_detector.url', 'http://detector.test');
    Http::preventStrayRequests();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create(['phone_number' => '+447700900112']);
    $conversation = Conversation::factory()->for($contact)->create([
        'status' => ConversationStatus::Assigned,
        'assigned_operator_id' => $operator->id,
        'detected_language' => ConversationLanguage::Spanish,
        'detected_language_source' => ConversationLanguageSource::Text,
    ]);
    $assignments = app(ConversationAssignmentService::class);

    Http::fake([
        'http://detector.test/detect' => function () use ($assignments, $conversation, $operator) {
            $assignments->markLanguage($operator, $conversation, ConversationLanguage::French);

            return Http::response(['language' => 'de']);
        },
    ]);

    processInboundLanguageMessage('wamid.lang-during-edit', '447700900112', 'Guten Tag, ich interessiere mich für dieses Haus.');
    processInboundLanguageMessage('wamid.lang-after-edit', '447700900112', 'Können Sie mir weitere Informationen senden?');

    $conversation->refresh();

    expect($conversation->language())->toBe(ConversationLanguage::French)
        ->and($conversation->detected_language)->toBe(ConversationLanguage::Spanish)
        ->and($conversation->messages()->count())->toBe(2);

    Http::assertSentCount(1);

    $assignments->markLanguage($operator, $conversation, null);

    expect($conversation->fresh()->language())->toBe(ConversationLanguage::Spanish);
});

test('an unreachable detector uses the contact language ahead of the country prefix', function () {
    config()->set('services.language_detector.url', 'http://detector.test');
    Http::preventStrayRequests();
    Http::fake(['http://detector.test/detect' => Http::failedConnection()]);
    $contact = Contact::factory()->create([
        'phone_number' => '351912345678',
        'language' => ConversationLanguage::French,
    ]);

    $message = processInboundLanguageMessage('wamid.lang-offline', $contact->phone_number, 'Bonjour, je souhaite visiter la maison.');
    $conversation = Conversation::query()->findOrFail($message->conversation_id);

    expect($conversation->language())->toBe(ConversationLanguage::French)
        ->and($conversation->detected_language)->toBe(ConversationLanguage::Portuguese);
    expect(Conversation::forLanguage(ConversationLanguage::French)->sole()->id)->toBe($conversation->id);
    expect(Conversation::forLanguage(ConversationLanguage::Portuguese)->exists())->toBeFalse();

    Http::assertSentCount(1);
});

test('an unsupported result uses the country prefix when it is available', function (string $sender, ?ConversationLanguage $expected) {
    config()->set('services.language_detector.url', 'http://detector.test');
    Http::preventStrayRequests();
    Http::fake(['http://detector.test/detect' => Http::response(['language' => 'it'])]);

    $message = processInboundLanguageMessage('wamid.lang-unsupported', $sender, 'Buongiorno, vorrei visitare la casa.');
    $conversation = Conversation::query()->findOrFail($message->conversation_id);

    expect($conversation->language())->toBe($expected)
        ->and($conversation->contact->phone_number)->toBe($sender);

    Http::assertSentCount(1);
})->with([
    'Sweden' => ['+46701234567', ConversationLanguage::Swedish],
    'unmapped prefix' => ['393331234567', null],
]);
