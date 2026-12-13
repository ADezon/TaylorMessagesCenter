<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('whatsapp_profile_name')->nullable();
            $table->json('whatsapp_template_parameters')->nullable();
            $table->foreignId('reopening_for_message_id')->nullable()->constrained('messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reopening_for_message_id');
            $table->dropColumn(['whatsapp_profile_name', 'whatsapp_template_parameters']);
        });
    }
};
