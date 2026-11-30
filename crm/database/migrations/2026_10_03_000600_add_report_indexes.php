<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for period reports and the portal: approved expenses by approval date (GSTR-3B, the expenses page), and units
 * by proof-of-delivery date (the customer dashboard's "POD available" list).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_entries', fn (Blueprint $table) => $table->index(['status', 'approved_at']));
        Schema::table('job_vehicles', fn (Blueprint $table) => $table->index('pod_received_at'));
    }

    public function down(): void
    {
        Schema::table('job_vehicles', fn (Blueprint $table) => $table->dropIndex(['pod_received_at']));
        Schema::table('expense_entries', fn (Blueprint $table) => $table->dropIndex(['status', 'approved_at']));
    }
};
