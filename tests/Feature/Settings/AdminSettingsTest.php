<?php

use App\Enums\UserRole;
use App\Models\AutoReplyRule;
use App\Models\BusinessHour;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    for ($day = 1; $day <= 7; $day++) {
        BusinessHour::updateOrCreate(
            ['weekday' => $day],
            ['is_open' => true, 'opens_at' => '09:00', 'closes_at' => '18:00'],
        );
    }
    AutoReplyRule::updateOrCreate(
        ['key' => 'out_of_hours'],
        ['enabled' => true, 'message_body' => 'Test out of hours'],
    );
    AutoReplyRule::updateOrCreate(
        ['key' => 'operators_busy'],
        ['enabled' => true, 'message_body' => 'Test busy', 'delay_seconds' => 300],
    );
});

test('admin can access settings page', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $response = $this->actingAs($admin)->get(route('settings.index'));

    $response->assertOk();
});

test('supervisor can access settings page', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $response = $this->actingAs($supervisor)->get(route('settings.index'));

    $response->assertOk();
});

test('operator cannot access settings page', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($operator)->get(route('settings.index'));

    $response->assertForbidden();
});

test('settings page shows tabs', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $component = Livewire::actingAs($admin)->test('settings.settings-page');

    $component->assertSee('Horario comercial');
    $component->assertSee('Auto-respuestas');
});

test('auto reply rules can be updated', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $component = Livewire::actingAs($admin)->test('settings.auto-reply-rules-settings');

    $rules = $component->get('rules');
    expect(count($rules))->toBeGreaterThanOrEqual(2);

    $component->set('rules.out_of_hours.messages.en', 'We are closed.')
        ->call('save', 'out_of_hours')->assertHasNoErrors();

    $rule = AutoReplyRule::where('key', 'out_of_hours')->first();
    expect($rule->enabled)->toBeTrue()->and($rule->message_body)->toBe('We are closed.');
});

test('admin manages optional translations and the shared wait in minutes', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $component = Livewire::actingAs($admin)->test('settings.auto-reply-rules-settings')
        ->assertSee('1 de 7')->assertSet('rules.operators_busy.minutes', 5)
        ->call('selectLanguage', 'operators_busy', 'fr')->assertSee('Test busy')
        ->set('rules.operators_busy.minutes', '2.5')
        ->set('rules.operators_busy.messages.fr', 'Veuillez patienter.')
        ->call('save', 'operators_busy')->assertHasNoErrors()->assertSee('2 de 7');

    $rule = AutoReplyRule::where('key', 'operators_busy')->sole();
    expect($rule->delay_seconds)->toBe(150)
        ->and($rule->translations()->sole()->body)->toBe('Veuillez patienter.');

    $component->set('rules.operators_busy.messages.fr', 'Un instant.')
        ->call('save', 'operators_busy')->assertHasNoErrors();
    expect($rule->translations()->sole()->body)->toBe('Un instant.');
    $component->call('deleteTranslation', 'operators_busy');
    expect($rule->translations()->exists())->toBeFalse();
});

test('English is mandatory and cannot be deleted', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    Livewire::actingAs($admin)->test('settings.auto-reply-rules-settings')
        ->set('rules.out_of_hours.messages.en', '   ')->call('save', 'out_of_hours')
        ->assertHasErrors('rules.out_of_hours.messages.en')
        ->call('deleteTranslation', 'out_of_hours')->assertForbidden();
});

test('auto-reply editing requires admin access', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();
    Livewire::actingAs($user)->test('settings.auto-reply-rules-settings')->assertForbidden();
})->with([UserRole::Operator, UserRole::Supervisor]);

test('a production installation without seed data can create a rule from settings', function () {
    AutoReplyRule::where('key', 'operators_busy')->delete();
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    Livewire::actingAs($admin)->test('settings.auto-reply-rules-settings')
        ->assertSee('Guarda el mensaje en inglés')
        ->set('rules.operators_busy.messages.en', 'Please wait.')
        ->set('rules.operators_busy.enabled', true)
        ->call('save', 'operators_busy')->assertHasNoErrors();

    $rule = AutoReplyRule::where('key', 'operators_busy')->sole();
    expect($rule->message_body)->toBe('Please wait.')
        ->and($rule->enabled)->toBeTrue()
        ->and($rule->delay_seconds)->toBe(300);
});
