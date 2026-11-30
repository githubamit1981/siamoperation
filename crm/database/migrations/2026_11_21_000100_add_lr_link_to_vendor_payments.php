<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A transporter's LR advance or trip balance paid from the payments list is a vendor payment tied to its LR, so it can
 * be traced and the same part is never paid twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendor_payments', function (Blueprint $table) {
            $table->foreignId('lr_register_id')->nullable()->after('vendor_id')->constrained('lr_register')->nullOnDelete();
            $table->string('lr_part', 10)->nullable()->after('lr_register_id');
            $table->unique(['lr_register_id', 'lr_part']);
        });
    }

    public function down(): void
    {
        Schema::table('vendor_payments', function (Blueprint $table) {
            // The foreign key first: MySQL uses the unique index for it and will not drop the index while the key needs it.
            $table->dropForeign(['lr_register_id']);
            $table->dropUnique(['lr_register_id', 'lr_part']);
            $table->dropColumn(['lr_register_id', 'lr_part']);
        });
    }
};
