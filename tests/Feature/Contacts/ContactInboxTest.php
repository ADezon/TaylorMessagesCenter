<?php

use App\Enums\UserRole;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Livewire\Livewire;

test('admin can access contacts page', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $response = $this->actingAs($admin)->get(route('contacts.index'));

    $response->assertOk();
});

test('supervisor can access contacts page', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $response = $this->actingAs($supervisor)->get(route('contacts.index'));

    $response->assertOk();
});

test('operator can access contacts page and sees all contacts', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();

    $ownContact = Contact::factory()->create(['display_name' => 'Contacto Propio']);
    $otherContact = Contact::factory()->create(['display_name' => 'Contacto Ajeno']);

    Conversation::factory()->active()->create([
        'contact_id' => $ownContact->id,
        'assigned_operator_id' => $operator->id,
    ]);

    Conversation::factory()->active()->create([
        'contact_id' => $otherContact->id,
        'assigned_operator_id' => $otherOperator->id,
    ]);

    $component = Livewire::actingAs($operator)->test('contacts.contact-inbox');

    $component->assertSee('Contacto Propio');
    $component->assertSee('Contacto Ajeno');
});

test('admin sees all contacts', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $contactA = Contact::factory()->create(['display_name' => 'Contacto A']);
    $contactB = Contact::factory()->create(['display_name' => 'Contacto B']);

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');

    $component->assertSee($contactA->display_name);
    $component->assertSee($contactB->display_name);
});

test('search filters contacts by name or phone', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    Contact::factory()->create(['display_name' => 'VIP', 'phone_number' => '+34600000001']);
    Contact::factory()->create(['display_name' => 'Regular', 'phone_number' => '+34600000002']);

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->set('search', 'VIP');

    $component->assertSee('VIP');
    $component->assertDontSee('Regular');

    $component->set('search', '600000002');

    $component->assertSee('Regular');
    $component->assertDontSee('VIP');
});

test('stats show total contacts and new this week', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    Contact::factory()->count(5)->create();
    Contact::factory()->count(2)->create(['first_seen_at' => now()->subMonth()]);

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');

    $component->assertSee('7');
    $component->assertSee('5');
});

test('admin can edit display name without modifying identity fields', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $contact = Contact::factory()->create([
        'display_name' => 'Original',
        'profile_name' => 'Perfil Meta',
        'phone_number' => '+34600000001',
        'whatsapp_id' => '+34600000001',
    ]);

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->call('edit', $contact->id);
    $component->assertSet('editing', true);
    $component->assertSet('editingId', $contact->id);
    $component->set('editDisplayName', 'Alias Local');
    $component->call('save');
    $component->assertSet('editing', false);
    $component->assertSet('editingId', null);

    $contact->refresh();
    expect($contact->display_name)->toBe('Alias Local');
    expect($contact->profile_name)->toBe('Perfil Meta');
    expect($contact->phone_number)->toBe('+34600000001');
    expect($contact->whatsapp_id)->toBe('+34600000001');
});

test('admin can delete contact and cascades conversations and messages', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->active()->create(['contact_id' => $contact->id]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
    ]);

    $component = Livewire::actingAs($admin)->test('contacts.contact-inbox');
    $component->call('confirmDelete', $contact->id);
    $component->assertSet('deleteConversationsCount', 1);
    $component->assertSet('deleteMessagesCount', 1);
    $component->call('delete');

    expect(Contact::find($contact->id))->toBeNull();
    expect(Conversation::find($conversation->id))->toBeNull();
    expect(Message::find($message->id))->toBeNull();
});

test('operator can edit contacts with assigned conversations', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create();
    Conversation::factory()->active()->create([
        'contact_id' => $contact->id,
        'assigned_operator_id' => $operator->id,
    ]);

    $component = Livewire::actingAs($operator)->test('contacts.contact-inbox');
    $component->call('edit', $contact->id);
    $component->set('editDisplayName', 'Nombre Operador');
    $component->call('save');

    $contact->refresh();
    expect($contact->display_name)->toBe('Nombre Operador');
});

test('operator cannot delete contacts', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create();
    Conversation::factory()->active()->create([
        'contact_id' => $contact->id,
        'assigned_operator_id' => $operator->id,
    ]);

    $component = Livewire::actingAs($operator)->test('contacts.contact-inbox');

    $component->call('confirmDelete', $contact->id)->assertStatus(403);
});

test('operator can view any contact', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create(['display_name' => 'Contacto Ajeno']);

    $component = Livewire::actingAs($operator)->test('contacts.contact-inbox');
    $component->call('view', $contact->id);

    $component->assertSet('viewingId', $contact->id);
});
