<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->index(['status', 'out_of_hours', 'last_message_at'], 'conversations_status_hours_last_message_idx');
            $table->index(['assigned_operator_id', 'status', 'last_message_at'], 'conversations_operator_status_last_message_idx');
            $table->index(['out_of_hours', 'assigned_operator_id', 'last_message_at'], 'conversations_hours_operator_last_message_idx');
        });

        Schema::table('whatsapp_webhook_events', function (Blueprint $table) {
            $table->index(['processed_at', 'created_at'], 'webhook_events_processed_created_idx');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_webhook_events', function (Blueprint $table) {
            $table->dropIndex('webhook_events_processed_created_idx');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex('conversations_hours_operator_last_message_idx');
            $table->dropIndex('conversations_operator_status_last_message_idx');
            $table->dropIndex('conversations_status_hours_last_message_idx');
        });
    }
};
