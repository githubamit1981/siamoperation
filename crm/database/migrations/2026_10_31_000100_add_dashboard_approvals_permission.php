<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The "View Dashboard Approvals" box on the Roles screen: who sees the "Waiting for approval" list on the dashboard.
 * Given to Admin and Finance to start with; Admin can tick it for any other role.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('permissions')->updateOrInsert(
            ['module' => 'dashboard_approvals', 'action' => 'view'],
            ['name' => 'dashboard_approvals.view', 'label' => 'View Dashboard Approvals', 'group' => 'General', 'created_at' => $now, 'updated_at' => $now]
        );
        $permissionId = DB::table('permissions')->where('name', 'dashboard_approvals.view')->value('id');

        foreach (DB::table('roles')->whereIn('slug', ['admin', 'finance'])->pluck('id') as $roleId) {
            DB::table('role_permission')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now]
            );
        }
    }

    public function down(): void
    {
        // The role and user grants go with the row (cascade on the permission's foreign key).
        DB::table('permissions')->where('name', 'dashboard_approvals.view')->delete();
    }
};
