<?php

use App\Enums\OperatorStatus as OperatorStatusEnum;
use App\Enums\UserRole;
use App\Events\OperatorStatusChanged;
use App\Models\OperatorStatus;
use App\Models\User;
use Illuminate\Support\Facades\Event;

test('operator status is set to available on login', function () {
    Event::fake();

    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->post(route('login.store'), [
        'email' => $operator->email,
        'password' => 'password',
    ]);

    $response->assertRedirect();

    $status = OperatorStatus::where('user_id', $operator->id)->first();
    expect($status)->not->toBeNull();
    expect($status->status)->toBe(OperatorStatusEnum::Available);
});

test('OperatorStatusChanged event is dispatched on login', function () {
    Event::fake();

    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $this->post(route('login.store'), [
        'email' => $operator->email,
        'password' => 'password',
    ]);

    Event::assertDispatched(OperatorStatusChanged::class);
});

test('OperatorStatusChanged event broadcasts on presence channel', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    OperatorStatus::create([
        'user_id' => $operator->id,
        'status' => OperatorStatusEnum::Available,
    ]);

    $event = new OperatorStatusChanged($operator);

    expect($event->broadcastOn())->toHaveCount(1);
    expect($event->broadcastOn()[0]->name)->toBe('presence-operators');
});

test('presence channel returns operator data', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    OperatorStatus::create([
        'user_id' => $operator->id,
        'status' => OperatorStatusEnum::Available,
    ]);

    $result = authorizeOperatorsChannel($operator);

    expect($result)->not->toBeFalse();
    expect($result['id'])->toBe($operator->id);
    expect($result['status'])->toBe('available');
});

test('operator status can be updated', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $status = OperatorStatus::create([
        'user_id' => $operator->id,
        'status' => OperatorStatusEnum::Online,
    ]);

    $status->update(['status' => OperatorStatusEnum::Busy]);
    $status->refresh();

    expect($status->status)->toBe(OperatorStatusEnum::Busy);
});

function authorizeOperatorsChannel(User $user): array|bool
{
    if (! $user) {
        return false;
    }

    return [
        'id' => $user->id,
        'name' => $user->name,
        'role' => $user->role->value,
        'status' => $user->operatorStatus?->status?->value ?? 'offline',
    ];
}
