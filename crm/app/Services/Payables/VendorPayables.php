<?php

namespace App\Services\Payables;

use App\Models\Setting;
use App\Models\Vendor;
use App\Models\VendorBill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deciding which vendor bills to pay. Each bill has one plain status:
 *   not ready        — the bill scan is missing, or costs on it are not approved yet;
 *   waiting approval — ready, and waiting for Admin to approve it for payment;
 *   ready to pay / part paid — approved, with money still to pay;
 *   paid, rejected.
 * A payment is recorded only against an approved bill. TDS is kept as a rate on the bill, filled in from the vendor's
 * TDS % and changeable per bill, so the net to pay is the bill total less TDS (and any debit note).
 */
class VendorPayables
{
    /** Days before the payable date when a bill shows as due soon. */
    public const DUE_SOON_DAYS = 7;

    /** Highest TDS rate a bill may carry. */
    public const MAX_TDS_PERCENT = 30;

    /** Statuses whose bills are still to be paid, from not ready to part paid. */
    public const OPEN = ['draft', 'submitted', 'approved', 'part_paid'];

    /** Relations the status needs, to load with the bills. */
    public const WITH = ['vendor:id,name,udyam_no,tds_percent,payment_terms_days', 'expenses:id,vendor_bill_id,status', 'expenses.attachments:id,expense_entry_id'];

    /**
     * @return array{key: string, label: string, tone: string, blockers: string[]}
     */
    public function state(VendorBill $bill): array
    {
        return match (true) {
            $bill->status === 'rejected' => ['key' => 'rejected', 'label' => 'Rejected', 'tone' => 'red', 'blockers' => []],
            $bill->status === 'paid' || ($bill->paid_amount > 0 && $bill->balanceDue() <= 0.009) => ['key' => 'paid', 'label' => 'Paid', 'tone' => 'green', 'blockers' => []],
            $bill->status === 'part_paid' => ['key' => 'part_paid', 'label' => 'Part paid', 'tone' => 'blue', 'blockers' => []],
            $bill->status === 'approved' => ['key' => 'ready', 'label' => 'Ready to pay', 'tone' => 'blue', 'blockers' => []],
            ($blockers = $this->blockers($bill)) !== [] => ['key' => 'not_ready', 'label' => 'Not ready', 'tone' => 'grey', 'blockers' => $blockers],
            default => ['key' => 'waiting', 'label' => 'Waiting approval', 'tone' => 'amber', 'blockers' => []],
        };
    }

    /** What stops a bill being approved for payment, in words; empty when nothing does. */
    public function blockers(VendorBill $bill): array
    {
        $blockers = [];
        $expenses = $bill->expenses;

        if (! $this->hasScan($bill)) {
            $blockers[] = 'Bill scan missing';
        }

        $back = $expenses->where('status', 'rejected')->count();
        $open = $expenses->whereIn('status', ['draft', 'submitted'])->count();
        if ($back > 0) {
            $blockers[] = $back . ' ' . ($back === 1 ? 'cost' : 'costs') . ' sent back';
        }
        if ($open > 0) {
            $blockers[] = $open . ' ' . ($open === 1 ? 'cost' : 'costs') . ' not approved yet';
        }
        if ((float) $bill->payable_amount <= 0) {
            $blockers[] = 'Nothing to pay on the bill';
        }

        return $blockers;
    }

    public function hasScan(VendorBill $bill): bool
    {
        return filled($bill->attachment_path) || $bill->expenses->contains(fn ($e) => $e->attachments->isNotEmpty());
    }

    public function overdue(VendorBill $bill): bool
    {
        return $bill->due_date !== null && $bill->due_date->lt(today()) && $bill->balanceDue() > 0.009;
    }

    public function dueSoon(VendorBill $bill): bool
    {
        return $bill->due_date !== null && ! $this->overdue($bill) && $bill->due_date->lte(today()->addDays(self::DUE_SOON_DAYS)) && $bill->balanceDue() > 0.009;
    }

    /** An MSME vendor's bill, and the date by which the law expects it paid (45 days from the bill). */
    public function msmePayBy(VendorBill $bill): ?\Illuminate\Support\Carbon
    {
        return filled($bill->vendor?->udyam_no) && $bill->balanceDue() > 0.009 ? MsmePayments::payBy($bill) : null;
    }

    /** Approves a bill for payment, when nothing stops it. */
    public function approve(VendorBill $bill, int $userId): void
    {
        $bill->loadMissing(self::WITH);

        if (! in_array($bill->status, ['draft', 'submitted'], true)) {
            throw ValidationException::withMessages(['bill' => "Bill {$bill->bill_no} is " . str_replace('_', ' ', $bill->status) . ': only a bill waiting for approval can be approved.']);
        }

        if ($blockers = $this->blockers($bill)) {
            throw ValidationException::withMessages(['bill' => "Bill {$bill->bill_no} cannot be approved yet: " . implode(', ', $blockers) . '.']);
        }

        $bill->update(['status' => 'approved', 'approved_by' => $userId]);
    }

