<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Udyam (MSME) registration number and the MSME category (micro, small, medium) of every kind of
 * party: customers, consignees, vendors and agents, and the customer portal sign-ups. Billing entities already carry their own udyam_no.
 */
return new class extends Migration
{
    /** The parties, and the portal sign-ups that become customers on approval. */
    private const TABLES = ['customers', 'consignees', 'vendors', 'agents', 'customer_signups'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            // Placed after the PAN where the table has one (agents do not).
            $hasPan = Schema::hasColumn($table, 'pan');

            Schema::table($table, function (Blueprint $t) use ($hasPan) {
                $udyam = $t->string('udyam_no', 30)->nullable();
                $hasPan ? $udyam->after('pan') : null;
                $t->string('msme_category', 10)->nullable()->after('udyam_no');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['udyam_no', 'msme_category']));
        }
    }
};
