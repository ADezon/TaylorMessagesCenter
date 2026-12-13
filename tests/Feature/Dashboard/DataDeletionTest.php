<?php

use App\Enums\UserRole;
use App\Jobs\DownloadWhatsappMedia;
use App\Jobs\ProcessWhatsappWebhookEvent;
use App\Models\Attachment;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\Message;
use App\Models\Tag;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('guests and operators cannot access any deletion step', function (): void {
    $this->get(route('data-deletion.index'))->assertRedirect(route('login'));
    $this->post(route('data-deletion.preview'))->assertRedirect(route('login'));
    $this->delete(route('data-deletion.destroy'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create());
    $this->get(route('contacts.index'))->assertOk()->assertDontSee('Data deletion GDPR');
    $this->get(route('data-deletion.index'))->assertForbidden();
    $this->post(route('data-deletion.preview'))->assertForbidden();
    $this->delete(route('data-deletion.destroy'))->assertForbidden();
});

test('authorized staff see a read-only preview for an exact formatted phone match', function (UserRole $role): void {
    $this->actingAs(User::factory()->withRole($role)->create());
    $contact = Contact::factory()->create(['phone_number' => '+34 612-345-678', 'display_name' => '<script>alert(1)</script>']);

    $this->get(route('contacts.index'))->assertOk()->assertSee('Data deletion GDPR');
    $this->get(route('data-deletion.index'))->assertOk()->assertSee('Validar teléfono')->assertDontSee('Borrar datos');
    $this->post(route('data-deletion.preview'), ['phone' => '0034 (612) 345 678'])
        ->assertOk()->assertSee('Contacto encontrado')->assertSee($contact->display_name)
        ->assertDontSee($contact->display_name, false)->assertSee($contact->profile_name)
        ->assertSee($contact->phone_number)->assertSee('Borrar datos')->assertSee('name="verified"', false);

    $this->assertModelExists($contact);
})->with([UserRole::Admin, UserRole::Supervisor]);

test('invalid and partial numbers cannot select a contact', function (string $phone, string $message): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    Contact::factory()->create(['phone_number' => '34612345678']);

    $this->followingRedirects()->post(route('data-deletion.preview'), compact('phone'))
        ->assertOk()->assertSee($message)->assertDontSee('Borrar datos');
})->with([
    ['abc34612345678', 'Introduce un teléfono válido con prefijo internacional.'],
    ['123', 'Introduce un teléfono válido con prefijo internacional.'],
    ['612345678', 'No existe ningún contacto con ese teléfono.'],
]);

test('ambiguous matches across phone and WhatsApp identifiers are blocked', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    Contact::factory()->create(['phone_number' => '+34612345678']);
    Contact::factory()->create(['whatsapp_id' => '34612345678']);

    $this->post(route('data-deletion.preview'), ['phone' => '34612345678'])
        ->assertSessionHasErrors(['phone' => 'Hay varios contactos con ese número. Revisa las fichas antes de continuar.']);
});

test('a valid preview and explicit verification are required and cannot be replayed', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $contact = Contact::factory()->create();
    $url = route('data-deletion.destroy');
    $token = $this->post(route('data-deletion.preview'), ['phone' => $contact->phone_number])->viewData('token');

    $this->delete($url, compact('token'))->assertSessionHasErrors('phone');
    $this->delete($url, ['token' => $token, 'verified' => '1'])->assertSessionHasErrors('phone');
    $this->assertModelExists($contact);
});

test('a new preview invalidates the previous form and cannot delete the wrong contact', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $first = Contact::factory()->create();
    $second = Contact::factory()->create();
    $token = $this->post(route('data-deletion.preview'), ['phone' => $first->phone_number])->viewData('token');
    $this->post(route('data-deletion.preview'), ['phone' => $second->phone_number])->assertOk();

    $this->delete(route('data-deletion.destroy'), ['token' => $token, 'verified' => '1'])->assertSessionHasErrors('phone');

    $this->assertModelExists($first);
    $this->assertModelExists($second);
});

test('a changed contact or expired validation stops deletion', function (bool $expired): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $contact = Contact::factory()->create();
    $token = $this->post(route('data-deletion.preview'), ['phone' => $contact->phone_number])->viewData('token');
    if ($expired) {
        $this->travel(11)->minutes();
    } else {
        $contact->update(['display_name' => 'Otro titular']);
    }

    $this->delete(route('data-deletion.destroy'), ['token' => $token, 'verified' => '1'])->assertSessionHasErrors('phone');
    $this->assertModelExists($contact);
})->with([true, false]);

