<?php

use App\Enums\ConversationLanguage;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Livewire\Conversations\ConversationChat;
use App\Livewire\Conversations\ConversationInbox;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Livewire\Livewire;

test('conversation inbox opens on my chats by default', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $assigned = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Assigned,
    ]);
    $pending = Conversation::factory()->pending()->create();

    $this->actingAs($operator)->get(route('conversations.index'))
        ->assertOk()
        ->assertSee(route('conversations.show', $assigned))
        ->assertDontSee(route('conversations.show', $pending));
});

test('unauthenticated user is redirected from conversation inbox', function () {
    $response = $this->get(route('conversations.index'));

    $response->assertRedirect(route('login'));
});

test('inbox shows pending conversations', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    $component = Livewire::actingAs($operator)->test('conversations.conversation-inbox')
        ->call('setFilter', 'pending');

    $component->assertSee($conversation->contact->display_name ?? $conversation->contact->phone_number);
});

test('inbox prefixes an incoming message preview with the WhatsApp profile name', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    $conversation->contact->update(['display_name' => 'Nombre en contactos', 'profile_name' => 'Marta']);

    Message::create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'direction' => MessageDirection::Inbound,
        'origin' => MessageOrigin::Customer,
        'type' => MessageType::Text,
        'body' => 'Ultimo mensaje visible',
        'status' => MessageStatus::Received,
    ]);

    $component = Livewire::actingAs($operator)
        ->test('conversations.conversation-inbox')
        ->call('setFilter', 'pending');

    expect($component->html())->toMatch('/Marta:<\/span>\s+Ultimo mensaje visible/u');
});

test('inbox shows conversations assigned to operator in my chats tab', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Assigned,
    ]);

    Message::factory()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::Operator,
        'body' => 'Respuesta de atención',
    ]);

    $component = Livewire::actingAs($operator)
        ->test('conversations.conversation-inbox')
        ->call('setFilter', 'mine');

    $component->assertSee($conversation->contact->display_name ?? $conversation->contact->phone_number);
    expect($component->html())->toMatch('/Operador:<\/span>\s+Respuesta de atención/u');
});

test('operator can take a pending conversation from inbox', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    $component = Livewire::actingAs($operator)
        ->test('conversations.conversation-inbox')
        ->call('setFilter', 'pending')
        ->call('takeConversation', $conversation->id);

    $conversation->refresh();
    expect($conversation->assigned_operator_id)->toBe($operator->id);
    expect($conversation->status)->toBe(ConversationStatus::Assigned);
});

test('inbox filter tabs switch correctly', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $component = Livewire::actingAs($operator)
        ->test('conversations.conversation-inbox')
        ->call('setFilter', 'mine')
        ->assertSet('filter', 'mine')
        ->call('setFilter', 'out_of_hours')
        ->assertSet('filter', 'out_of_hours')
        ->call('setFilter', 'pending')
        ->assertSet('filter', 'pending');
});

test('operator can find and open the history of a conversation after closing it', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->active()->for($operator, 'assignedOperator')->create();
    $messages = Message::factory()->inbound()->for($conversation)->state(['contact_id' => $conversation->contact_id]);
    $messages->create(['body' => 'Primer mensaje de la conversación']);
    $messages->create(['body' => 'Último mensaje de la conversación']);

    Livewire::actingAs($operator)->test(ConversationChat::class, ['conversation' => $conversation])
        ->call('closeConversation');

    Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->assertSee('Cerradas')
        ->assertDontSeeHtml('href="'.route('conversations.show', $conversation).'"')
        ->call('setFilter', 'closed')
        ->assertSeeHtml('href="'.route('conversations.show', $conversation).'"')
        ->assertDontSee('Primer mensaje de la conversación')
        ->call('openConversation', $conversation->id)
        ->assertSet('selectedConversationId', $conversation->id)
        ->assertSee('Primer mensaje de la conversación')
        ->assertDontSeeHtml('wire:click="closeConversation"');

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Closed);
});

test('direct links to closed conversations open the closed tab', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create();

    $this->actingAs($operator)->get(route('conversations.show', $conversation))
        ->assertOk()
        ->assertSeeHtml('aria-current="true"')
        ->assertSeeHtml('href="'.route('conversations.show', $conversation).'"');
});

test('closed tab hides conversations assigned to other operators from an operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();
    $otherConversation = Conversation::factory()->closed()->for($otherOperator, 'assignedOperator')->create();
    $unassigned = Conversation::factory()->closed()->create();
    $active = Conversation::factory()->active()->for($operator, 'assignedOperator')->create();

    Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->call('setFilter', 'closed')
        ->assertDontSeeHtml('href="'.route('conversations.show', $otherConversation).'"')
        ->assertDontSeeHtml('href="'.route('conversations.show', $unassigned).'"')
        ->assertDontSeeHtml('href="'.route('conversations.show', $active).'"')
        ->call('openConversation', $otherConversation->id)
        ->assertForbidden();

    $this->actingAs($operator)->get(route('conversations.show', $otherConversation))->assertForbidden();
});

