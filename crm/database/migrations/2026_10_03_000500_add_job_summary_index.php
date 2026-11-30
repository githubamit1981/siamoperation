<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One index the dashboard's job charts (by month, by mode, by lane) can be answered from without reading the job rows:
 * it carries the date and both grouping columns, after deleted_at, which every job query filters on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', fn (Blueprint $table) => $table->index(['deleted_at', 'job_date', 'operation_type', 'trade_lane_id'], 'jobs_summary_index'));
    }

    public function down(): void
    {
        Schema::table('jobs', fn (Blueprint $table) => $table->dropIndex('jobs_summary_index'));
    }
};
