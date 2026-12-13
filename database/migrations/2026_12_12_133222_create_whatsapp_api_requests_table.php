<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_api_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('operation', 64);
            $table->string('method', 8);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->integer('meta_code')->nullable();
            $table->integer('meta_subcode')->nullable();
            $table->string('meta_trace_id', 64)->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_api_requests');
    }
};
