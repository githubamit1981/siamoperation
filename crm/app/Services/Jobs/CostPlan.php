<?php

namespace App\Services\Jobs;

use App\Http\Controllers\JobCostController;
use App\Models\BillingEntity;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\Setting;
use App\Models\Vendor;
use App\Models\VendorBill;
use App\Services\Payables\VendorPayables;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The job's cost plan: one row per cost, as the vendor's bill shows it (charge, vendor, bill number and date, rate, quantity,
 * GST % as printed, bill scan, payable by). A row is an expense; a row with a bill number also sits on that vendor's bill,
 * which is created on first use and kept equal to the rows on it. A row with no bill number yet is a planned (provisional)
 * cost until the bill comes.
 */
class CostPlan
{
    /** GST rates a row may carry, as printed on the bill. */
    public const GST_RATES = [0, 2.5, 5, 6, 9, 12, 14, 18, 28];

    /** Credit days when the vendor has none set. */
    public const DEFAULT_CREDIT_DAYS = 45;

    /** Days before the payable date when a row is shown as due soon. */
    public const DUE_SOON_DAYS = 7;

    public function creditDays(?Vendor $vendor): int
    {
        $days = (int) ($vendor?->payment_terms_days ?? 0);

        return $days > 0 ? $days : (int) Setting::get('payables.default_credit_days', self::DEFAULT_CREDIT_DAYS);
    }

    /** Bill date plus the vendor's credit days (or the default). */
    public function dueDate(?Vendor $vendor, Carbon|string $billDate): Carbon
    {
        return Carbon::parse($billDate)->startOfDay()->addDays($this->creditDays($vendor));
    }

    /**
     * Splits the bill's GST % by place of supply: CGST and SGST at half each when the vendor is in the same state as the
     * job's billing entity, IGST when in another state. When either state is unknown it is taken as the same state.
     *
     * @return array{cgst_percent: float, sgst_percent: float, igst_percent: float}
     */
    public function split(Job $job, ?Vendor $vendor, float $percent): array
    {
        return $this->interState($job, $vendor)
            ? ['cgst_percent' => 0.0, 'sgst_percent' => 0.0, 'igst_percent' => $percent]
            : ['cgst_percent' => $percent / 2, 'sgst_percent' => $percent / 2, 'igst_percent' => 0.0];
    }

    public function interState(Job $job, ?Vendor $vendor): bool
    {
        $entity = $job->billingEntity ?? BillingEntity::where('is_active', true)->orderBy('id')->first();

        $ours = $this->stateCode($entity?->gstStateCode(), null);
        $theirs = $this->stateCode($vendor?->state?->gst_state_code ?? null, $vendor?->gstin);

        return $ours !== null && $theirs !== null && $ours !== $theirs;
    }

    /** The row's GST % as entered: the three parts added back together. */
    public static function gstPercent(ExpenseEntry $expense): float
    {
        return round((float) $expense->cgst_percent + (float) $expense->sgst_percent + (float) $expense->igst_percent, 3);
    }

    /** Whether a row can still be changed here: not approved, not a truck's freight, and its bill not yet approved or paid. */
    public function editable(ExpenseEntry $expense): bool
    {
        return $expense->status !== 'approved'
            && $expense->lr_register_id === null
            && ! ($expense->vendorBill && ! $this->billOpen($expense->vendorBill));
    }

    /**
     * Books a new row or changes one, with its vendor bill.
     *
     * @param  array{charge_head_id: int, vendor_id: ?int, bill_no: ?string, bill_date: ?string, due_date: ?string,
     *               rate: float|string, quantity: float|string, gst_percent: float|string, narration_text?: ?string}  $data
     * @param  array<int, \Illuminate\Http\UploadedFile>  $files
     */
    public function save(Job $job, array $data, ?ExpenseEntry $expense, int $userId, array $files = []): ExpenseEntry
    {
        $vendor = filled($data['vendor_id'] ?? null) ? Vendor::with('state')->find($data['vendor_id']) : null;
        $billNo = trim((string) ($data['bill_no'] ?? ''));

        if ($billNo !== '' && ! $vendor) {
            throw ValidationException::withMessages(['vendor_id' => 'Choose the vendor whose bill this is.']);
        }

        return DB::transaction(function () use ($job, $data, $expense, $userId, $files, $vendor, $billNo) {
            $expense ??= new ExpenseEntry(['job_id' => $job->id, 'created_by' => $userId, 'status' => 'draft', 'basis' => 'lumpsum', 'exchange_rate' => 1]);
            $previousBill = $expense->vendorBill;

            $bill = $billNo !== '' ? $this->billFor($job, $vendor, $billNo, $data, $previousBill) : null;

            $expense->fill([
                'charge_head_id' => $data['charge_head_id'],
                'vendor_id' => $vendor?->id,
                'vendor_bill_id' => $bill?->id,
                'narration_text' => array_key_exists('narration_text', $data) ? $data['narration_text'] : $expense->narration_text,
                'quantity' => $data['quantity'],
                'rate' => $data['rate'],
                'is_provisional' => $bill === null,
            ] + $this->split($job, $vendor, (float) $data['gst_percent']));
            $expense->setRelation('vendor', $vendor);
            $expense->recalculate();
            app(\App\Services\Billing\ReverseCharge::class)->apply($expense);
            $expense->save();

            JobCostController::store($expense, $files, $userId);

            if ($bill) {
                $this->sync($bill);
            }
            if ($previousBill && $previousBill->id !== $bill?->id) {
                $this->sync($previousBill->fresh());
            }

            return $expense->fresh(['vendorBill', 'attachments']);
        });
    }

