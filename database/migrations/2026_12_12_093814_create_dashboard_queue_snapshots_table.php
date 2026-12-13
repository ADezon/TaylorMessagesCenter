<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_queue_snapshots', function (Blueprint $table): void {
            $table->date('snapshot_on')->primary();
            $table->unsignedInteger('pending');
            $table->unsignedInteger('active');
            $table->unsignedInteger('out_of_hours');
            $table->json('assigned_counts');
            $table->timestamp('captured_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_queue_snapshots');
    }
};