test('closed tab lists all closed conversations for users with supervisory access', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();
    $unassigned = Conversation::factory()->closed()->create();

    Livewire::actingAs($user)->test(ConversationInbox::class)
        ->call('setFilter', 'closed')
        ->assertSeeHtml('href="'.route('conversations.show', $unassigned).'"');
})->with([UserRole::Admin, UserRole::Supervisor]);

test('closed tab paginates history and resets the page when filtering', function (string $filter, string $value) {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $history = Conversation::factory()->closed()->for($operator, 'assignedOperator');
    $oldest = $history->create(['last_message_at' => now()->subDay()]);
    $newest = $history->for(Contact::factory()->state(['display_name' => 'Cliente localizado']))
        ->create(['manual_language' => ConversationLanguage::French]);
    $history->count(24)->create();

    Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->call('setFilter', 'closed')
        ->assertDontSeeHtml('href="'.route('conversations.show', $oldest).'"')
        ->call('nextPage')
        ->assertSeeHtml('href="'.route('conversations.show', $oldest).'"')
        ->set($filter, $value)
        ->assertSeeHtml('href="'.route('conversations.show', $newest).'"')
        ->assertDontSeeHtml('href="'.route('conversations.show', $oldest).'"');
})->with([
    'search' => ['search', 'Cliente localizado'],
    'language' => ['languageFilter', 'fr'],
]);

test('inbox refreshes from realtime conversation events', function () {
    expect((new ConversationInbox)->getListeners())->toMatchArray([
        'echo-private:conversations,NewIncomingConversation' => '$refresh',
        'echo-private:conversations,NewIncomingMessage' => '$refresh',
        'echo-private:conversations,ConversationTaken' => '$refresh',
        'echo-private:conversations,ConversationClosed' => '$refresh',
    ]);
});

test('inbox distinguishes automatic replies from operator messages', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    Message::factory()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'direction' => MessageDirection::Outbound,
        'origin' => MessageOrigin::System,
        'body' => 'Acuse de recibo',
    ]);

    $component = Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->call('setFilter', 'pending')
        ->assertDontSee('Operador:');

    expect($component->html())->toMatch('/Automático:<\/span>\s+Acuse de recibo/u');
});

test('inbox counts each unread inbound message and opens the chat in the same component', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->pending()->for($contact)->create();
    $incoming = Message::factory()->inbound()->count(2)->for($conversation)->for($contact)->create();
    $reply = Message::factory()->outbound()->for($conversation)->for($contact)->create();
    $otherConversation = Conversation::factory()->closed()->create();
    $other = Message::factory()->inbound()->for($otherConversation)->create([
        'contact_id' => $otherConversation->contact_id,
    ]);

    $inbox = Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->call('setFilter', 'pending')
        ->assertSeeHtml('aria-label="2 mensajes sin leer"')
        ->call('openConversation', $conversation->id)
        ->assertSet('selectedConversationId', $conversation->id)
        ->assertSeeHtml('data-unread-message="'.$incoming[0]->id.'"')
        ->assertSeeHtml('data-unread-message="'.$incoming[1]->id.'"');

    $chat = Livewire::actingAs($operator)->test(ConversationChat::class, ['conversation' => $conversation])
        ->call('markMessagesRead', [$incoming[0]->id, $reply->id, $other->id])
        ->assertDispatched('conversation-changed')
        ->assertDontSeeHtml('data-unread-message="'.$incoming[0]->id.'"')
        ->assertSeeHtml('data-unread-message="'.$incoming[1]->id.'"');

    expect($incoming[0]->fresh()->read_at)->not->toBeNull();
    expect($incoming[1]->fresh()->read_at)->toBeNull();
    expect($reply->fresh()->read_at)->toBeNull();
    expect($other->fresh()->read_at)->toBeNull();

    $inbox->dispatch('conversation-changed')->assertSeeHtml('aria-label="1 mensaje sin leer"');

    $chat->call('markMessagesRead', [$incoming[1]->id]);
    $inbox->dispatch('conversation-changed')->assertDontSee('1 mensaje sin leer');
});

test('inbox filters by message preview and inherits the contact language', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $contact = Contact::factory()->create(['display_name' => 'Cliente francófono', 'language' => ConversationLanguage::French]);
    $conversation = Conversation::factory()->pending()->for($contact)->create();
    Message::factory()->for($conversation)->for($contact)->create(['body' => 'Rendez-vous demain']);
    $other = Conversation::factory()->pending()->create();

    Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->call('setFilter', 'pending')
        ->set('search', 'rendez-vous')
        ->assertSee($contact->display_name)
        ->assertDontSee($other->contact->display_name)
        ->set('languageFilter', 'de')
        ->assertDontSee($contact->display_name)
        ->set('languageFilter', 'fr')
        ->assertSee($contact->display_name);
});

test('inbox cannot open a chat assigned to another operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $otherOperator->id,
        'status' => ConversationStatus::Assigned,
    ]);

    $this->actingAs($operator)->get(route('conversations.show', $conversation))->assertForbidden();

    Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->call('openConversation', $conversation->id)
        ->assertForbidden();
});
