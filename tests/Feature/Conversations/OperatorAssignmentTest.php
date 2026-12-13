<?php

use App\Enums\ConversationStatus;
use App\Enums\UserRole;
use App\Exceptions\ConversationAlreadyAssignedException;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\User;
use App\Services\Conversations\ConversationAssignmentService;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->assignmentService = app(ConversationAssignmentService::class);
});

test('operator can take a pending conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    $result = $this->assignmentService->take($operator, $conversation->id);

    expect($result->assigned_operator_id)->toBe($operator->id);
    expect($result->status)->toBe(ConversationStatus::Assigned);
    expect($result->assigned_at)->not->toBeNull();
});

test('taking a conversation creates an assignment record', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    $this->assignmentService->take($operator, $conversation->id);

    expect(ConversationAssignment::where('conversation_id', $conversation->id)
        ->where('operator_id', $operator->id)
        ->exists())->toBeTrue();
});

test('second operator cannot take an already assigned conversation using a stale chat model', function () {
    $operatorA = User::factory()->withRole(UserRole::Operator)->create();
    $operatorB = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    $this->assignmentService->take($operatorA, $conversation->id);

    expect(fn () => $this->assignmentService->take($operatorB, $conversation))
        ->toThrow(ConversationAlreadyAssignedException::class);
    expect($conversation->fresh()->assigned_operator_id)->toBe($operatorA->id);
    expect($conversation->assignments()->count())->toBe(1);
});

test('cannot take a closed conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->closed()->create();

    $this->expectException(ConversationAlreadyAssignedException::class);

    $this->assignmentService->take($operator, $conversation->id);
});

test('operator can release their own conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create();

    $this->assignmentService->take($operator, $conversation->id);
    $this->assignmentService->release($operator, $conversation->id);

    $conversation->refresh();
    expect($conversation->assigned_operator_id)->toBeNull();
    expect($conversation->status)->toBe(ConversationStatus::Pending);

    $assignment = ConversationAssignment::where('conversation_id', $conversation->id)
        ->where('operator_id', $operator->id)
        ->latest()
        ->first();

    expect($assignment->released_at)->not->toBeNull();
});

test('operator cannot release a conversation not assigned to them', function () {
    $operatorA = User::factory()->withRole(UserRole::Operator)->create();
    $operatorB = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    $this->assignmentService->take($operatorA, $conversation->id);

    $this->expectException(AuthorizationException::class);

    $this->assignmentService->release($operatorB, $conversation->id);
});

test('can close a conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $conversation = Conversation::factory()->pending()->create();

    $this->assignmentService->take($operator, $conversation->id);
    $this->assignmentService->close($conversation, $admin);

    $conversation->refresh();
    expect($conversation->status)->toBe(ConversationStatus::Closed);
    expect($conversation->closed_by)->toBe($admin->id);
    expect($conversation->closed_at)->not->toBeNull();
});

test('reopening a chat closed by inactivity ends its previous assignment', function () {
    $this->freezeSecond();
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();
    $this->assignmentService->take($operator, $conversation);
    $previousAssignment = $conversation->assignments()->sole();
    $closedAt = now()->addHour();
    $this->travelTo($closedAt->copy()->addHour());
    $conversation->update(['status' => ConversationStatus::Closed, 'closed_at' => $closedAt]);

    $this->assignmentService->reopenClosed($conversation, $operator);

    expect($previousAssignment->fresh()->closed_at->equalTo($closedAt))->toBeTrue();
    $activeAssignment = $conversation->assignments()->whereNull('closed_at')->sole();
    expect($activeAssignment->operator_id)->toBe($operator->id);
    expect($activeAssignment->assigned_at->equalTo(now()))->toBeTrue();
});

test('conversation scopes work correctly', function () {
    $pending = Conversation::factory()->pending()->create();
    $active = Conversation::factory()->active()->create();
    $closed = Conversation::factory()->closed()->create();

    expect(Conversation::pending()->count())->toBeGreaterThanOrEqual(1);
    expect(Conversation::notClosed()->count())->toBeGreaterThanOrEqual(2);
    expect(Conversation::notClosed()->pluck('id'))->not->toContain($closed->id);
});

test('a stale release cannot reopen a closed conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();
    $assigned = $this->assignmentService->take($operator, $conversation->id);

    $this->assignmentService->close($assigned, $operator);

    expect(fn () => $this->assignmentService->release($operator, $assigned))
        ->toThrow(AuthorizationException::class);
    expect($conversation->fresh()->status)->toBe(ConversationStatus::Closed);
});
