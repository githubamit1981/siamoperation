<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where the bill of lading / airway bill stands: cargo cannot be handed over until the right document has been released.
        Schema::table('jobs', function (Blueprint $table) {
            $table->string('bl_type', 20)->nullable()->after('hbl_awb_cn_date');
            $table->string('bl_status', 20)->default('not_issued')->after('bl_type');
            $table->date('bl_issued_on')->nullable()->after('bl_status');
            $table->date('bl_released_on')->nullable()->after('bl_issued_on');
            $table->date('bl_surrendered_on')->nullable()->after('bl_released_on');
            $table->foreignId('bl_released_by')->nullable()->after('bl_surrendered_on')->constrained('users')->nullOnDelete();
            $table->text('bl_hold_override_reason')->nullable()->after('bl_released_by');
            $table->index('bl_status');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropIndex(['bl_status']);
            $table->dropConstrainedForeignId('bl_released_by');
            $table->dropColumn(['bl_type', 'bl_status', 'bl_issued_on', 'bl_released_on', 'bl_surrendered_on', 'bl_hold_override_reason']);
        });
    }
};
