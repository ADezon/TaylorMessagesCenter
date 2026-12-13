<?php

use App\Enums\ConversationLanguage;
use App\Enums\UserRole;
use App\Livewire\Settings\ConversationReopeningTemplatesManager;
use App\Models\Setting;
use App\Models\User;
use Livewire\Livewire;

test('administrators and supervisors can configure and edit reopening templates for each chat language', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get(route('settings.conversation-reopening-templates'))
        ->assertOk()
        ->assertSee('Templates META')
        ->assertSee('Templates de reinicio de conversación')
        ->assertSee('Añadir plantilla')
        ->assertSee('Aún no hay plantillas registradas.');

    Livewire::test(ConversationReopeningTemplatesManager::class)
        ->call('create')
        ->assertSet('showForm', true)
        ->set('language', 'es')
        ->assertSet('metaLanguage', 'es')
        ->set('personalizedName', 'response_es')
        ->set('neutralName', 'response_es_neutral')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSee('response_es_neutral')
        ->call('create')
        ->assertSet('neutralName', '')
        ->set('language', 'en')
        ->assertSet('metaLanguage', 'en')
        ->set('metaLanguage', 'en_GB')
        ->set('personalizedName', 'response_en')
        ->set('neutralName', 'response_en_neutral')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('response_en_neutral')
        ->call('edit', 'es')
        ->assertSet('showForm', true)
        ->assertSet('language', 'es')
        ->assertSet('neutralName', 'response_es_neutral')
        ->set('neutralName', 'response_es_updated')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showForm', false)
        ->assertSee('response_es_updated');

    expect(Setting::reopeningTemplates(ConversationLanguage::Spanish))->toBe([
        'personalizedName' => 'response_es',
        'neutralName' => 'response_es_updated',
        'metaLanguage' => 'es',
    ]);
    expect(Setting::reopeningTemplates(ConversationLanguage::English)['metaLanguage'])->toBe('en_GB');
})->with([UserRole::Admin, UserRole::Supervisor]);

test('the settings require two distinct Meta template names and an exact locale code', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    Livewire::actingAs($admin)->test(ConversationReopeningTemplatesManager::class)
        ->call('create')
        ->set('language', 'es')
        ->set('personalizedName', 'response_es')
        ->set('neutralName', 'response_es')
        ->set('metaLanguage', 'Español')
        ->call('save')
        ->assertHasErrors(['neutralName' => 'different', 'metaLanguage' => 'regex']);

    expect(Setting::reopeningTemplates(ConversationLanguage::Spanish))->toBeNull();
});

test('adding a reopening template for an existing language preserves its configuration', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $existing = [
        'personalizedName' => 'response_es',
        'neutralName' => 'response_es_neutral',
        'metaLanguage' => 'es',
    ];
    Setting::query()->create([
        'key' => Setting::reopeningTemplateKey(ConversationLanguage::Spanish),
        'type' => 'json',
        'value' => json_encode($existing, JSON_THROW_ON_ERROR),
    ]);

    Livewire::actingAs($supervisor)->test(ConversationReopeningTemplatesManager::class)
        ->assertSee('response_es_neutral')
        ->call('create')
        ->set('language', 'es')
        ->set('personalizedName', 'new_response_es')
        ->set('neutralName', 'new_response_es_neutral')
        ->call('save')
        ->assertHasErrors(['language'])
        ->assertSet('showForm', true);

    expect(Setting::reopeningTemplates(ConversationLanguage::Spanish))->toBe($existing);
});

test('operators cannot access reopening template settings or invoke its actions', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $this->actingAs($operator)->get(route('settings.conversation-reopening-templates'))
        ->assertForbidden();

    $manager = Livewire::actingAs($supervisor)->test(ConversationReopeningTemplatesManager::class);

    $this->actingAs($operator);
    $manager->call('save')->assertForbidden();
});
