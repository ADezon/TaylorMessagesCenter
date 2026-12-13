<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->string('language', 2)->nullable();
        });

        DB::table('contacts')->update([
            'language' => DB::table('conversations')
                ->select('manual_language')
                ->whereColumn('conversations.contact_id', 'contacts.id')
                ->whereNotNull('manual_language')
                ->orderByDesc('id')
                ->limit(1),
        ]);
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropColumn('language');
        });
    }
};
