<?php

use App\Enums\ConversationLanguage;
use App\Enums\ConversationLanguageSource;
use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Events\ConversationUpdated;
use App\Livewire\Contacts\ContactInbox;
use App\Livewire\Conversations\ConversationChat;
use App\Livewire\Conversations\ConversationInbox;
use App\Models\Attachment;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\User;
use App\Services\Conversations\ConversationAssignmentService;
use App\Services\Messages\MessageService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

test('operator can view conversation chat page', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
    ]);

    Message::factory()->inbound()->for($conversation)->create(['contact_id' => $conversation->contact_id]);

    $response = $this->actingAs($operator)->get(route('conversations.show', $conversation));

    $response->assertOk()
        ->assertSee('Bandeja de conversaciones')
        ->assertSee('Ficha del contacto')
        ->assertSee('Saludo')
        ->assertDontSee('Planos');
});

test('chat component loads messages', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
    ]);

    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
        'body' => 'Hola, necesito ayuda',
    ]);

    $component = Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation]);

    $component->assertSee('Hola, necesito ayuda');
});

test('chat shows one date separator per local day when older messages are loaded', function (): void {
    $this->travelTo(Date::parse('2026-12-12 12:00:00', 'Europe/Madrid'));
    Setting::query()->updateOrCreate(['key' => 'default_timezone'], ['value' => 'Europe/Madrid', 'type' => 'string']);

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $operator->id]);
    $messages = Message::factory()->inbound()->for($conversation)->state(['contact_id' => $conversation->contact_id]);

    $messages->count(100)->create(['created_at' => '2026-12-12 09:00:00']);
    $messages->create(['created_at' => '2026-12-11 23:15:00', 'body' => 'Primer mensaje de hoy']);
    $messages->create(['created_at' => '2026-12-11 18:00:00', 'body' => 'Mensaje del día anterior']);
    $messages->create(['created_at' => '2026-12-08 12:00:00', 'body' => 'Mensaje de la semana pasada']);

    $chat = Livewire::actingAs($operator)->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->assertSee('Cargar mensajes anteriores')
        ->assertSeeHtml('<time datetime="2026-12-12"')
        ->assertDontSeeHtml('<time datetime="2026-12-11"');

    $chat->call('loadOlderMessages')
        ->assertSee('Primer mensaje de hoy')
        ->assertSeeHtml('>00:15</time>')
        ->assertDontSee('Cargar mensajes anteriores');

    preg_match_all('/<time datetime="(\d{4}-\d{2}-\d{2})"[^>]*>\s*([^<]+?)\s*<\/time>/', $chat->html(), $separators);

    expect($separators[1])->toBe(['2026-12-08', '2026-12-11', '2026-12-12'])
        ->and($separators[2])->toBe(['08/12/2026', 'Ayer', 'Hoy']);
});

test('operator can close a conversation from chat', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Active,
    ]);

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->call('closeConversation');

    $conversation->refresh();
    expect($conversation->status)->toBe(ConversationStatus::Closed);
    expect($conversation->closed_by)->toBe($operator->id);
});

test('operator can reopen their closed chat and continue from my chats', function () {
    $this->freezeSecond();
    Event::fake([ConversationUpdated::class]);
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create(['last_message_at' => now()->subDays(3)]);
    $message = Message::factory()->inbound()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'body' => 'Consulta anterior',
    ]);
    $assignments = app(ConversationAssignmentService::class);
    $assignments->take($operator, $conversation);
    $closed = $assignments->close($conversation, $operator);

    $inbox = Livewire::actingAs($operator)->test(ConversationInbox::class, ['conversation' => $closed])
        ->assertSet('filter', 'closed');

    Livewire::actingAs($operator)->test(ConversationChat::class, ['conversation' => $closed])
        ->assertSee('Reabrir conversación')
        ->call('reopenClosedConversation')
        ->assertHasNoErrors()
        ->assertDispatched('chat-reopened', conversationId: $conversation->id)
        ->assertDontSeeHtml('wire:click="reopenClosedConversation"')
        ->assertSee($message->body);

    $inbox->dispatch('chat-reopened', conversationId: $conversation->id)
        ->assertSet('filter', 'mine')
        ->assertSet('selectedConversationId', $conversation->id)
        ->assertSeeHtml('href="'.route('conversations.show', $conversation).'"');

    $this->assertDatabaseHas('conversations', [
        'id' => $conversation->id,
        'status' => ConversationStatus::Assigned->value,
        'assigned_operator_id' => $operator->id,
        'closed_at' => null,
        'closed_by' => null,
        'last_message_at' => $conversation->last_message_at,
        'reopened_at' => now(),
    ]);
    expect($conversation->assignments()->count())->toBe(2);
    expect($conversation->assignments()->whereNull('closed_at')->count())->toBe(1);
    Event::assertDispatched(ConversationUpdated::class, fn ($event) => $event->conversationId === $conversation->id);
});

