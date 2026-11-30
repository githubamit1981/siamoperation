<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The date of a vehicle's latest completed milestone, kept on the vehicle so "stuck for N days" is one indexed
        // comparison instead of a sub-query per vehicle. JobMilestone keeps it current.
        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->date('last_milestone_on')->nullable();
            $table->index(['status', 'last_milestone_on'], 'job_vehicles_status_last_milestone_index');
        });

        DB::statement('update job_vehicles set last_milestone_on = (select max(m.actual_date) from job_milestones m where m.job_vehicle_id = job_vehicles.id and m.is_completed = 1)');
    }

    public function down(): void
    {
        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->dropIndex('job_vehicles_status_last_milestone_index');
            $table->dropColumn('last_milestone_on');
        });
    }
};
