<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which shipment types a required-for-billing document applies to. A Kalitala parking
        // slip means nothing on a domestic move, so it must not block billing there.
        Schema::table('document_types', function (Blueprint $table) {
            $table->boolean('applies_export')->default(true)->after('required_for_billing');
            $table->boolean('applies_import')->default(true)->after('applies_export');
            $table->boolean('applies_domestic')->default(true)->after('applies_import');
        });

        DB::table('document_types')
            ->whereIn('name', ['Kalitala Parking Slip', 'CWC Parking Slip', 'Cargo Manifest'])
            ->update(['applies_domestic' => false]);

        // Per-user saved filters for any list or report (F-JOB-04, F-RPT-12).
        Schema::create('saved_filters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('area', 40);      // jobs, reports.transport-record, ...
            $table->string('name', 80);
            $table->json('query');
            $table->timestamps();

            $table->unique(['user_id', 'area', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_filters');

        Schema::table('document_types', function (Blueprint $table) {
            $table->dropColumn(['applies_export', 'applies_import', 'applies_domestic']);
        });
    }
};
