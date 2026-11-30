<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the columns staff search by, so a search reads a few index entries instead of every row once the tables
 * hold millions. `job_seq` keeps the running number of each job number (SLRE2627/0012 -> 12), so typing "12" still
 * finds the job without a contains-search over every job number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->unsignedInteger('job_seq')->nullable()->after('job_no')->index();
            $table->index('sb_no');
            $table->index('be_no');
        });

        DB::getDriverName() === 'sqlite'
            ? DB::statement("UPDATE jobs SET job_seq = CAST(substr(job_no, instr(job_no, '/') + 1) AS INTEGER) WHERE instr(job_no, '/') > 0")
            : DB::statement("UPDATE jobs SET job_seq = CAST(SUBSTRING_INDEX(job_no, '/', -1) AS UNSIGNED) WHERE job_no LIKE '%/%'");

        Schema::table('lr_register', function (Blueprint $table) {
            $table->index('consignor_name');
            $table->index('consignee_name');
        });
        Schema::table('receipts', fn (Blueprint $table) => $table->index('reference_no'));
        Schema::table('parking_entries', fn (Blueprint $table) => $table->index('slip_no'));
    }

    public function down(): void
    {
        Schema::table('parking_entries', fn (Blueprint $table) => $table->dropIndex(['slip_no']));
        Schema::table('receipts', fn (Blueprint $table) => $table->dropIndex(['reference_no']));
        Schema::table('lr_register', function (Blueprint $table) {
            $table->dropIndex(['consignor_name']);
            $table->dropIndex(['consignee_name']);
        });
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropIndex(['sb_no']);
            $table->dropIndex(['be_no']);
            $table->dropIndex(['job_seq']);
            $table->dropColumn('job_seq');
        });
    }
};