    /**
     * Keeps a vendor bill equal to the rows on it: basic, GST, round-off and total are their sums, TDS is the bill's TDS rate
     * on the basic, and payable is the total less TDS and any debit note. A bill left with no rows and nothing paid is removed.
     */
    public function sync(?VendorBill $bill): void
    {
        // A bill typed on the Vendor bills screen keeps the amounts typed there.
        if (! $bill || ! $bill->from_cost_plan || ! $this->billOpen($bill)) {
            return;
        }

        $rows = ExpenseEntry::where('vendor_bill_id', $bill->id)->get();

        if ($rows->isEmpty()) {
            if ((float) $bill->paid_amount <= 0) {
                $bill->delete();
            }

            return;
        }

        $sum = fn (string $field) => round($rows->sum(fn (ExpenseEntry $e) => (float) $e->{$field} * ((float) $e->exchange_rate ?: 1)), 4);

        $bill->fill([
            'basic_amount' => $sum('basic_amount'),
            'cgst_amount' => $sum('cgst_amount'),
            'sgst_amount' => $sum('sgst_amount'),
            'igst_amount' => $sum('igst_amount'),
            'round_off' => $sum('round_off'),
            'total_amount' => $sum('total_amount'),
        ]);
        // TDS kept as a rate follows the basic amount; one typed as an amount stays as typed.
        if ($bill->tds_percent !== null) {
            $bill->tds_amount = VendorPayables::tdsOn((float) $bill->basic_amount, (float) $bill->tds_percent);
        }
        $bill->payable_amount = VendorPayables::payable($bill);
        $bill->save();
    }

    /** A bill whose amounts may still follow its rows: not approved for payment, paid or rejected. */
    public function billOpen(VendorBill $bill): bool
    {
        return in_array($bill->status, ['draft', 'submitted'], true) && (float) $bill->paid_amount <= 0;
    }

    /** The vendor's bill with this number, created on first use. */
    private function billFor(Job $job, Vendor $vendor, string $billNo, array $data, ?VendorBill $current): VendorBill
    {
        $billDate = Carbon::parse($data['bill_date']);
        $dueDate = filled($data['due_date'] ?? null) ? Carbon::parse($data['due_date']) : $this->dueDate($vendor, $billDate);

        $bill = VendorBill::withTrashed()->where('vendor_id', $vendor->id)->where('bill_no', $billNo)->first();

        if ($bill?->trashed()) {
            throw ValidationException::withMessages(['bill_no' => "Bill {$billNo} from {$vendor->name} was entered before and removed. Use another number, or ask Admin to restore it."]);
        }

        if ($bill && $bill->job_id && $bill->job_id !== $job->id) {
            $other = $bill->job?->job_no ?? 'another job';
            throw ValidationException::withMessages(['bill_no' => "Bill {$billNo} from {$vendor->name} is already entered on {$other}."]);
        }

        if ($bill && $bill->id !== $current?->id && ! $bill->from_cost_plan) {
            throw ValidationException::withMessages(['bill_no' => "Bill {$billNo} from {$vendor->name} was entered on the Vendor bills screen, where its amounts are kept: change it there, or check the bill number."]);
        }

        if ($bill && ! $this->billOpen($bill) && $bill->id !== $current?->id) {
            throw ValidationException::withMessages(['bill_no' => "Bill {$billNo} from {$vendor->name} is already approved for payment or paid: lines cannot be added to it."]);
        }

        if (! $bill) {
            return VendorBill::create([
                'vendor_id' => $vendor->id,
                'job_id' => $job->id,
                'bill_no' => $billNo,
                'bill_date' => $billDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'exchange_rate' => 1,
                'status' => 'submitted',
                'from_cost_plan' => true,
                'tds_percent' => app(VendorPayables::class)->defaultTdsPercent($vendor),
            ]);
        }

        // Every row of one bill shows the same bill date and payable date: the latest entry sets them.
        if ($bill->from_cost_plan && $this->billOpen($bill)) {
            $bill->update(['job_id' => $bill->job_id ?? $job->id, 'bill_date' => $billDate->toDateString(), 'due_date' => $dueDate->toDateString()]);
        }

        return $bill;
    }

    private function stateCode(?string $stateCode, ?string $gstin): ?string
    {
        if (filled($stateCode)) {
            return str_pad((string) $stateCode, 2, '0', STR_PAD_LEFT);
        }

        return filled($gstin) && preg_match('/^\d{2}/', (string) $gstin, $m) ? $m[0] : null;
    }
}