test('operator cannot reopen another operators closed conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create();

    $chat = Livewire::actingAs($operator)->test(ConversationChat::class, ['conversation' => $conversation]);
    $this->actingAs($otherOperator);

    $chat->call('reopenClosedConversation')->assertForbidden();

    expect($conversation->fresh()->status)->toBe(ConversationStatus::Closed);
    expect($conversation->assignments()->exists())->toBeFalse();
});

test('admin can open the active conversation using a legacy closed chat link', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $open = Conversation::factory()->active()->for($operator, 'assignedOperator')->create(['title' => 'Ático de Sitges']);
    DB::table('conversation_periods')->insert(['conversation_id' => $open->id, 'legacy_conversation_id' => 999999]);

    $this->actingAs($admin)->get(route('conversations.show', 999999))->assertOk()
        ->assertSee('Ático de Sitges')->assertDontSee('Reabrir conversación')->assertDontSee('Liberar');
});

test('admin sees the active conversation after an operator reopens it without sending a message', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $closed = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create();
    $link = 'href="'.route('conversations.show', $closed).'"';
    $inbox = Livewire::actingAs($admin)->test(ConversationInbox::class)
        ->call('setFilter', 'closed')->assertSeeHtml($link);

    app(ConversationAssignmentService::class)->reopenClosed($closed, $operator);

    $inbox->dispatch('echo-private:conversations,ConversationUpdated', ['conversation_id' => $closed->id])
        ->assertDontSeeHtml($link)->call('setFilter', 'in_progress')->assertSeeHtml($link)
        ->assertSee($operator->name);

    Livewire::actingAs($operator)->test(ConversationInbox::class)
        ->assertSeeHtml($link)->call('setFilter', 'in_progress')->assertSet('filter', 'mine')
        ->call('setFilter', 'closed')->assertDontSeeHtml($link);
});

test('admin chat refreshes when the operator reopens the same conversation', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $closed = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create();
    $chat = Livewire::actingAs($admin)->test(ConversationChat::class, ['conversation' => $closed])
        ->assertSeeHtml('wire:click="reopenClosedConversation"');
    app(ConversationAssignmentService::class)->reopenClosed($closed, $operator);

    $chat->dispatch('echo-private:conversations,ConversationUpdated', ['conversation_id' => $closed->id])
        ->assertDontSeeHtml('wire:click="reopenClosedConversation"')
        ->assertSeeHtml('wire:click="closeConversation"');
});

test('a stale reopen click on an already reopened chat leaves its assignment intact', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $closed = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create();
    $chat = Livewire::actingAs($admin)->test(ConversationChat::class, ['conversation' => $closed]);
    app(ConversationAssignmentService::class)->reopenClosed($closed, $operator);

    $chat->call('reopenClosedConversation')
        ->assertHasNoErrors()
        ->assertDontSeeHtml('wire:click="reopenClosedConversation"');

    expect($closed->assignments()->sole()->operator_id)->toBe($operator->id);
});

test('reopening a closed chat does not expose an active chat assigned to another operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();
    $closed = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create();
    $chat = Livewire::actingAs($operator)->test(ConversationChat::class, ['conversation' => $closed]);
    $closed->update(['status' => ConversationStatus::Active, 'assigned_operator_id' => $otherOperator->id, 'closed_at' => null]);

    $chat->call('reopenClosedConversation')->assertForbidden();
    expect($closed->fresh()->assigned_operator_id)->toBe($otherOperator->id);
});

test('supervisor can return an unassigned closed chat to the pending queue', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $conversation = Conversation::factory()->outOfHours()->closed()->create();

    $inbox = Livewire::actingAs($supervisor)->test(ConversationInbox::class, ['conversation' => $conversation]);
    Livewire::actingAs($supervisor)->test(ConversationChat::class, ['conversation' => $conversation])
        ->call('reopenClosedConversation')
        ->assertDispatched('chat-reopened', conversationId: $conversation->id);

    $inbox->dispatch('chat-reopened', conversationId: $conversation->id)->assertSet('filter', 'pending');
    $this->assertDatabaseHas('conversations', [
        'id' => $conversation->id,
        'status' => ConversationStatus::Pending->value,
        'assigned_operator_id' => null,
        'out_of_hours' => false,
        'started_out_of_hours' => true,
    ]);
    expect($conversation->assignments()->exists())->toBeFalse();
});

