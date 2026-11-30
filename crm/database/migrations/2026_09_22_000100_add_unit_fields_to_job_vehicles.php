<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A container, air consignment or wagon is a job "unit" like a vehicle. Its seal, and the booking / flight / rake
        // it travels under, are what a road vehicle does not have.
        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->string('seal_no', 40)->nullable()->after('vehicle_size');
            $table->string('unit_ref', 60)->nullable()->after('seal_no');
        });
    }

    public function down(): void
    {
        Schema::table('job_vehicles', function (Blueprint $table) {
            $table->dropColumn(['seal_no', 'unit_ref']);
        });
    }
};
