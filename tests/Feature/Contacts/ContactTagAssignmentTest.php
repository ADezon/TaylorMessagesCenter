<?php

use App\Enums\UserRole;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Models\Contact;
use App\Models\Tag;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use App\Services\Conversations\ConversationService;
use App\Services\Messages\MessageService;
use App\Services\WhatsApp\WhatsAppWebhookParser;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

beforeEach(function () {
    Bus::fake();
    config()->set('services.whatsapp.app_secret', 'test_secret');
});

function webhookPayloadWithProfile(string $phone, string $name, string $wamid = 'wamid.tagtest'): array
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
                            'contacts' => [
                                ['wa_id' => $phone, 'profile' => ['name' => $name]],
                            ],
                            'messages' => [
                                [
                                    'from' => $phone,
                                    'id' => $wamid,
                                    'text' => ['body' => 'Hola'],
                                    'type' => 'text',
                                    'timestamp' => '1700000000',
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

function processWebhook(array $payload): void
{
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode($payload),
    ]);

    (new ProcessWhatsappWebhookEvent($event->id))->handle(
        app(WhatsAppWebhookParser::class),
        app(ConversationService::class),
        app(MessageService::class),
    );
}

test('new contact from webhook receives the Cliente tag automatically', function () {
    $tag = Tag::factory()->create(['slug' => 'cliente', 'name' => 'Cliente']);

    processWebhook(webhookPayloadWithProfile('34600000000', 'Ana García'));

    $contact = Contact::where('phone_number', '34600000000')->first();
    expect($contact)->not->toBeNull();
    expect($contact->tags->pluck('id'))->toContain($tag->id);
});

test('existing contact does not get the Cliente tag re-added if removed manually', function () {
    $tag = Tag::factory()->create(['slug' => 'cliente', 'name' => 'Cliente']);
    $contact = Contact::factory()->create(['phone_number' => '34600000000', 'whatsapp_id' => '34600000000']);
    $contact->tags()->attach($tag->id);
    $contact->tags()->detach($tag->id);

    processWebhook(webhookPayloadWithProfile('34600000000', 'Ana García'));

    $contact->refresh();
    expect($contact->tags()->where('tags.id', $tag->id)->exists())->toBeFalse();
});

test('webhook creates the Cliente tag if it does not exist', function () {
    expect(Tag::where('slug', 'cliente')->exists())->toBeFalse();

    processWebhook(webhookPayloadWithProfile('34600000000', 'Ana García'));

    expect(Tag::where('slug', 'cliente')->exists())->toBeTrue();
});

test('pivot composite key prevents duplicate associations', function () {
    $tag = Tag::factory()->create(['slug' => 'cliente', 'name' => 'Cliente']);
    $contact = Contact::factory()->create();

    $contact->tags()->syncWithoutDetaching([$tag->id]);
    $contact->tags()->syncWithoutDetaching([$tag->id]);

    expect($contact->tags()->count())->toBe(1);
});

test('admin can assign a tag to a single contact', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $contact = Contact::factory()->create();
    $tag = Tag::factory()->create();

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->set('selectedContacts', [$contact->id]);
    $component->set('selectedTags', [$tag->id]);
    $component->call('assignTags');

    expect($contact->tags()->pluck('tags.id'))->toContain($tag->id);
});

test('admin can assign a tag to all contacts on the page', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $contacts = Contact::factory()->count(3)->create();
    $tag = Tag::factory()->create();

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->set('selectPage', true);
    $component->set('selectedTags', [$tag->id]);
    $component->call('assignTags');

    foreach ($contacts as $contact) {
        expect($contact->tags()->pluck('tags.id'))->toContain($tag->id);
    }
});

test('admin can assign a tag to all filtered results spanning multiple pages', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $contacts = Contact::factory()->count(20)->create(['display_name' => 'Filtrado']);
    Contact::factory()->count(3)->create(['display_name' => 'Otro']);
    $tag = Tag::factory()->create();

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->set('search', 'Filtrado');
    $component->set('selectAllFiltered', true);
    $component->set('selectedTags', [$tag->id]);
    $component->call('assignTags');

    foreach ($contacts as $contact) {
        expect($contact->tags()->pluck('tags.id'))->toContain($tag->id);
    }

    $untagged = Contact::where('display_name', 'Otro')->get();
    foreach ($untagged as $contact) {
        expect($contact->tags()->count())->toBe(0);
    }
});

test('contacts can be filtered by tag', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $tag = Tag::factory()->create(['name' => 'VIP']);
    $tagged = Contact::factory()->create(['display_name' => 'Cliente VIP']);
    $untagged = Contact::factory()->create(['display_name' => 'Cliente Normal']);
    $tagged->tags()->attach($tag->id);

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->set('tagFilter', $tag->id);

    $component->assertSee('Cliente VIP');
    $component->assertDontSee('Cliente Normal');
});

test('admin can remove a tag from a contact', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $contact = Contact::factory()->create();
    $tag = Tag::factory()->create();
    $contact->tags()->attach($tag->id);

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->call('removeTag', $contact->id, $tag->id);

    expect($contact->tags()->count())->toBe(0);
});

test('deleting a tag detaches it from contacts', function () {
    $contact = Contact::factory()->create();
    $tag = Tag::factory()->create();
    $contact->tags()->attach($tag->id);

    $tag->delete();

    expect($contact->tags()->count())->toBe(0);
});

test('operator can assign tags to contacts', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create();
    $tag = Tag::factory()->create();

    $component = Livewire::actingAs($operator)->test('contacts.contact-inbox');
    $component->set('selectedContacts', [$contact->id]);
    $component->set('selectedTags', [$tag->id]);
    $component->call('assignTags');

    expect($contact->tags()->pluck('tags.id'))->toContain($tag->id);
});

test('operator can remove tags from contacts', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create();
    $tag = Tag::factory()->create();
    $contact->tags()->attach($tag->id);

    $component = Livewire::actingAs($operator)->test('contacts.contact-inbox');
    $component->call('removeTag', $contact->id, $tag->id);

    expect($contact->tags()->count())->toBe(0);
});

test('operator can create contacts', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $tag = Tag::factory()->create();

    $component = Livewire::actingAs($operator)->test('contacts.contact-inbox');
    $component->call('create');
    $component->set('createPhoneNumber', '+34600000099');
    $component->set('createDisplayName', 'Creado por Operador');
    $component->set('createTags', [$tag->id]);
    $component->call('store');

    $contact = Contact::where('phone_number', '+34600000099')->first();
    expect($contact)->not->toBeNull();
    expect($contact->display_name)->toBe('Creado por Operador');
    expect($contact->tags->pluck('id'))->toContain($tag->id);
});
