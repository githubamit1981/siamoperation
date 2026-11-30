<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paying vendors as a decision:
 * - vendor_bills.tds_percent: the TDS rate kept on a bill, so its TDS follows the bill's basic amount and can be changed
 *   per bill (0 for a vendor with a lower-deduction certificate). Empty means the TDS was typed as an amount.
 * - the "Vendor Payments" boxes on the role screen: View (the Pay vendors list) and Create (record a payment), for Admin
 *   and Finance. Recording a payment no longer comes with approving bills.
 * - approving a vendor bill for payment becomes Admin's: the box is taken off the Finance role (it can be ticked again on
 *   the role screen). Rights given to one person on their user page are left as they are.
 */
return new class extends Migration
{
    private const NEW = [
        'vendor_payments.view' => ['view', 'View Vendor Payments'],
        'vendor_payments.create' => ['create', 'Create Vendor Payments'],
    ];

    public function up(): void
    {
        Schema::table('vendor_bills', function (Blueprint $t) {
            $t->decimal('tds_percent', 6, 3)->nullable()->after('tds_amount');
        });

        $now = now();
        $roles = DB::table('roles')->whereIn('slug', ['admin', 'finance'])->pluck('id');

        foreach (self::NEW as $name => [$action, $label]) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $name],
                ['module' => 'vendor_payments', 'action' => $action, 'label' => $label, 'group' => 'Finance', 'created_at' => $now, 'updated_at' => $now]
            );
            $permissionId = DB::table('permissions')->where('name', $name)->value('id');

            foreach ($roles as $roleId) {
                DB::table('role_permission')->updateOrInsert(['role_id' => $roleId, 'permission_id' => $permissionId], ['created_at' => $now, 'updated_at' => $now]);
            }
        }

        $approve = DB::table('permissions')->where('name', 'vendor_bills.approve')->value('id');
        $finance = DB::table('roles')->where('slug', 'finance')->value('id');
        if ($approve && $finance) {
            DB::table('role_permission')->where('role_id', $finance)->where('permission_id', $approve)->delete();
        }
    }

    public function down(): void
    {
        DB::table('permissions')->whereIn('name', array_keys(self::NEW))->delete();

        Schema::table('vendor_bills', fn (Blueprint $t) => $t->dropColumn('tds_percent'));
    }
};
