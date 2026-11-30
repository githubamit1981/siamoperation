<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A consignee is the general counterparty master: it is the party a Lorry
 * Receipt names as consignor or consignee, and that document prints a GSTIN.
 * Without these columns the LR could only ever be typed by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consignees', function (Blueprint $table) {
            $table->string('gstin', 20)->nullable()->after('phone');
            $table->string('pan', 20)->nullable()->after('gstin');
            $table->string('pincode', 20)->nullable()->after('city');
            $table->foreignId('country_state_id')->nullable()->after('country_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('consignees', function (Blueprint $table) {
            $table->dropForeign(['country_state_id']);
            $table->dropColumn(['gstin', 'pan', 'pincode', 'country_state_id']);
        });
    }
};
