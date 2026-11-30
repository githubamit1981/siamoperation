<?php

namespace App\Services\Billing;

use App\Models\ExpenseEntry;
use App\Models\Setting;

/**
 * Ocean freight on an import, bought from a foreign shipping line, attracts IGST under reverse charge (5% on the freight) payable by the
 * importer. When the setting is on, such an expense is marked reverse charge at 5% by itself. Whether it applies to a particular job
 * depends on who the importer is and how the freight is billed, so it is off until the CA confirms the treatment.
 */
class ReverseCharge
{
    public const OCEAN_FREIGHT_HEAD = 'OFRT';

    public const RATE = 5.0;

    public function enabled(): bool
    {
        return (bool) Setting::get('tax.rcm_ocean_freight_import', false);
    }

    /** Applies the rule to an expense that has not been saved. Returns true when it marked the expense. */
    public function apply(ExpenseEntry $expense): bool
    {
        if (! $this->enabled() || $expense->is_rcm) {
            return false;
        }

        $expense->loadMissing(['chargeHead', 'vendor', 'job']);

        if ($expense->chargeHead?->code !== self::OCEAN_FREIGHT_HEAD || $expense->job?->shipment_type !== 'import') {
            return false;
        }

        // A supplier registered for GST charges its own tax; only an unregistered (foreign) line falls under reverse charge.
        if (filled($expense->vendor?->gstin)) {
            return false;
        }

        $expense->is_rcm = true;
        $expense->rcm_percent = $expense->rcm_percent ?: self::RATE;
        $expense->recalculate();

        return true;
    }
}
