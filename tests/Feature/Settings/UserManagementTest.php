<?php

use App\Enums\TeamRole;
use App\Enums\UserRole;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Auth\AccountSetup;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('admin can access users page', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $response = $this->actingAs($admin)->get(route('users.index'));

    $response->assertOk();
});

test('supervisor can access users page', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $response = $this->actingAs($supervisor)->get(route('users.index'));

    $response->assertOk();
});

test('operator cannot access users page', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($operator)->get(route('users.index'));

    $response->assertForbidden();
});

test('admin can create user with team selection', function () {
    Notification::fake();

    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $team = Team::factory()->create(['is_personal' => false, 'name' => 'Soporte']);

    $component = Livewire::actingAs($admin)->test('settings.users-manager');

    $component->call('create')
        ->set('createName', 'New User')
        ->set('createEmail', 'newuser@example.com')
        ->set('createRole', 'operator')
        ->set('createTeamId', $team->id)
        ->call('store');

    $component->assertHasNoErrors();

    $user = User::where('email', 'newuser@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->name)->toBe('New User');
    expect($user->role)->toBe(UserRole::Operator);
    expect($user->email_verified_at)->not->toBeNull();

    expect($user->currentTeam->id)->toBe($team->id);
    expect($user->teamRole($team))->toBe(TeamRole::Member);

    Notification::assertSentTo($user, AccountSetup::class);
});

test('admin sees team dropdown in create form', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $team = Team::factory()->create(['is_personal' => false, 'name' => 'Ventas']);

    $component = Livewire::actingAs($admin)->test('settings.users-manager');

    $component->call('create')
        ->assertSee('Equipo')
        ->assertSee('Ventas');
});

test('supervisor creates user auto-assigned to their current team', function () {
    Notification::fake();

    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $team = $supervisor->currentTeam;

    $component = Livewire::actingAs($supervisor)->test('settings.users-manager');

    $component->call('create')
        ->set('createName', 'Team Member')
        ->set('createEmail', 'member@example.com')
        ->set('createRole', 'operator')
        ->call('store');

    $component->assertHasNoErrors();

    $user = User::where('email', 'member@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->currentTeam->id)->toBe($team->id);
    expect($user->teamRole($team))->toBe(TeamRole::Member);

    Notification::assertSentTo($user, AccountSetup::class);
});

test('supervisor does not see team dropdown in create form', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $component = Livewire::actingAs($supervisor)->test('settings.users-manager');

    $component->call('create')
        ->assertDontSee('wire:model="createTeamId"', false);
});

test('supervisor without current team gets error on create', function () {
    Notification::fake();

    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $supervisor->current_team_id = null;
    $supervisor->saveQuietly();
    $supervisor->unsetRelation('currentTeam');

    $component = Livewire::actingAs($supervisor)->test('settings.users-manager');

    $component->call('create')
        ->set('createName', 'Ghost User')
        ->set('createEmail', 'ghost@example.com')
        ->set('createRole', 'operator')
        ->call('store');

    expect(User::where('email', 'ghost@example.com')->exists())->toBeFalse();
});

test('admin can delete a user', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $user = User::factory()->withRole(UserRole::Operator)->create();

    Livewire::actingAs($admin)->test('settings.users-manager')
        ->assertSee('wire:click="confirmDelete('.$user->id.')"', false)
        ->call('confirmDelete', $user->id)
        ->assertSet('confirmingDeletion', true)
        ->assertSet('deletingId', $user->id)
        ->call('delete')
        ->assertHasNoErrors()
        ->assertSet('confirmingDeletion', false);

    $this->assertModelMissing($user);
});

test('non-admin users cannot delete an operator', function (UserRole $role) {
    $user = User::factory()->withRole($role)->create();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $user->currentTeam->members()->attach($operator, ['role' => TeamRole::Member->value]);
    $operator->switchTeam($user->currentTeam);

    Livewire::actingAs($user)->test('settings.users-manager')
        ->assertSee($operator->name)
        ->assertDontSee('wire:click="confirmDelete('.$operator->id.')"', false)
        ->assertDontSee('data-test="delete-user-modal"', false)
        ->set('deletingId', $operator->id)
        ->call('delete')
        ->assertForbidden();

    $this->assertModelExists($operator);
})->with([UserRole::Supervisor, UserRole::Operator]);

