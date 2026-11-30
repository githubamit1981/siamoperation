<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Makes every box on the role screen mean something:
 * - adds "export_realisation.export" (the realisation CSV needed only View until now), granted to Admin and Finance;
 * - removes the boxes no screen or action ever checked (for example LR Delete or Receipts Edit: those features do not
 *   exist), so ticking or clearing them can no longer mislead anyone.
 * Only permission rows change here, no tables or columns.
 */
return new class extends Migration
{
    private const UNUSED = [
        'audit.export', 'compliance.create', 'compliance.delete', 'compliance.edit', 'compliance.export',
        'cost_sheets.delete', 'cost_sheets.finalise', 'detention.create', 'detention.delete', 'detention.export',
        'detention.finalise', 'expenses.finalise', 'licences.export', 'lr.delete', 'lr.export',
        'masters_company.export', 'masters_finance.export', 'masters_fleet.export', 'masters_operations.export',
        'masters_parties.export', 'masters_rates.export', 'masters_reference.export', 'milestones.export',
        'parking.export', 'quotations.export', 'receipts.delete', 'receipts.edit', 'receipts.finalise', 'roles.export',
        'trade_lanes.export', 'users.export', 'vehicles.export', 'vehicles.finalise', 'vendor_bills.finalise',
    ];

    public function up(): void
    {
        $now = now();

        DB::table('permissions')->updateOrInsert(
            ['module' => 'export_realisation', 'action' => 'export'],
            ['name' => 'export_realisation.export', 'label' => 'Export Export Realisation', 'group' => 'Finance', 'created_at' => $now, 'updated_at' => $now]
        );

        $permissionId = DB::table('permissions')->where('name', 'export_realisation.export')->value('id');

        foreach (DB::table('roles')->whereIn('slug', ['admin', 'finance'])->pluck('id') as $roleId) {
            DB::table('role_permission')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $permissionId],
                ['created_at' => $now, 'updated_at' => $now]
            );
        }

        // Role and user grants go with the rows (cascade on the permission's foreign key).
        DB::table('permissions')->whereIn('name', self::UNUSED)->delete();
    }

    public function down(): void
    {
        // The removed boxes guarded nothing; `php artisan siam:sync-permissions` recreates whatever the registry lists.
        DB::table('permissions')->where('name', 'export_realisation.export')->delete();
    }
};
