<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('campaign_recipients');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('whatsapp_templates');
    }

    public function down(): void
    {
        throw new RuntimeException('The retired campaign and template data can only be restored from a database backup.');
    }
};
