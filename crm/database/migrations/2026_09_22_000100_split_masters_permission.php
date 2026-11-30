<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Splits the single "masters.*" permission (one on/off switch for all 33 master-data registers) into seven,
 * one per MasterRegistry::PERMISSION_GROUPS: masters_parties, masters_fleet, masters_rates, masters_finance,
 * masters_operations, masters_reference, masters_company. A role can then be given, say, Fleet without Rates.
 *
 * Whatever a role or a per-user override already held on "masters.{action}" is copied onto every one of the
 * seven new modules for that action, so nobody loses access the split happens; the old "masters" permission
 * rows are then removed (cascading to role_permission and user_permission, same as any other permission).
 */
return new class extends Migration
{
    private const GROUPS = [
        'masters_parties' => 'Master Data — Parties & Agents',
        'masters_fleet' => 'Master Data — Fleet',
        'masters_rates' => 'Master Data — Rate Cards',
        'masters_finance' => 'Master Data — Charges & Tax Codes',
        'masters_operations' => 'Master Data — Cargo & Routing',
        'masters_reference' => 'Master Data — Reference',
        'masters_company' => 'Master Data — Company Setup',
    ];

    private const ACTIONS = ['view', 'create', 'edit', 'delete', 'export'];

    public function up(): void
    {
        $now = now();

        // 1. The seven new permissions (module x action), if not already there.
        foreach (self::GROUPS as $module => $label) {
            foreach (self::ACTIONS as $action) {
                DB::table('permissions')->updateOrInsert(
                    ['module' => $module, 'action' => $action],
                    ['name' => "{$module}.{$action}", 'label' => "{$label} — " . ucfirst($action), 'group' => 'Configuration', 'updated_at' => $now, 'created_at' => $now]
                );
            }
        }

        $newIds = DB::table('permissions')->whereIn('module', array_keys(self::GROUPS))
            ->get(['id', 'module', 'action'])
            ->groupBy('action');

        // 2. Copy every role's and every user's grant on the old "masters.{action}" onto all seven new modules.
        foreach (self::ACTIONS as $action) {
            $old = DB::table('permissions')->where('module', 'masters')->where('action', $action)->first();

            if (! $old) {
                continue;
            }

            $targets = $newIds[$action] ?? collect();

            $roleIds = DB::table('role_permission')->where('permission_id', $old->id)->pluck('role_id');
            foreach ($roleIds as $roleId) {
                foreach ($targets as $target) {
                    DB::table('role_permission')->updateOrInsert(
                        ['role_id' => $roleId, 'permission_id' => $target->id],
                        ['created_at' => $now, 'updated_at' => $now]
                    );
                }
            }

            $overrides = DB::table('user_permission')->where('permission_id', $old->id)->get(['user_id', 'granted']);
            foreach ($overrides as $override) {
                foreach ($targets as $target) {
                    DB::table('user_permission')->updateOrInsert(
                        ['user_id' => $override->user_id, 'permission_id' => $target->id],
                        ['granted' => $override->granted, 'created_at' => $now, 'updated_at' => $now]
                    );
                }
            }
        }

        // 3. The old "masters.*" permissions are gone; role_permission and user_permission rows referencing
        // them cascade away with the row (same foreign key behaviour as any other permission).
        DB::table('permissions')->where('module', 'masters')->delete();
    }

    public function down(): void
    {
        $now = now();

        foreach (self::ACTIONS as $action) {
            DB::table('permissions')->updateOrInsert(
                ['module' => 'masters', 'action' => $action],
                ['name' => "masters.{$action}", 'label' => 'Master Data — ' . ucfirst($action), 'group' => 'Configuration', 'updated_at' => $now, 'created_at' => $now]
            );
        }

        $old = DB::table('permissions')->where('module', 'masters')->get(['id', 'action'])->keyBy('action');
        $subIds = DB::table('permissions')->whereIn('module', array_keys(self::GROUPS))->pluck('id');

        foreach (self::ACTIONS as $action) {
            if (! isset($old[$action])) {
                continue;
            }

            $roleIds = DB::table('role_permission')->whereIn('permission_id', DB::table('permissions')
                ->whereIn('module', array_keys(self::GROUPS))->where('action', $action)->pluck('id'))
                ->pluck('role_id')->unique();

            foreach ($roleIds as $roleId) {
                DB::table('role_permission')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $old[$action]->id],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }

        DB::table('permissions')->whereIn('module', array_keys(self::GROUPS))->delete();
    }
};
