<?php

namespace App\Support;

/**
 * The single source of truth for the module x action permission matrix.
 * Seeders and the role-editing screen both read from here, so adding a module
 * in one place is enough.
 */
class PermissionRegistry
{
    public const VIEW = 'view';
    public const CREATE = 'create';
    public const EDIT = 'edit';
    public const DELETE = 'delete';
    public const FINALISE = 'finalise';
    public const EXPORT = 'export';
    public const APPROVE = 'approve';
    // Closing a job: Admin and Operation. Kept apart from finalise, which also covers cancelling a job and closing
    // one with checklist items still open.
    public const CLOSE = 'close';

    /**
     * Each module lists only the actions the code really checks, so every box on the role screen does something.
     * Add an action here only together with the check that enforces it (PermissionMatrixTest guards this).
     *
     * @return array<string, array{label:string, group:string, actions:string[]}>
     */
    public static function modules(): array
    {
        $full = [self::VIEW, self::CREATE, self::EDIT, self::DELETE, self::EXPORT];
        $masterActions = [self::VIEW, self::CREATE, self::EDIT, self::DELETE];
        $txnActions = [self::VIEW, self::CREATE, self::EDIT, self::DELETE, self::FINALISE, self::EXPORT];

        return [
            'dashboard' => ['label' => 'Dashboard', 'group' => 'General', 'actions' => [self::VIEW]],
            // The "Waiting for approval" list on the dashboard. Each line in it still needs that approval's own box.
            'dashboard_approvals' => ['label' => 'Dashboard Approvals', 'group' => 'General', 'actions' => [self::VIEW]],

            'quotations' => ['label' => 'Quotations', 'group' => 'Operations', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::DELETE, self::FINALISE]],
            'jobs' => ['label' => 'Jobs / Bookings', 'group' => 'Operations', 'actions' => array_merge($txnActions, [self::CLOSE])],
            'vehicles' => ['label' => 'Job Vehicles', 'group' => 'Operations', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::DELETE]],
            'milestones' => ['label' => 'Milestones', 'group' => 'Operations', 'actions' => [self::VIEW, self::EDIT]],
            // An LR is never deleted; finalise is cancelling one, which voids its number.
            'lr' => ['label' => 'LR Management', 'group' => 'Operations', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::FINALISE]],
            'parking' => ['label' => 'Parking Register', 'group' => 'Operations', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::DELETE]],

            // Detention is worked out from the milestones: edit recalculates it, approve overrides the figures.
            'detention' => ['label' => 'Detention', 'group' => 'Finance', 'actions' => [self::VIEW, self::EDIT, self::APPROVE]],
            'expenses' => ['label' => 'Expenses & Cost Booking', 'group' => 'Finance', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::DELETE, self::EXPORT, self::APPROVE]],
            // Approve is approving a bill for payment (Admin by default); paying it is Vendor Payments.
            'vendor_bills' => ['label' => 'Vendor Bills', 'group' => 'Finance', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::DELETE, self::EXPORT, self::APPROVE]],
            // View is the Pay vendors list across jobs; Create is recording a payment against approved bills.
            'vendor_payments' => ['label' => 'Vendor Payments', 'group' => 'Finance', 'actions' => [self::VIEW, self::CREATE]],
            'cost_sheets' => ['label' => 'Cost Sheets', 'group' => 'Finance', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::EXPORT, self::APPROVE]],
            'invoices' => ['label' => 'Billing & Invoices', 'group' => 'Finance', 'actions' => $txnActions],
            // A receipt is not edited or deleted once saved.
            'receipts' => ['label' => 'Receipts & Payments', 'group' => 'Finance', 'actions' => [self::VIEW, self::CREATE, self::EXPORT]],
            'agent_ledger' => ['label' => 'Agent Ledger', 'group' => 'Finance', 'actions' => [self::VIEW, self::CREATE, self::EXPORT]],
            'export_realisation' => ['label' => 'Export Realisation', 'group' => 'Finance', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::EXPORT]],

            'documents' => ['label' => 'Documents', 'group' => 'Compliance', 'actions' => $full],
            'licences' => ['label' => 'Licences (Advance Authorisation / EPCG)', 'group' => 'Compliance', 'actions' => [self::VIEW, self::CREATE, self::EDIT, self::DELETE]],
            // Exceptions are raised by the system; approve overrides one or signs off a job.
            'compliance' => ['label' => 'Compliance', 'group' => 'Compliance', 'actions' => [self::VIEW, self::APPROVE]],

            // Master Data is split by MasterRegistry::PERMISSION_GROUPS, so a role can be given, say,
            // Fleet without Rates, instead of one all-or-nothing switch for all 33 registers.
            // Approve here means "finalise a Customer, Vendor, Consignee or Agent" (F-PARTY-APPROVE) -
            // deliberately only on this one Master Data group, not the other six.
            'masters_parties' => ['label' => 'Master Data — Parties & Agents', 'group' => 'Configuration', 'actions' => array_merge($masterActions, [self::APPROVE])],
            'masters_fleet' => ['label' => 'Master Data — Fleet', 'group' => 'Configuration', 'actions' => $masterActions],
            'masters_rates' => ['label' => 'Master Data — Rate Cards', 'group' => 'Configuration', 'actions' => $masterActions],
            'masters_finance' => ['label' => 'Master Data — Charges & Tax Codes', 'group' => 'Configuration', 'actions' => $masterActions],
            'masters_operations' => ['label' => 'Master Data — Cargo & Routing', 'group' => 'Configuration', 'actions' => $masterActions],
            'masters_reference' => ['label' => 'Master Data — Reference', 'group' => 'Configuration', 'actions' => $masterActions],
            'masters_company' => ['label' => 'Master Data — Company Setup', 'group' => 'Configuration', 'actions' => $masterActions],
            'trade_lanes' => ['label' => 'Trade Lanes', 'group' => 'Configuration', 'actions' => $masterActions],
            'reports' => ['label' => 'Reports', 'group' => 'Reporting', 'actions' => [self::VIEW, self::EXPORT]],
            // view: sign-ups, queries, uploads, disputes; edit: answer queries, review uploads, resolve disputes; approve: customer sign-ups.
            'customer_portal' => ['label' => 'Customer Portal', 'group' => 'Operations', 'actions' => [self::VIEW, self::EDIT, self::APPROVE]],

            'users' => ['label' => 'Users', 'group' => 'Administration', 'actions' => $masterActions],
            'roles' => ['label' => 'Roles & Permissions', 'group' => 'Administration', 'actions' => $masterActions],
            'settings' => ['label' => 'System Settings', 'group' => 'Administration', 'actions' => [self::VIEW, self::EDIT]],
            'audit' => ['label' => 'Audit & Activity Log', 'group' => 'Administration', 'actions' => [self::VIEW]],
            'backups' => ['label' => 'Backups', 'group' => 'Administration', 'actions' => [self::VIEW, self::CREATE, self::EXPORT, self::DELETE]],
        ];
    }

    /** @return array<int, array{name:string, module:string, action:string, label:string, group:string}> */
    public static function all(): array
    {
        $permissions = [];

        foreach (self::modules() as $module => $meta) {
            foreach ($meta['actions'] as $action) {
                $permissions[] = [
                    'name' => "{$module}.{$action}",
                    'module' => $module,
                    'action' => $action,
                    'label' => self::actionLabel($action) . ' ' . $meta['label'],
                    'group' => $meta['group'],
                ];
            }
        }

        return $permissions;
    }

    public static function actionLabel(string $action): string
    {
        return match ($action) {
            self::VIEW => 'View',
            self::CREATE => 'Create',
            self::EDIT => 'Edit',
            self::DELETE => 'Delete',
            self::FINALISE => 'Finalise',
            self::EXPORT => 'Export',
            self::APPROVE => 'Approve',
            self::CLOSE => 'Close',
            default => ucfirst($action),
        };
    }

    /**
     * Baseline role grants.
     *
     * Operation is entry and modify only - it cannot delete, finalise or
     * approve. It may close a job that has cleared its checklist; only Admin
     * closes one with items still open (that needs finalise too). Finance mirrors the client's Login Module sheet, which grants
     * Finance entry/modify plus the approvals it owns, but NOT delete rights;
     * only Admin deletes. (Scope 3.1 states Finance has full delete rights -
     * that conflicts with the source workbook and is flagged for the client.)
     */
    public static function roleGrants(string $roleSlug): array
    {
        $all = collect(self::all())->pluck('name');

        return match ($roleSlug) {
            'admin' => $all->all(),

            'finance' => $all->reject(function (string $name) {
                [$module, $action] = explode('.', $name);

                if ($action === self::DELETE) {
                    return true;
                }

                // Closing a job is for Admin and Operation, who run it to the end.
                if ($action === self::CLOSE) {
                    return true;
                }

                // Finance approves what it owns (Detention, Expenses, Vendor Bills, Cost Sheets, ...); finalising a
                // party record itself is deliberately admin-only, so it is excluded here even though the module isn't.
                if ($module === 'masters_parties' && $action === self::APPROVE) {
                    return true;
                }

                // Giving an outsider a login to a customer's data is Admin's call, like approving the customer itself.
                if ($module === 'customer_portal' && $action === self::APPROVE) {
                    return true;
                }

                // Which vendor bills get paid is Admin's decision; Finance records the payments (vendor_payments).
                if ($module === 'vendor_bills' && $action === self::APPROVE) {
                    return true;
                }

                return in_array($module, ['users', 'roles', 'settings', 'backups'], true);
            })->values()->all(),

            'operation' => $all->reject(function (string $name) {
                [$module, $action] = explode('.', $name);

                if (in_array($action, [self::DELETE, self::FINALISE, self::APPROVE], true)) {
                    return true;
                }

                // Operation enters costs but does not run billing or admin, nor watch the approvals it cannot give.
                if (in_array($module, ['invoices', 'receipts', 'vendor_payments', 'agent_ledger', 'export_realisation', 'users', 'roles', 'settings', 'audit', 'backups', 'dashboard_approvals'], true)) {
                    return true;
                }

                // Masters are readable but maintained by Admin.
                if (in_array($module, ['masters_parties', 'masters_fleet', 'masters_rates', 'masters_finance', 'masters_operations', 'masters_reference', 'masters_company', 'trade_lanes'], true)) {
                    return $action !== self::VIEW;
                }

                return false;
            })->values()->all(),

            default => [],
        };
    }
}
