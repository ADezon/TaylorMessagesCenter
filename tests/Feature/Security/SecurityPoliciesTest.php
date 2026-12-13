<?php

use App\Enums\ConversationStatus;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('admin can view any conversation', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $conversation = Conversation::factory()->create();

    expect($admin->can('view', $conversation))->toBeTrue();
});

test('supervisor can view any conversation', function () {
    $supervisor = User::factory()->withRole(UserRole::Supervisor)->create();
    $conversation = Conversation::factory()->create();

    expect($supervisor->can('view', $conversation))->toBeTrue();
});

test('operator can view pending conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    expect($operator->can('view', $conversation))->toBeTrue();
});

test('operator can view their assigned conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Active,
    ]);

    expect($operator->can('view', $conversation))->toBeTrue();
});

test('operator cannot view another operators conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOp = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $otherOp->id,
        'status' => ConversationStatus::Active,
    ]);

    expect($operator->can('view', $conversation))->toBeFalse();
});

test('operator cannot take an assigned conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOp = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $otherOp->id,
        'status' => ConversationStatus::Assigned,
    ]);

    expect($operator->can('take', $conversation))->toBeFalse();
});

test('operator can take a pending conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->pending()->create();

    expect($operator->can('take', $conversation))->toBeTrue();
});

test('operator cannot reply to closed conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->closed()->create([
        'assigned_operator_id' => $operator->id,
    ]);

    expect($operator->can('reply', $conversation))->toBeFalse();
});

test('operator can reply to their assigned conversation', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $operator->id,
        'status' => ConversationStatus::Active,
    ]);

    expect($operator->can('reply', $conversation))->toBeTrue();
});

test('admin can close any open conversation', function () {
    $admin = User::factory()->withRole(UserRole::Admin)->create();
    $conversation = Conversation::factory()->pending()->create();

    expect($admin->can('close', $conversation))->toBeTrue();
});

test('attachment policy delegates to conversation policy', function () {
    Storage::fake('local');
    Storage::disk('local')->put('test/secure.jpg', 'content');

    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $otherOp = User::factory()->withRole(UserRole::Operator)->create();

    $conversation = Conversation::factory()->create([
        'assigned_operator_id' => $otherOp->id,
        'status' => ConversationStatus::Active,
    ]);

    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $conversation->contact_id,
    ]);

    $attachment = Attachment::factory()->create([
        'message_id' => $message->id,
        'path' => 'test/secure.jpg',
        'disk' => 'local',
    ]);

    expect($operator->can('view', $attachment))->toBeFalse();

    $admin = User::factory()->withRole(UserRole::Admin)->create();
    expect($admin->can('view', $attachment))->toBeTrue();
});
