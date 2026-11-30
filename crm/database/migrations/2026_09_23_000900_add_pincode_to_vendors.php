<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vendors already had `country_id` and `country_state_id` columns, but the Vendor form never offered
 * Country, State or a PIN code - only City. This adds the missing PIN code column (same as
 * `customers.pincode`), and MasterRegistry now offers all four on the form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('pincode', 20)->nullable()->after('city');
        });
    }

    public function down(): void
    {
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn('pincode');
        });
    }
};
