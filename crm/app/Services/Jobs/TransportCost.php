<?php

namespace App\Services\Jobs;

use App\Models\ChargeHead;
use App\Models\Currency;
use App\Models\ExpenseEntry;
use App\Models\LrRegister;
use App\Models\User;

/**
 * What a road truck costs the job, booked as expenses for its transporter, each waiting for approval like any other cost
 * so the cost sheet, margin and reports see it once approved:
 *   - the trip freight, entered in the job's Cost and Sell tab ("Transportation Charges");
 *   - the LR's charges paid to the transporter: hamali, surcharge, risk and statistical charges, entered on the LR.
 * The LR's own freight and GST lines are printed on the LR only (the freight there is what the customer is billed).
 * One expense per LR per amount. Changing an amount changes the same expense while it is still open; an approved one is
 * never changed behind the approver's back. Clearing an amount removes an expense that was never approved.
 */
class TransportCost
{
    /** The LR's charges paid to the transporter: LR column => [charge head code, name on the expense]. */
    public const LR_CHARGES = [
        'hamali_charge' => ['LABOUR', 'Hamali'],
        'surcharge' => ['LRSUR', 'Surcharge'],
        'risk_charge' => ['RISK', 'Risk charge'],
        'statistical_charge' => ['STAT', 'Statistical charge'],
    ];

    /** @return string|null a note for the person saving, when an expense could not follow the change */
    public function sync(LrRegister $lr, User $by): ?string
    {
        if (! $lr->job_id) {
            return null;
        }

        $notes = [$this->book($lr, 'trip_freight', $lr->trip_freight, 'TRANS', 'Trip freight', $by)];

        foreach (self::LR_CHARGES as $column => [$code, $label]) {
            $notes[] = $this->book($lr, $column, $lr->{$column}, $code, $label, $by);
        }

        return implode(' ', array_filter($notes)) ?: null;
    }

    private function book(LrRegister $lr, string $key, $value, string $headCode, string $label, User $by): ?string
    {
        $expense = ExpenseEntry::where('lr_register_id', $lr->id)->where('lr_charge', $key)->first();
        $amount = $value !== null ? round((float) $value, 2) : 0.0;
        $locked = $expense && ($expense->status === 'approved' || $expense->vendor_bill_id);
        $what = $key === 'trip_freight' ? 'transport expense' : strtolower($label) . ' expense';

        if ($amount <= 0) {
            if ($expense && ! $locked) {
                $expense->delete();
            }

            return $expense && $locked ? "The approved {$what} for LR {$lr->lr_no} was left as it is; reverse it on the Expenses page if it no longer applies." : null;
        }

        if ($locked) {
            $unchanged = abs((float) $expense->basic_amount - $amount) < 0.005 && (int) $expense->vendor_id === (int) $lr->transporter_id;

            return $unchanged ? null : "The {$what} for LR {$lr->lr_no} is already approved at ₹ " . number_format((float) $expense->basic_amount, 2)
                . '. It was not changed: book the difference as a new expense on the Expenses page.';
        }

        $expense ??= new ExpenseEntry(['created_by' => $by->id]);
        $expense->fill([
            'job_id' => $lr->job_id,
            'job_vehicle_id' => $lr->job_vehicle_id,
            'lr_register_id' => $lr->id,
            'lr_charge' => $key,
            'charge_head_id' => ChargeHead::where('code', $headCode)->value('id') ?? ChargeHead::where('code', 'TRANS')->value('id'),
            'vendor_id' => $lr->transporter_id,
            'narration_text' => "{$label}, LR {$lr->lr_no}" . ($lr->vehicle_no ? " ({$lr->vehicle_no})" : ''),
            'basis' => 'per_vehicle',
            'quantity' => 1,
            'rate' => $amount,
            'currency_id' => $expense->currency_id ?? Currency::where('code', 'INR')->value('id'),
            'exchange_rate' => 1,
            // Waiting for approval; one sent back is put up again with the new figure.
            'status' => in_array($expense->status, ['draft', 'submitted'], true) ? $expense->status : 'submitted',
            'rejection_reason' => null,
        ]);
        $expense->recalculate();
        $expense->save();

        return null;
    }
}