test('deletion removes only the verified contact and its data and reports the results without personal details', function (): void {
    $disk = Storage::fake('local');
    $user = User::factory()->withRole(UserRole::Supervisor)->create();
    $this->actingAs($user);
    $phone = '34612345678';
    $contact = Contact::factory()->create(['phone_number' => '+'.$phone, 'whatsapp_id' => $phone]);
    $conversation = Conversation::factory()->for($contact)->create();
    $message = Message::factory()->for($contact)->for($conversation)->create();
    $file = Attachment::factory()->for($message)->create();
    $disk->put($file->path, 'private');
    $tag = Tag::factory()->create();
    $contact->tags()->attach($tag);
    $conversation->tags()->attach($tag);
    $assignment = ConversationAssignment::create(['conversation_id' => $conversation->id, 'operator_id' => $user->id]);
    $unrelated = Contact::factory()->create(['phone_number' => $phone.'9']);
    $status = WhatsAppWebhookEvent::create(['payload_json' => deletionWebhook(['statuses' => [['id' => $message->whatsapp_message_id]]])]);
    $mixed = WhatsAppWebhookEvent::create([
        'payload_json' => deletionWebhook([
            'contacts' => [['wa_id' => $phone, 'profile' => ['name' => 'private']], ['wa_id' => $unrelated->phone_number]],
            'messages' => [['from' => $phone, 'body' => 'private'], ['from' => $unrelated->phone_number, 'body' => 'kept']],
            'statuses' => [['recipient_id' => '+'.$phone]],
        ]),
        'error_message' => 'private',
    ]);
    $token = $this->post(route('data-deletion.preview'), compact('phone'))->viewData('token');

    $response = $this->delete(route('data-deletion.destroy'), ['verified' => '1', 'token' => $token, 'contact_id' => $unrelated->id]);

    $response->assertRedirect(route('data-deletion.index'))->assertSessionHas('deletion_report', fn (array $report): bool => $report['rows']['Webhooks de WhatsApp'] === ['deleted' => 1, 'anonymized' => 1]
        && $report['files']['deleted'] === 1 && $report['rows']['Mensajes']['deleted'] === 1);
    $this->get(route('data-deletion.index'))->assertOk()->assertSee('Informe de la operación')->assertSee('Operación completada')
        ->assertDontSee($phone)->assertDontSee($contact->display_name);
    foreach ([$contact, $conversation, $assignment, $message, $file, $status] as $deleted) {
        $this->assertModelMissing($deleted);
    }
    $disk->assertMissing($file->path);
    $this->assertModelExists($user);
    $this->assertModelExists($tag);
    $this->assertModelExists($unrelated);
    $this->assertDatabaseMissing('contact_tag', ['contact_id' => $contact->id]);
    $this->assertDatabaseMissing('conversation_tag', ['conversation_id' => $conversation->id]);
    expect($mixed->refresh()->payload_json)->not->toContain('private')->toContain('kept', $unrelated->phone_number);
    expect($mixed->error_message)->toBeNull();
});

test('storage failures keep references for a retry and show an incomplete report', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $conversation = Conversation::factory()->create();
    $message = Message::factory()->for($conversation)->for($conversation->contact)->create();
    $file = Attachment::factory()->for($message)->create(['disk' => 'unavailable']);
    $token = $this->post(route('data-deletion.preview'), ['phone' => $conversation->contact->phone_number])->viewData('token');

    $this->followingRedirects()->delete(route('data-deletion.destroy'), ['token' => $token, 'verified' => '1'])
        ->assertOk()->assertSee('Borrado incompleto')->assertSee('con errores (1)');

    $this->assertModelExists($file);
    $this->assertModelExists($message);
    $this->assertModelExists($conversation->contact);
});

