<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds "jobs.close": closing a job that has cleared its checklist. Granted to the Admin and Operation roles. Until now
 * closing needed "jobs.finalise" (Admin and Finance), which also covers cancelling a job; that stays as it is, and
 * closing with checklist items still open needs both. Only permission rows change here, no tables or columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['module' => 'jobs', 'action' => 'close'],
            ['name' => 'jobs.close', 'label' => 'Close Jobs / Bookings', 'group' => 'Operations', 'created_at' => $now, 'updated_at' => $now]
        );

        $permissionId = DB::table('permissions')->where('name', 'jobs.close')->value('id');

        foreach (DB::table('roles')->whereIn('slug', ['admin', 'operation'])->pluck('id') as $roleId) {
            DB::table('role_permission')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now]
            );
        }
    }

    public function down(): void
    {
        // The role and user grants go with the row (cascade on the permission's foreign key).
        DB::table('permissions')->where('name', 'jobs.close')->delete();
    }
};
