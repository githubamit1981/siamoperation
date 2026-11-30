<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly totals behind the milestone turnaround report, built each night by siam:build-milestone-stats. Reading a few
 * hundred of these rows replaces reading every completed milestone of the period (hundreds of thousands a quarter).
 *
 * kind "leg": days from one completed milestone (from_name) to the next (name) on the same unit.
 * kind "step": how often a milestone (name) was completed after its planned date, and by how much.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milestone_stats', function (Blueprint $table) {
            $table->id();
            $table->char('ym', 7);                       // 2026-09
            $table->string('operation_type', 10);
            $table->string('kind', 10);                  // leg, step
            $table->string('from_name', 191)->default('');
            $table->string('name', 191);
            $table->unsignedInteger('samples')->default(0);
            $table->bigInteger('total_days')->default(0);
            $table->integer('min_days')->nullable();
            $table->integer('max_days')->nullable();
            $table->unsignedInteger('late')->default(0);
            $table->bigInteger('late_days')->default(0);
            $table->timestamp('built_at')->nullable();
            $table->index(['ym', 'operation_type', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milestone_stats');
    }
};