test('a foreign key preventing deletion leaves anonymous records with no message or contact details', function (): void {
    config()->set('database.connections.restricted', ['driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true]);

    DB::usingConnection('restricted', function (): void {
        $this->artisan('migrate', ['--database' => 'restricted', '--no-interaction' => true])->assertSuccessful();
        DB::statement('CREATE TABLE retained (message_id INTEGER REFERENCES messages(id) ON DELETE RESTRICT)');
        $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
        $conversation = Conversation::factory()->create();
        $contact = $conversation->contact;
        $message = Message::factory()->for($conversation)->for($contact)->create([
            'whatsapp_profile_name' => 'Private', 'error_message' => 'private', 'whatsapp_template_parameters' => ['private'],
        ]);
        $unrestricted = Message::factory()->for($conversation)->for($contact)->create();
        DB::table('retained')->insert(['message_id' => $message->id]);
        $token = $this->post(route('data-deletion.preview'), ['phone' => $contact->phone_number])->viewData('token');

        $this->delete(route('data-deletion.destroy'), ['token' => $token, 'verified' => '1'])
            ->assertSessionHas('deletion_report', fn (array $report): bool => $report['rows']['Contactos']['anonymized'] === 1 && $report['rows']['Mensajes']['anonymized'] === 1);

        $this->assertModelMissing($unrestricted);
        $this->assertDatabaseMissing('contacts', ['phone_number' => $contact->phone_number]);
        $this->assertDatabaseMissing('contacts', ['whatsapp_id' => $contact->whatsapp_id]);
        $this->assertDatabaseHas('contacts', ['id' => $contact->id, 'display_name' => null, 'profile_name' => null]);
        $this->assertDatabaseHas('messages', [
            'id' => $message->id, 'body' => null, 'whatsapp_message_id' => null, 'whatsapp_profile_name' => null,
            'error_message' => null, 'whatsapp_template_parameters' => null,
        ]);
        $this->assertDatabaseHas('conversations', ['id' => $conversation->id, 'status' => 'closed']);
    });
});

test('references shared with other contacts and unattributed mentions are preserved and flagged', function (): void {
    $this->actingAs(User::factory()->withRole(UserRole::Admin)->create());
    $disk = Storage::fake('local');
    $conversation = Conversation::factory()->create();
    $contact = $conversation->contact;
    $message = Message::factory()->for($conversation)->for($contact)->create();
    $file = Attachment::factory()->for($message)->create();
    $disk->put($file->path, 'shared');
    $other = Attachment::factory()->create(['path' => $file->path]);
    $mention = WhatsAppWebhookEvent::create(['payload_json' => deletionWebhook([
        'messages' => [['from' => '34900000000', 'body' => $contact->phone_number]],
    ])]);
    $token = $this->post(route('data-deletion.preview'), ['phone' => $contact->phone_number])->viewData('token');

    $this->followingRedirects()->delete(route('data-deletion.destroy'), ['token' => $token, 'verified' => '1'])
        ->assertOk()->assertSee('Revisión pendiente')->assertSee('#'.$mention->id)->assertSee('se conservan (1)');

    $this->assertModelExists($mention);
    $this->assertModelExists($other);
    $this->assertModelMissing($file);
    $disk->assertExists($file->path);
});

test('a webhook erased during language detection cannot recreate the contact', function (): void {
    config()->set('services.language_detector.url', 'http://detector.test');
    $phone = '34611111111';
    $event = WhatsAppWebhookEvent::create(['payload_json' => deletionWebhook([
        'messages' => [['from' => $phone, 'id' => 'wamid.removed', 'body' => 'private']],
    ])]);
    Http::preventStrayRequests();
    Http::fake(['http://detector.test/detect' => function () use ($event) {
        $event->delete();

        return Http::response(['language' => 'es']);
    }]);

    app()->call([new ProcessWhatsappWebhookEvent($event->id), 'handle']);

    $this->assertDatabaseMissing('contacts', ['phone_number' => $phone]);
    $this->assertDatabaseMissing('messages', ['whatsapp_message_id' => 'wamid.removed']);
});

test('media download cannot save an orphan after the message is erased', function (): void {
    $disk = Storage::fake('local');
    $message = Message::factory()->create(['whatsapp_media_id' => 'private-media']);
    config()->set('services.whatsapp.graph_api_version', 'v22.0');
    Http::preventStrayRequests();
    Http::fake([
        'https://graph.facebook.com/v22.0/private-media' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/private']),
        'https://lookaside.fbsbx.com/whatsapp_business/attachments/private' => function () use ($message) {
            $message->delete();

            return Http::response('private');
        },
    ]);

    app()->call([new DownloadWhatsappMedia($message->id), 'handle']);

    $this->assertModelMissing($message);
    expect($disk->allFiles())->toBeEmpty();
});

/** @param array<string, mixed> $value */
function deletionWebhook(array $value): string
{
    return json_encode(['entry' => [['changes' => [['value' => $value]]]]], JSON_THROW_ON_ERROR);
}
