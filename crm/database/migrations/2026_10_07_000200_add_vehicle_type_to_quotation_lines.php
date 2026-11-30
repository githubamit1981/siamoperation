<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A quotation can price several kinds of truck (3 x 32 ft at one rate, 2 x 20 ft at another), so the vehicle type moves
 * onto each charge line. A quotation's existing single type is copied onto its per-vehicle lines, so nothing is lost; the
 * quotation's own column stays, kept as the one type when all its lines agree (for anything still reading it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->foreignId('vehicle_type_id')->nullable()->after('charge_head_id')->constrained('vehicle_types')->nullOnDelete();
        });

        DB::table('quotations')->whereNotNull('vehicle_type_id')->orderBy('id')->select(['id', 'vehicle_type_id'])
            ->each(function ($quotation) {
                DB::table('quotation_lines')->where('quotation_id', $quotation->id)->where('basis', 'per_vehicle')
                    ->update(['vehicle_type_id' => $quotation->vehicle_type_id]);
            });
    }

    public function down(): void
    {
        Schema::table('quotation_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('vehicle_type_id');
        });
    }
};
