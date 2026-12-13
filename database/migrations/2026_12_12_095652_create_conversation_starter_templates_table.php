<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_starter_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('language', 10);
            $table->text('description');
            $table->timestamps();

            $table->unique(['name', 'language']);
        });

        DB::table('conversation_starter_templates')->insert([
            'name' => 'general_info',
            'language' => 'en',
            'description' => 'Información general en inglés.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_starter_templates');
    }
};
