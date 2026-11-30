<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A truck's LR charges paid to the transporter (hamali, surcharge, risk, statistical) are booked as expenses beside its
 * trip freight, so an expense linked to an LR now says which of the LR's amounts it carries. The ones already linked are
 * the trip freight. Two charge heads the LR charges need are added where missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_entries', function (Blueprint $table) {
            $table->string('lr_charge', 30)->nullable()->after('lr_register_id');
        });

        DB::table('expense_entries')->whereNotNull('lr_register_id')->update(['lr_charge' => 'trip_freight']);

        $sac = DB::table('hsn_sac_codes')->where('code', '996729')->value('id');
        $order = (int) DB::table('charge_heads')->max('sort_order');
        foreach (['LRSUR' => 'LR Surcharge', 'RISK' => 'Risk Charges'] as $code => $name) {
            if (! DB::table('charge_heads')->where('code', $code)->exists()) {
                DB::table('charge_heads')->insert([
                    'name' => $name, 'code' => $code, 'hsn_sac_code_id' => $sac, 'applies_to' => 'both', 'default_basis' => 'per_vehicle',
                    'is_detention' => false, 'is_parking' => false, 'is_pass_through' => false, 'sort_order' => ++$order, 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('expense_entries', function (Blueprint $table) {
            $table->dropColumn('lr_charge');
        });
    }
};