test('supervisor cannot start deleting an admin', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    Livewire::actingAs($supervisor)->test('settings.users-manager')
        ->call('confirmDelete', $admin->id)
        ->assertForbidden();

    $this->assertModelExists($admin);
});

test('admin cannot delete their own account', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    Livewire::actingAs($admin)->test('settings.users-manager')
        ->assertDontSee('wire:click="confirmDelete('.$admin->id.')"', false)
        ->call('confirmDelete', $admin->id)
        ->call('delete');

    $this->assertModelExists($admin);
});

test('create user validates required fields', function () {
    Notification::fake();

    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $team = Team::factory()->create(['is_personal' => false]);

    $component = Livewire::actingAs($admin)->test('settings.users-manager');

    $component->call('create')
        ->set('createName', '')
        ->set('createEmail', '')
        ->set('createRole', '')
        ->call('store');

    $component->assertHasErrors(['createName', 'createEmail', 'createRole', 'createTeamId']);
});

test('create user validates unique email', function () {
    Notification::fake();

    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $existing = User::factory()->withRole(UserRole::Operator)->create();
    $team = Team::factory()->create(['is_personal' => false]);

    $component = Livewire::actingAs($admin)->test('settings.users-manager');

    $component->call('create')
        ->set('createName', 'Duplicate')
        ->set('createEmail', $existing->email)
        ->set('createRole', 'operator')
        ->set('createTeamId', $team->id)
        ->call('store');

    $component->assertHasErrors(['createEmail']);
});

test('inline edit still works', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $user = User::factory()->withRole(UserRole::Operator)->create(['name' => 'Old Name']);

    $component = Livewire::actingAs($admin)->test('settings.users-manager');

    $component->call('edit', $user->id)
        ->set('editName', 'New Name')
        ->set('editEmail', 'newemail@example.com')
        ->set('editRole', 'supervisor')
        ->call('save');

    $user->refresh();
    expect($user->name)->toBe('New Name');
    expect($user->email)->toBe('newemail@example.com');
    expect($user->role)->toBe(UserRole::Supervisor);
});

test('supervisor cannot create admin user', function () {
    Notification::fake();

    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $component = Livewire::actingAs($supervisor)->test('settings.users-manager');

    $component->call('create')
        ->set('createName', 'Fake Admin')
        ->set('createEmail', 'fakeadmin@example.com')
        ->set('createRole', 'admin')
        ->call('store');

    $component->assertHasErrors(['createRole']);
    expect(User::where('email', 'fakeadmin@example.com')->exists())->toBeFalse();
});

test('supervisor does not see admin option in create role dropdown', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $component = Livewire::actingAs($supervisor)->test('settings.users-manager');

    $component->call('create')
        ->assertDontSee('value="admin"', false);
});

test('supervisor only sees users in their team', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $team = $supervisor->currentTeam;

    $otherTeam = Team::factory()->create();
    $otherUser = User::factory()->withRole(UserRole::Operator)->create();
    $otherUser->current_team_id = $otherTeam->id;
    $otherUser->save();

    $member = User::factory()->withRole(UserRole::Operator)->create();
    $member->current_team_id = $team->id;
    $member->save();

    $component = Livewire::actingAs($supervisor)->test('settings.users-manager');

    $component->assertSee($member->name)
        ->assertDontSee($otherUser->name);
});

test('admin can change a user team in edit mode', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $user = User::factory()->withRole(UserRole::Operator)->create();
    $oldTeam = $user->currentTeam;
    $newTeam = Team::factory()->create(['name' => 'Nuevo Equipo']);

    $component = Livewire::actingAs($admin)->test('settings.users-manager');

    $component->call('edit', $user->id)
        ->set('editName', $user->name)
        ->set('editEmail', $user->email)
        ->set('editRole', $user->role->value)
        ->set('editTeamId', $newTeam->id)
        ->call('save');

    $user->refresh();
    expect($user->current_team_id)->toBe($newTeam->id);
});

test('admin sees team filter dropdown', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();

    $component = Livewire::actingAs($admin)->test('settings.users-manager');

    $component->assertSee('Todos los equipos');
});

test('supervisor does not see team filter dropdown', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();

    $component = Livewire::actingAs($supervisor)->test('settings.users-manager');

    $component->assertDontSee('Todos los equipos');
});
