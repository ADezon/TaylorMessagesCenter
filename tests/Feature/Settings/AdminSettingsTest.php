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

    $component->call('save');

    $rule = AutoReplyRule::where('key', 'out_of_hours')->first();
    expect($rule->enabled)->toBeTrue();
});
