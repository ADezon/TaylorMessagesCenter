<?php

use App\Enums\UserRole;
use App\Http\Middleware\EnsureUserHasRole;
use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/test-admin-only', fn () => 'admin ok')
        ->middleware(['web', 'auth', 'role:admin'])
        ->name('test.admin');

    Route::get('/test-supervisor-or-admin', fn () => 'supervisor/admin ok')
        ->middleware(['web', 'auth', 'role:admin,supervisor'])
        ->name('test.supervisor-admin');

    Route::get('/test-any-authenticated', fn () => 'any ok')
        ->middleware(['web', 'auth', 'role:admin,supervisor,operator'])
        ->name('test.any');
});

test('unauthenticated users are redirected to login', function () {
    $response = $this->get('/test-admin-only');

    $response->assertRedirect(route('login'));
});

test('operator cannot access admin-only route', function () {
    $user = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($user)->get('/test-admin-only');

    $response->assertForbidden();
});

test('admin can access admin-only route', function () {
    $user = User::factory()->withRole(UserRole::Admin)->create();

    $response = $this->actingAs($user)->get('/test-admin-only');

    $response->assertOk();
    $response->assertSee('admin ok');
});

test('supervisor cannot access admin-only route', function () {
    $user = User::factory()->withRole(UserRole::Supervisor)->create();

    $response = $this->actingAs($user)->get('/test-admin-only');

    $response->assertForbidden();
});

test('supervisor can access route that allows supervisor or admin', function () {
    $user = User::factory()->withRole(UserRole::Supervisor)->create();

    $response = $this->actingAs($user)->get('/test-supervisor-or-admin');

    $response->assertOk();
});

test('operator can access route that allows all authenticated roles', function () {
    $user = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($user)->get('/test-any-authenticated');

    $response->assertOk();
});

test('user model has working role helper methods', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->make();
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->make();
    $operator = User::factory()->withRole(UserRole::Operator)->make();

    expect($admin->isAdmin())->toBeTrue();
    expect($admin->isSupervisor())->toBeFalse();
    expect($admin->isOperator())->toBeFalse();

    expect($supervisor->isAdmin())->toBeFalse();
    expect($supervisor->isSupervisor())->toBeTrue();
    expect($supervisor->isOperator())->toBeFalse();

    expect($operator->isAdmin())->toBeFalse();
    expect($operator->isSupervisor())->toBeFalse();
    expect($operator->isOperator())->toBeTrue();

    expect($admin->roleIsAtLeast(UserRole::Admin))->toBeTrue();
    expect($admin->roleIsAtLeast(UserRole::Supervisor))->toBeTrue();
    expect($supervisor->roleIsAtLeast(UserRole::Admin))->toBeFalse();
    expect($supervisor->roleIsAtLeast(UserRole::Operator))->toBeTrue();
    expect($operator->roleIsAtLeast(UserRole::Admin))->toBeFalse();
});

test('users default to operator role', function () {
    $user = User::factory()->create();

    expect($user->isOperator())->toBeTrue();
});
