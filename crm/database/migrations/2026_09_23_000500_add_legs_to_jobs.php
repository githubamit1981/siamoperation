<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A door-to-door movement is several legs (for example a sea leg, then a road leg from the port). Each leg is its own job,
        // in its own mode, with its own units, milestones and billing; a leg points to the job it is a leg of.
        Schema::table('jobs', function (Blueprint $table) {
            $table->foreignId('parent_job_id')->nullable()->after('master_shipment_id')->constrained('jobs')->nullOnDelete();
            $table->string('leg_label', 100)->nullable()->after('parent_job_id');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_job_id');
            $table->dropColumn('leg_label');
        });
    }
};