test('operator can take a pending conversation from chat', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->call('takeConversation');

    $conversation->refresh();
    expect($conversation->assigned_operator_id)->toBe($operator->id);
    expect($conversation->status)->toBe(ConversationStatus::Assigned);
});

test('assigned users can release their own open conversations', function (UserRole $role) {
    $assignedUser = User::factory()->withRole($role)->create();
    $conversation = Conversation::factory()->active()->for($assignedUser, 'assignedOperator')->create();

    Livewire::actingAs($assignedUser)->test(ConversationChat::class, ['conversation' => $conversation])
        ->assertSeeHtml('wire:click="releaseConversation"')
        ->call('releaseConversation')
        ->assertHasNoErrors();

    $conversation->refresh();
    expect($conversation->assigned_operator_id)->toBeNull();
    expect($conversation->status)->toBe(ConversationStatus::Pending);
})->with([UserRole::Operator, UserRole::Admin, UserRole::Supervisor]);

test('staff can view a conversation assigned to another operator but cannot release it', function (UserRole $role) {
    $viewer = User::factory()->withRole($role)->create();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->active()->for($operator, 'assignedOperator')->create();

    $this->actingAs($viewer)->get(route('conversations.show', $conversation))
        ->assertOk()
        ->assertSee('Ficha del contacto')
        ->assertDontSeeHtml('wire:click="releaseConversation"');

    Livewire::actingAs($viewer)->test(ConversationChat::class, ['conversation' => $conversation])
        ->call('releaseConversation')
        ->assertForbidden();

    expect($conversation->fresh()->assigned_operator_id)->toBe($operator->id);
})->with([UserRole::Admin, UserRole::Supervisor]);

test('pending chat only shows actions the operator can perform', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->assertSee('Tomar')
        ->assertDontSee('Liberar')
        ->assertDontSee('Cerrar')
        ->assertDontSee('Enviar');
});

test('assigned chat shows release close and composer actions', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Active,
    ]);

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->assertDontSee('Tomar')
        ->assertSee('Liberar')
        ->assertSee('Cerrar')
        ->assertSee('Enviar');
});

test('message composer sends message', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
    ]);

    Message::factory()->inbound()->for($conversation)->create(['contact_id' => $conversation->contact_id]);

    Message::factory()->inbound()->for($conversation)->create(['contact_id' => $conversation->contact_id]);

    Livewire::actingAs($operator)
        ->test('conversations.message-composer', ['conversation' => $conversation])
        ->assertSee('Insertar emojis')
        ->set('body', 'Hola cliente 👋')
        ->call('sendMessage');

    expect(Message::where('body', 'Hola cliente 👋')
        ->where('conversation_id', $conversation->id)
        ->where('direction', MessageDirection::Outbound)
        ->where('origin', MessageOrigin::Operator)
        ->exists())->toBeTrue();
});

test('message composer denies unauthorized operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOperator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $otherOperator->id,
        'status' => ConversationStatus::Active,
    ]);

    Livewire::actingAs($operator)
        ->test('conversations.message-composer', ['conversation' => $conversation])
        ->set('body', 'No debería salir')
        ->call('sendMessage')
        ->assertForbidden();

    expect(Message::where('body', 'No debería salir')->exists())->toBeFalse();
});

test('message composer validation rejects empty body', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
    ]);

    Message::factory()->inbound()->for($conversation)->create(['contact_id' => $conversation->contact_id]);

    Message::factory()->inbound()->for($conversation)->create(['contact_id' => $conversation->contact_id]);

    Livewire::actingAs($operator)
        ->test('conversations.message-composer', ['conversation' => $conversation])
        ->set('body', '')
        ->call('sendMessage')
        ->assertHasErrors('body');
});

test('assigned operator can download an attachment from the chat', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $operator->id]);
    $message = Message::factory()->for($conversation)->create(['contact_id' => $conversation->contact_id]);
    $attachment = Attachment::factory()->for($message)->create(['original_filename' => 'plano.pdf']);

    $this->actingAs($operator)
        ->get(route('conversations.show', $conversation))
        ->assertOk()
        ->assertSee('plano.pdf')
        ->assertSee(route('attachments.show', $attachment));
});

