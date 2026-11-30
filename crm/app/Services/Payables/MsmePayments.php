<?php

namespace App\Services\Payables;

use App\Models\VendorBill;
use Illuminate\Database\Eloquent\Builder;

/**
 * Bills of MSME vendors (a vendor with a Udyam number) must be paid within 45 days of the bill date under
 * section 15 of the MSMED Act; interest at three times the bank rate runs after that, and the unpaid amount
 * must be reported. This finds the bills still unpaid and how close they are to, or past, the 45 days.
 */
class MsmePayments
{
    public const DAYS = 45;

    /** Bills not yet fully paid, of vendors with a Udyam number. */
    public function unpaid(): Builder
    {
        return VendorBill::query()
            ->whereIn('status', ['submitted', 'approved', 'part_paid'])
            ->whereNotNull('bill_date')
            ->whereHas('vendor', fn ($q) => $q->whereNotNull('udyam_no')->where('udyam_no', '!=', ''));
    }

    /** @return array{late: int, soon: int} bills past the 45 days, and those reaching it within 7 days */
    public function alerts(): array
    {
        $limit = today()->subDays(self::DAYS)->toDateString();

        return [
            'late' => $this->unpaid()->whereDate('bill_date', '<', $limit)->count(),
            'soon' => $this->unpaid()->whereDate('bill_date', '>=', $limit)->whereDate('bill_date', '<=', today()->subDays(self::DAYS - 7)->toDateString())->count(),
        ];
    }

    /** The day a bill must be paid by. */
    public static function payBy(VendorBill $bill): ?\Illuminate\Support\Carbon
    {
        return $bill->bill_date?->copy()->addDays(self::DAYS);
    }
}
