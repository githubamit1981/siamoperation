<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Found by loading 100,000 jobs: the dashboard and the bell count vehicles by status and look up each
     * vehicle's latest milestone. Without these the fleet-position query took nearly a minute.
     */
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->index('status', 'jobs_status_index');
        });

        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->index(['status', 'job_id'], 'job_vehicles_status_job_id_index');
        });

        Schema::table('job_milestones', function (Blueprint $table) {
            $table->index(['job_vehicle_id', 'is_completed', 'actual_date'], 'job_milestones_vehicle_completed_date_index');
            $table->index(['is_completed', 'code', 'job_vehicle_id'], 'job_milestones_completed_code_vehicle_index');
        });
    }

    public function down(): void
    {
        Schema::table('job_milestones', function (Blueprint $table) {
            $table->dropIndex('job_milestones_vehicle_completed_date_index');
            $table->dropIndex('job_milestones_completed_code_vehicle_index');
        });
        Schema::table('job_vehicles', fn (Blueprint $table) => $table->dropIndex('job_vehicles_status_job_id_index'));
        Schema::table('jobs', fn (Blueprint $table) => $table->dropIndex('jobs_status_index'));
    }
};
