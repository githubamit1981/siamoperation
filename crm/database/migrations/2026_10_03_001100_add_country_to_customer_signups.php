<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A sign-up names its country, and its state as typed or picked from the GeoNames list (with GeoNames' own code). The
 * state becomes a state record only when Admin approves the request, so anonymous sign-ups never add to the master list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_signups', function (Blueprint $table) {
            $table->foreignId('country_id')->nullable()->after('city')->constrained()->nullOnDelete();
            $table->string('state_name', 191)->nullable()->after('country_state_id');
            $table->string('state_geocode', 20)->nullable()->after('state_name');
        });
    }

    public function down(): void
    {
        Schema::table('customer_signups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('country_id');
            $table->dropColumn(['state_name', 'state_geocode']);
        });
    }
};
