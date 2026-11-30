<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Freight forwarding, phase 1: the carrier booking of a sea job, its separate
 * cut-offs, FCL or LCL, and prepaid or collect freight. The existing cut_off_on
 * stays as the gate / CY cut-off, and mawb_no keeps the master B/L number, so no
 * existing data moves.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->string('load_type', 10)->nullable()->after('container_type');
            $table->string('freight_terms', 10)->nullable()->after('load_type');
            $table->string('booking_no', 60)->nullable()->after('freight_terms');
            $table->date('booking_on')->nullable()->after('booking_no');
            $table->date('booking_valid_until')->nullable()->after('booking_on');
            $table->string('equipment_requested', 120)->nullable()->after('booking_valid_until');
            $table->string('empty_depot', 191)->nullable()->after('equipment_requested');
            $table->date('si_cut_off_on')->nullable()->after('cut_off_on');
            $table->date('vgm_cut_off_on')->nullable()->after('si_cut_off_on');
            $table->date('si_sent_on')->nullable()->after('vgm_cut_off_on');
            $table->index('booking_no');
            $table->index('hbl_awb_cn_no');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropIndex(['booking_no']);
            $table->dropIndex(['hbl_awb_cn_no']);
            $table->dropColumn(['load_type', 'freight_terms', 'booking_no', 'booking_on', 'booking_valid_until', 'equipment_requested', 'empty_depot', 'si_cut_off_on', 'vgm_cut_off_on', 'si_sent_on']);
        });
    }
};
