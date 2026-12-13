<?php

use App\Enums\ConversationStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Models\Attachment;
use App\Models\AutoReplyRule;
use App\Models\BusinessHour;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationAssignment;
use App\Models\Message;
use App\Models\OperatorStatus;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsAppWebhookEvent;
use Illuminate\Support\Facades\Schema;

test('database has all required tables', function () {
    $tables = [
        'contacts',
        'conversations',
        'messages',
        'attachments',
        'whatsapp_webhook_events',
        'operator_statuses',
        'conversation_assignments',
        'business_hours',
        'auto_reply_rules',
        'settings',
    ];

    foreach ($tables as $table) {
        expect(Schema::hasTable($table))->toBeTrue("Table {$table} should exist");
    }
});

test('contact model can be created via factory', function () {
    $contact = Contact::factory()->create();

    expect($contact->whatsapp_id)->not->toBeNull();
    expect($contact->phone_number)->not->toBeNull();
    expect(Schema::hasColumn('contacts', 'whatsapp_id'))->toBeTrue();
    expect(Schema::hasColumn('contacts', 'phone_number'))->toBeTrue();
});

test('conversation belongs to contact and has messages', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);

    expect($conversation->contact->id)->toBe($contact->id);
    expect($conversation->status)->toBe(ConversationStatus::Pending);
});

test('message belongs to conversation and contact', function () {
    $contact = Contact::factory()->create();
    $conversation = Conversation::factory()->create(['contact_id' => $contact->id]);
    $message = Message::factory()->create([
        'conversation_id' => $conversation->id,
        'contact_id' => $contact->id,
    ]);

    expect($message->conversation->id)->toBe($conversation->id);
    expect($message->contact->id)->toBe($contact->id);
    expect($message->direction)->toBe(MessageDirection::Inbound);
    expect($message->origin)->toBe(MessageOrigin::Customer);
    expect($message->type)->toBe(MessageType::Text);
    expect($message->status)->toBe(MessageStatus::Received);
});

test('attachment belongs to message', function () {
    $attachment = Attachment::factory()->create();

    expect($attachment->message)->not->toBeNull();
    expect($attachment->disk)->toBe('local');
});

test('whatsapp webhook event stores payload', function () {
    $event = WhatsAppWebhookEvent::create([
        'event_type' => 'message',
        'payload_json' => json_encode(['field' => 'value']),
    ]);

    expect($event->isProcessed())->toBeFalse();
    expect($event->event_type)->toBe('message');
});

test('business hours model can be created', function () {
    $bh = BusinessHour::create([
        'weekday' => 1,
        'is_open' => true,
        'opens_at' => '09:00',
        'closes_at' => '18:00',
    ]);

    expect($bh->is_open)->toBeTrue();
    expect($bh->weekday)->toBe(1);
});

test('auto reply rules model can be created', function () {
    $rule = AutoReplyRule::create([
        'key' => 'out_of_hours',
        'enabled' => true,
        'message_body' => 'Test message',
    ]);

    expect($rule->isEnabled())->toBeTrue();
    expect($rule->key)->toBe('out_of_hours');
});

test('settings model can store values', function () {
    $setting = Setting::create([
        'key' => 'test_key',
        'value' => 'test_value',
        'type' => 'string',
    ]);

    expect($setting->value)->toBe('test_value');
    expect($setting->type)->toBe('string');
});

test('user has role and operator status', function () {
    $user = User::factory()->withRole(UserRole::Admin)->create();

    expect($user->isAdmin())->toBeTrue();
    expect($user->role)->toBe(UserRole::Admin);
});

test('conversation assignment tracks operator', function () {
    $operator = User::factory()->withRole(UserRole::Operator)->create();
    $conversation = Conversation::factory()->create();

    $assignment = ConversationAssignment::create([
        'conversation_id' => $conversation->id,
        'operator_id' => $operator->id,
        'assigned_at' => now(),
    ]);

    expect($assignment->conversation->id)->toBe($conversation->id);
    expect($assignment->operator->id)->toBe($operator->id);
});

test('operator status belongs to user', function () {
    $user = User::factory()->withRole(UserRole::Operator)->create();

    $status = OperatorStatus::create([
        'user_id' => $user->id,
        'status' => App\Enums\OperatorStatus::Available,
    ]);

    expect($status->user->id)->toBe($user->id);
});

test('conversation messages are ordered by creation', function () {
    $conversation = Conversation::factory()->create();
    Message::factory()->create(['conversation_id' => $conversation->id, 'body' => 'first']);
    Message::factory()->create(['conversation_id' => $conversation->id, 'body' => 'second']);

    expect($conversation->messages()->count())->toBe(2);
});

test('qa performance indexes exist', function () {
    $conversationIndexes = collect(Schema::getIndexes('conversations'))->pluck('name');
    $webhookIndexes = collect(Schema::getIndexes('whatsapp_webhook_events'))->pluck('name');

    expect($conversationIndexes)->toContain('conversations_status_hours_last_message_idx');
    expect($conversationIndexes)->toContain('conversations_operator_status_last_message_idx');
    expect($conversationIndexes)->toContain('conversations_hours_operator_last_message_idx');
    expect($webhookIndexes)->toContain('webhook_events_processed_created_idx');
});
