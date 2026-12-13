<?php

use App\Enums\UserRole;
use App\Livewire\Settings\ConversationStarterTemplatesManager;
use App\Models\ConversationStarterTemplate;
use App\Models\User;
use Livewire\Livewire;

test('administrators and supervisors can manage templates for starting chats', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get(route('settings.conversation-starter-templates'))
        ->assertOk()
        ->assertSee('Templates META')
        ->assertSee('general_info')
        ->assertSee('Información general en inglés.');

    $manager = Livewire::test(ConversationStarterTemplatesManager::class)
        ->call('edit')
        ->set('name', 'appointment_info')
        ->set('language', 'es_ES')
        ->set('description', 'Información sobre una cita')
        ->call('save')
        ->assertHasNoErrors();

    $template = ConversationStarterTemplate::where('name', 'appointment_info')->sole();
    expect($template->language)->toBe('es_ES');

    $manager->call('edit', $template->id)
        ->set('description', 'Cambios en la cita')
        ->call('save')
        ->assertHasNoErrors();
    expect($template->fresh()->description)->toBe('Cambios en la cita');

    $manager->call('confirmDelete', $template->id)->call('delete');
    expect($template->fresh())->toBeNull();
})->with([UserRole::Admin, UserRole::Supervisor]);

test('operators cannot access the templates manager or invoke its actions', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $this->actingAs($operator)->get(route('settings.conversation-starter-templates'))->assertForbidden();
    $this->get(route('contacts.index'))
        ->assertDontSee('Templates META')
        ->assertDontSee('Templates de inicio de conversación')
        ->assertDontSee('Templates de reinicio de conversación');

    $manager = Livewire::actingAs($supervisor)->test(ConversationStarterTemplatesManager::class);
    $this->actingAs($operator);
    $manager->call('edit')->assertForbidden();
});

test('the manager rejects duplicate and malformed Meta template registrations', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    Livewire::actingAs($supervisor)->test(ConversationStarterTemplatesManager::class)
        ->call('edit')
        ->set('name', 'general_info')
        ->set('description', 'Duplicado')
        ->call('save')
        ->assertHasErrors(['name' => 'unique'])
        ->set('name', 'General info')
        ->set('language', 'English')
        ->call('save')
        ->assertHasErrors(['name' => 'regex', 'language' => 'regex']);

    expect(ConversationStarterTemplate::count())->toBe(1);
});
