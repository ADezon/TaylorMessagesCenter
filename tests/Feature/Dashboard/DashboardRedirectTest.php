<?php

use App\Enums\UserRole;
use App\Models\User;

test('unauthenticated user is redirected to login from home', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
});

test('authenticated user is redirected to dashboard from home', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($operator)->get(route('home'));

    $response->assertRedirect(route('dashboard'));
});

test('authenticated user can access dashboard', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($operator)->get(route('dashboard'));

    $response->assertOk();
});

test('dashboard page shows operator name in navbar', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create(['name' => 'Test Operator']);

    $response = $this->actingAs($operator)->get(route('dashboard'));

    $response->assertSee('Test Operator');
});

test('login redirects to dashboard after authentication', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->post(route('login.store'), [
        'email' => $operator->email,
        'password' => 'password',
    ]);

    $response->assertRedirect();
    $this->assertAuthenticated();
});
