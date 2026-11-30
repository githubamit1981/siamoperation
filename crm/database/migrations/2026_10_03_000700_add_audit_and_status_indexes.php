<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The audit log read newest first (it grows by millions of rows), and job counts by status answered from the index alone
 * (the dashboard pipeline and the bell count open jobs by status on every refresh).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activity_logs', fn (Blueprint $table) => $table->index(['created_at', 'id']));
        Schema::table('jobs', fn (Blueprint $table) => $table->index(['status', 'deleted_at']));
    }

    public function down(): void
    {
        Schema::table('jobs', fn (Blueprint $table) => $table->dropIndex(['status', 'deleted_at']));
        Schema::table('activity_logs', fn (Blueprint $table) => $table->dropIndex(['created_at', 'id']));
    }
};