test('a sent PDF stays visible after delivery, read receipts and reopening the chat', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $conversation = Conversation::factory()->active()->for($operator, 'assignedOperator')->create();
    $chat = Livewire::actingAs($operator)->test(ConversationChat::class, ['conversation' => $conversation]);
    $message = Message::factory()->outbound()->for($conversation)->create([
        'operator_id' => $operator->id, 'contact_id' => $conversation->contact_id,
        'type' => MessageType::Document, 'body' => null, 'whatsapp_media_id' => 'media-123',
    ]);
    $attachment = Attachment::factory()->for($message)->create([
        'original_filename' => 'contrato.pdf', 'mime_type' => 'application/pdf',
    ]);
    $preview = route('attachments.show', ['attachment' => $attachment, 'preview' => 1]);

    $chat->dispatch('message-sent')->assertSee('contrato.pdf')->assertSee('PDF')->assertSee($preview);
    foreach (['delivered', 'read'] as $status) {
        app(MessageService::class)->updateStatus($message->whatsapp_message_id, $status);
        $chat->call('$refresh')->assertSee($preview)->assertSee('contrato.pdf');
    }

    Livewire::actingAs($admin)->test(ConversationChat::class, ['conversation' => $conversation->fresh()])
        ->assertSee($preview)->assertSee(route('attachments.show', $attachment))->assertSee('Ver archivo');
});

test('the chat shows the state of a missing attachment even when the message has a caption', function (?string $errorCode, string $label): void {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $operator->id]);
    Message::factory()->inbound()->for($conversation)->create([
        'contact_id' => $conversation->contact_id,
        'type' => MessageType::Document,
        'body' => 'Plano de la vivienda',
        'whatsapp_media_id' => '1234567890',
        'error_code' => $errorCode,
    ]);

    $this->actingAs($operator)->get(route('conversations.show', $conversation))
        ->assertOk()->assertSee('Plano de la vivienda')->assertSee($label);
})->with([
    'pending' => [null, 'Adjunto pendiente de descarga'],
    'failed' => [Message::MEDIA_DOWNLOAD_FAILED, 'No se pudo descargar el adjunto'],
]);

test('the assigned operator can mark a language and hand the conversation to another operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $recipient = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'status' => ConversationStatus::Assigned,
        'assigned_operator_id' => $operator->id,
        'out_of_hours' => true,
        'detected_language' => ConversationLanguage::French,
        'detected_language_source' => ConversationLanguageSource::Text,
    ]);

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->assertSeeHtml('<span>Francés</span>')
        ->assertSee('Automático · Francés')
        ->call('markLanguage', 'de')
        ->assertHasNoErrors()
        ->call('markLanguage', 'sv')
        ->assertHasNoErrors()
        ->assertSeeHtml('<span>Svenska</span>')
        ->call('releaseConversation');

    expect($conversation->fresh()->manual_language)->toBe(ConversationLanguage::Swedish);
    expect($conversation->contact->fresh()->language)->toBe(ConversationLanguage::Swedish);

    Livewire::actingAs($operator)->test(ContactInbox::class)
        ->assertSee('Svenska')
        ->call('view', $conversation->contact_id)
        ->assertSeeHtml('>Svenska</p>');

    Livewire::actingAs($recipient)->test(ConversationInbox::class)
        ->call('setFilter', 'pending')
        ->assertSeeHtml('>Svenska</span>')
        ->assertDontSeeHtml('>Deutsch</span>')
        ->call('takeConversation', $conversation->id)
        ->assertHasNoErrors();

    expect($conversation->fresh()->assigned_operator_id)->toBe($recipient->id);
    expect($conversation->fresh()->manual_language)->toBe(ConversationLanguage::Swedish);

    Livewire::actingAs($recipient)
        ->test('conversations.conversation-chat', ['conversation' => $conversation->fresh()])
        ->call('markLanguage', '')
        ->assertHasNoErrors()
        ->assertSeeHtml('<span>Francés</span>');

    expect($conversation->fresh()->manual_language)->toBeNull();
    expect($conversation->contact->fresh()->language)->toBeNull();
});

