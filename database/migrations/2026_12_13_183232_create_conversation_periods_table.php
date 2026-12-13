<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('title', 100)->nullable();
            $table->unsignedInteger('period_number')->default(1);
        });

        Schema::create('conversation_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_operator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('legacy_conversation_id')->nullable()->unique();
            $table->json('legacy_data')->nullable();
        });

        Schema::table('messages', function (Blueprint $table) {
            // A null period denotes the current stage of the thread.
            $table->foreignId('conversation_period_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('messages', fn (Blueprint $table) => $table->dropConstrainedForeignId('conversation_period_id'));
        Schema::dropIfExists('conversation_periods');
        Schema::table('conversations', fn (Blueprint $table) => $table->dropColumn(['title', 'period_number']));
    }
};
