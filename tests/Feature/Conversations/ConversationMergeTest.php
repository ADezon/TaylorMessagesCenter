<?php

use App\Enums\ConversationStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('legacy threads merge into the active thread without losing history and can be restored', function () {
    // MySQL index changes commit transactions. Isolate the pre-migration schema on a separate connection.
    $operator = User::factory()->create();
    $default = DB::getDefaultConnection();
    config(['database.connections.merge' => ['prefix' => 'merge_'] + config("database.connections.$default")]);
    DB::setDefaultConnection('merge');
    try {
        foreach (['conversations', 'contacts', 'conversation_assignments', 'conversation_tag', 'conversation_periods', 'messages', 'tags'] as $table) {
            DB::statement("CREATE TEMPORARY TABLE merge_{$table} LIKE {$table}");
        }
        DB::statement('ALTER TABLE merge_conversations DROP INDEX conversations_contact_id_unique');
        $contact = Contact::factory()->create();
        $previous = Conversation::factory()->closed()->for($contact)->create(['started_at' => now()->subDays(3), 'closed_at' => now()->subDay()]);
        $current = Conversation::factory()->active()->for($contact)->for($operator, 'assignedOperator')->create();
        $previous->assignments()->create(['operator_id' => $operator->id, 'closed_at' => now()->subDay()]);
        $tags = Tag::factory()->count(2)->create();
        $previous->tags()->attach($tags->modelKeys());
        $current->tags()->attach($tags->first());
        $old = Message::factory()->for($previous, 'conversation')->for($contact)->create();
        $new = Message::factory()->for($current, 'conversation')->for($contact)->create();

        $migration = require database_path('migrations/2026_12_13_183233_unify_contact_conversations.php');
        $migration->up();

        expect($contact->conversations()->sole()->id)->toBe($current->id)
            ->and($current->fresh()->status)->toBe(ConversationStatus::Active)
            ->and($current->tags()->count())->toBe(2)
            ->and($current->assignments()->sole()->operator_id)->toBe($operator->id)
            ->and($current->messages()->count())->toBe(2)
            ->and($old->fresh()->conversation_period_id)->toBe(DB::table('conversation_periods')->sole()->id)
            ->and($new->fresh()->conversation_period_id)->toBeNull();

        $migration->down();
        expect($contact->conversations()->count())->toBe(2)
            ->and($previous->messages()->sole()->id)->toBe($old->id)
            ->and($current->messages()->sole()->id)->toBe($new->id)
            ->and($previous->tags()->count())->toBe(2)
            ->and($current->tags()->count())->toBe(1)
            ->and($previous->assignments()->sole()->operator_id)->toBe($operator->id);
    } finally {
        DB::setDefaultConnection($default);
        DB::purge('merge');
    }
});