test('the assigned operator can add multiple tags and the next operator can remove one', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $recipient = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'status' => ConversationStatus::Assigned,
        'assigned_operator_id' => $operator->id,
    ]);
    $priority = Tag::factory()->create(['name' => 'Prioritario', 'color' => '#19395b']);
    $followUp = Tag::factory()->create(['name' => 'Seguimiento', 'color' => null]);
    $conversation->contact->tags()->attach($priority->id);

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->assertSee('Tags de la conversación')
        ->assertSeeHtml('border-color: #19395b;')
        ->call('setTag', $priority->id, true)
        ->call('setTag', $followUp->id, true)
        ->call('setTag', $priority->id, true)
        ->assertHasNoErrors()
        ->assertSeeHtml('aria-label="Tags asignados"')
        ->call('releaseConversation');

    expect($conversation->tags()->get()->modelKeys())->toBe([$priority->id, $followUp->id]);

    Livewire::actingAs($recipient)->test(ConversationInbox::class)
        ->call('setFilter', 'pending')
        ->assertSee($priority->name)
        ->assertSee($followUp->name)
        ->assertSeeHtml('border-color: #19395b;')
        ->assertSeeHtml('border-color: #a1a1aa;')
        ->call('takeConversation', $conversation->id)
        ->assertHasNoErrors();

    Livewire::actingAs($recipient)
        ->test('conversations.conversation-chat', ['conversation' => $conversation->fresh()])
        ->call('setTag', $priority->id, false)
        ->assertHasNoErrors();

    expect($conversation->tags()->get()->modelKeys())->toBe([$followUp->id]);
    expect($conversation->contact->tags()->get()->modelKeys())->toBe([$priority->id]);
});

test('operator cannot edit tags on a pending or closed conversation', function (bool $closed) {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = $closed
        ? Conversation::factory()->closed()->create(['assigned_operator_id' => $operator->id])
        : Conversation::factory()->pending()->create();
    $tag = Tag::factory()->create();

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->assertDontSee('Tags de la conversación')
        ->call('setTag', $tag->id, true)
        ->assertForbidden();

    expect($conversation->tags()->exists())->toBeFalse();
})->with(['pending' => false, 'closed' => true]);

test('chat rejects an unavailable tag', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $operator->id]);
    $tag = Tag::factory()->create();

    $component = Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation]);

    $tag->delete();

    $component->call('setTag', $tag->id, true)
        ->assertHasErrors('tag')
        ->assertSee('Esta etiqueta ya no está disponible.');

    expect($conversation->tags()->exists())->toBeFalse();
});

test('operator cannot mark a language on an unassigned conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->assertSee('Sin marcar')
        ->assertSee('Toma el chat para editar el idioma.')
        ->call('markLanguage', 'de')
        ->assertForbidden();

    expect($conversation->fresh()->manual_language)->toBeNull();
});

test('chat rejects an unsupported language code', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create(['assigned_operator_id' => $operator->id]);

    Livewire::actingAs($operator)
        ->test('conversations.conversation-chat', ['conversation' => $conversation])
        ->call('markLanguage', 'it')
        ->assertHasErrors('language');

    expect($conversation->fresh()->manual_language)->toBeNull();
});

test('authorized users can set, find and clear the internal title', function (UserRole $role) {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $user = $role === UserRole::Operator ? $operator : User::factory()->withRole($role)->create();
    $chat = Conversation::factory()->closed()->for($operator, 'assignedOperator')->create();
    $chat->contact->update(['display_name' => 'Alex']);

    $component = Livewire::actingAs($user)->test(ConversationChat::class, ['conversation' => $chat])
        ->call('editTitle')->set('titleDraft', str_repeat('a', 101))->call('saveTitle')->assertHasErrors('titleDraft')
        ->set('titleDraft', '  Interesado en Sitges  ')->call('saveTitle')->assertHasNoErrors()
        ->assertSee('Alex: Interesado en Sitges')->assertDispatched('conversation-changed');

    Livewire::test(ConversationInbox::class)->call('setFilter', 'closed')->set('search', 'Sitges')
        ->assertSee('Alex: Interesado en Sitges')->set('search', 'Madrid')->assertDontSee('Interesado en Sitges');

    $component->call('reopenClosedConversation')->assertSee('Alex: Interesado en Sitges')
        ->assertSee('Conversación reabierta por '.$user->name)
        ->call('editTitle')->set('titleDraft', '')->call('saveTitle')->assertHasNoErrors();
    expect($chat->fresh()->title)->toBeNull()->and($chat->contact->fresh()->display_name)->toBe('Alex');
})->with([UserRole::Operator, UserRole::Admin, UserRole::Supervisor]);

test('operators cannot edit titles on unassigned conversations', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();
    Livewire::actingAs($operator)->test(ConversationChat::class, ['conversation' => $conversation])
        ->assertDontSeeHtml('wire:click="editTitle"')->set('titleDraft', 'Sitges')->call('saveTitle')->assertForbidden();
    expect($conversation->fresh()->title)->toBeNull();
});
