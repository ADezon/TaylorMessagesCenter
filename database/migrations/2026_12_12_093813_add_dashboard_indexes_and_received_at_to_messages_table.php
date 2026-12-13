<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->timestamp('received_at')->nullable();
            $table->index(['direction', 'origin', 'created_at'], 'messages_incoming_activity_idx');
            $table->index(['direction', 'origin', 'sent_at'], 'messages_outgoing_activity_idx');
            $table->index(['direction', 'origin', 'received_at'], 'messages_received_activity_idx');
            $table->index(['conversation_id', 'direction', 'id'], 'messages_conversation_direction_idx');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table): void {
            $table->dropIndex('messages_incoming_activity_idx');
            $table->dropIndex('messages_outgoing_activity_idx');
            $table->dropIndex('messages_received_activity_idx');
            $table->dropIndex('messages_conversation_direction_idx');
            $table->dropColumn('received_at');
        });
    }
};
