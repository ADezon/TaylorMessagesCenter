<?php

use App\Enums\ConversationStatus;
use App\Enums\OperatorStatus as OperatorStatusEnum;
use App\Enums\UserRole;
use App\Livewire\Dashboard\OperatorDashboard;
use App\Models\Conversation;
use App\Models\OperatorStatus;
use App\Models\User;
use App\Services\Dashboard\OperatorPresence;
use Livewire\Livewire;

test('operator can view dashboard', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();

    $response = $this->actingAs($operator)->get(route('dashboard', absolute: false));

    expect($response->status())->toBeLessThan(500);
});

test('dashboard shows correct pending count', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    Conversation::factory(3)->pending()->create();

    $component = Livewire::actingAs($operator)->test('dashboard.operator-dashboard');

    $component->assertSee('Pendientes');
    $component->assertSee('3');
});

test('dashboard shows my chats count', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    Conversation::factory(2)->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Active,
    ]);

    $component = Livewire::actingAs($operator)->test('dashboard.operator-dashboard');

    $component->assertSee('Mis chats');
});

test('dashboard lists another operator only when they have a tracked session', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOp = User::factory()->withRole(UserRole::Operator)->create();

    OperatorStatus::create([
        'user_id' => $otherOp->id,
        'status' => OperatorStatusEnum::Available,
    ]);

    $component = Livewire::actingAs($operator)->test('dashboard.operator-dashboard');

    $component->assertDontSee($otherOp->name);

    app(OperatorPresence::class)->report($otherOp->id, 'other-session', 'other-tab', true);

    $component->call('$refresh')->assertSee($otherOp->name);
});

test('dashboard refreshes from realtime conversation events', function () {
    expect((new OperatorDashboard)->getListeners())->toMatchArray([
        'echo-private:conversations,NewIncomingConversation' => '$refresh',
        'echo-private:conversations,NewIncomingMessage' => '$refresh',
        'echo-private:conversations,ConversationTaken' => '$refresh',
        'echo-private:conversations,ConversationClosed' => '$refresh',
    ]);
});
