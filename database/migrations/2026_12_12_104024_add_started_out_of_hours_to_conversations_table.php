<?php

use App\Enums\ConversationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->boolean('started_out_of_hours')->default(false);
        });

        DB::table('conversations')
            ->where('out_of_hours', true)
            ->orWhere('status', ConversationStatus::OutOfHours->value)
            ->orWhereNotNull('out_of_hours_auto_reply_sent_at')
            ->update(['started_out_of_hours' => true]);
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('started_out_of_hours');
        });
    }
};