    /** The TDS rate a new bill starts with: the vendor's, when TDS is filled in automatically. */
    public function defaultTdsPercent(?Vendor $vendor): ?float
    {
        if (! Setting::get('payables.auto_tds', true)) {
            return null;
        }

        $percent = (float) ($vendor?->tds_percent ?? 0);

        return $percent > 0 ? $percent : null;
    }

    /** TDS on a basic amount at a rate, rounded to the rupee as TDS is deposited. */
    public static function tdsOn(float $basic, ?float $percent): float
    {
        return $percent ? round($basic * $percent / 100, 0, PHP_ROUND_HALF_UP) : 0.0;
    }

    /** Net to pay: the bill total less TDS and any debit note. */
    public static function payable(VendorBill $bill): float
    {
        return round((float) $bill->total_amount - (float) $bill->tds_amount - (float) $bill->debit_note_amount, 4);
    }

    /** Sets a bill's TDS rate (0 for none) and works out its TDS and net to pay. Only before anything is paid on it. */
    public function setTds(VendorBill $bill, float $percent): void
    {
        DB::transaction(function () use ($bill, $percent) {
            $bill = VendorBill::lockForUpdate()->findOrFail($bill->id);

            if ((float) $bill->paid_amount > 0 || in_array($bill->status, ['paid', 'rejected'], true)) {
                throw ValidationException::withMessages(['tds_percent' => "Bill {$bill->bill_no} is already paid or rejected: its TDS cannot change."]);
            }

            $bill->tds_percent = $percent;
            $bill->tds_amount = self::tdsOn((float) $bill->basic_amount, $percent);
            $bill->payable_amount = self::payable($bill);

            if ($bill->payable_amount < 0) {
                throw ValidationException::withMessages(['tds_percent' => 'TDS cannot be more than the bill.']);
            }

            $bill->save();
        });
    }

    /**
     * Bills still to pay across jobs, most urgent first: overdue, then by payable date, then oldest bill.
     * $show: '' (all open), 'approval' (not ready or waiting approval), 'pay' (approved, part paid), 'overdue', 'msme'.
     */
    public function open(string $show = '', ?int $vendorId = null): Builder
    {
        return VendorBill::query()
            ->with(array_merge(self::WITH, ['job:id,job_no,customer_id', 'job.customer:id,name']))
            ->whereIn('status', self::OPEN)
            ->whereRaw('payable_amount - paid_amount > 0.009')
            ->when($vendorId, fn ($q) => $q->where('vendor_id', $vendorId))
            ->when($show === 'approval', fn ($q) => $q->whereIn('status', ['draft', 'submitted']))
            ->when($show === 'pay', fn ($q) => $q->whereIn('status', ['approved', 'part_paid']))
            ->when($show === 'overdue', fn ($q) => $q->whereDate('due_date', '<', today()))
            ->when($show === 'msme', fn ($q) => $q->whereHas('vendor', fn ($v) => $v->whereNotNull('udyam_no')->where('udyam_no', '!=', '')))
            ->orderByRaw('CASE WHEN due_date IS NOT NULL AND due_date < ? THEN 0 ELSE 1 END', [today()->toDateString()])
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('due_date')
            ->orderBy('bill_date')
            ->orderBy('id');
    }

    /**
     * Totals for the head of a list of bills.
     *
     * @param  iterable<VendorBill>  $bills
     * @return array{owed: float, overdue: float, overdue_count: int, soon: float, soon_count: int, waiting: int, ready: float, ready_count: int}
     */
    public function totals(iterable $bills): array
    {
        $t = ['owed' => 0.0, 'overdue' => 0.0, 'overdue_count' => 0, 'soon' => 0.0, 'soon_count' => 0, 'waiting' => 0, 'ready' => 0.0, 'ready_count' => 0];

        foreach ($bills as $bill) {
            if (! in_array($bill->status, self::OPEN, true)) {
                continue;
            }
            $due = max(0, $bill->balanceDue());
            $t['owed'] += $due;
            if ($this->overdue($bill)) {
                $t['overdue'] += $due;
                $t['overdue_count']++;
            } elseif ($this->dueSoon($bill)) {
                $t['soon'] += $due;
                $t['soon_count']++;
            }
            if (in_array($bill->status, ['approved', 'part_paid'], true)) {
                $t['ready'] += $due;
                $t['ready_count']++;
            } elseif ($due > 0) {
                $t['waiting']++;
            }
        }

        return array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $t);
    }
}
