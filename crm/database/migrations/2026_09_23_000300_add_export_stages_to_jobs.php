<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The stages of an export that come before and after the shipping bill and let-export order the job already records.
        Schema::table('jobs', function (Blueprint $table) {
            $table->date('forwarding_note_on')->nullable()->after('cfs_out_on');
            $table->date('gate_in_on')->nullable()->after('forwarding_note_on');
            $table->date('stuffing_on')->nullable()->after('gate_in_on');
            $table->string('vgm_no', 60)->nullable()->after('stuffing_on');
            $table->decimal('vgm_weight', 18, 3)->nullable()->after('vgm_no');
            $table->date('vgm_on')->nullable()->after('vgm_weight');
            $table->date('shipped_on_board_on')->nullable()->after('vgm_on');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropColumn(['forwarding_note_on', 'gate_in_on', 'stuffing_on', 'vgm_no', 'vgm_weight', 'vgm_on', 'shipped_on_board_on']);
        });
    }
};
