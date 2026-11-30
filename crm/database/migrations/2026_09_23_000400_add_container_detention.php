<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Equipment detention: what a shipping line charges for keeping its container outside the port, after a number of free days.
        // Import: from the full container leaving the port / CFS until the empty is returned. Export: from the empty being picked up
        // until it is gated in at the port. Separate from port demurrage, which counts the days the cargo sits inside the port.
        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->date('equipment_out_on')->nullable()->after('unit_ref');
            $table->date('equipment_in_on')->nullable()->after('equipment_out_on');
            $table->string('depot_name', 191)->nullable()->after('equipment_in_on');
        });

        Schema::table('port_free_time_rules', function (Blueprint $table) {
            $table->unsignedSmallInteger('detention_free_days')->nullable()->after('rate_per_day');
            $table->decimal('detention_rate_per_day', 18, 4)->nullable()->after('detention_free_days');
        });

        Schema::table('jobs', function (Blueprint $table) {
            $table->unsignedSmallInteger('equipment_free_days')->nullable()->after('demurrage_per_day');
            $table->decimal('equipment_rate_per_day', 18, 4)->nullable()->after('equipment_free_days');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn(['equipment_free_days', 'equipment_rate_per_day']);
        });

        Schema::table('port_free_time_rules', function (Blueprint $table) {
            $table->dropColumn(['detention_free_days', 'detention_rate_per_day']);
        });

        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->dropColumn(['equipment_out_on', 'equipment_in_on', 'depot_name']);
        });
    }
};
