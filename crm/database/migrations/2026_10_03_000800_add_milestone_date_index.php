<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Completed milestones by date, for the turnaround report's period (milestones run to the tens of millions). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_milestones', fn (Blueprint $table) => $table->index(['actual_date', 'is_completed']));
    }

    public function down(): void
    {
        Schema::table('job_milestones', fn (Blueprint $table) => $table->dropIndex(['actual_date', 'is_completed']));
    }
};
