<?php

namespace App\Services\Payables;

use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\LrRegister;
use App\Models\User;
use App\Support\JobScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Everything still to pay, job by job, for the dashboard's "Payments to make" and the Payments by job page:
 *   - the job's open vendor bills (see VendorPayables), approved and paid as before;
 *   - each truck's transporter advance and trip balance still owed on its LR.
 * A truck whose freight is already on the transporter's vendor bill shows no LR balance: the bill carries it, so the
 * freight is never listed (or paid) twice. While the advance is unpaid the balance waits for it.
 */
class JobPayables
{
    /** '' all, 'approval' bills waiting approval, 'pay' approved bills and LR dues, 'overdue' bills past due, 'lr' LR dues only. */
    public const SHOWS = ['', 'approval', 'pay', 'overdue', 'lr'];

    public const ADVANCE_FIRST = 'Pay the advance first';

    public function __construct(private VendorPayables $payables)
    {
    }

    /**
     * @return Collection<int, array{job: Job, bills: Collection, lr_dues: Collection, lr_paid: array<int, float>, owed: float, overdue: bool, first_due: ?Carbon}>
     *                                                                                                                                                              most urgent first: jobs with an overdue bill, then by the earliest due date, then oldest job
     */
    public function groups(User $user, string $show = '', ?int $vendorId = null): Collection
    {
        $show = in_array($show, self::SHOWS, true) ? $show : '';

        $bills = $show === 'lr' ? collect() : JobScope::apply($this->payables->open($show, $vendorId), $user, 'job_id')->get();
        $dues = in_array($show, ['approval', 'overdue'], true) ? collect() : $this->lrDues($user, $vendorId);
        $lrPaid = $this->paidOnLrs($bills->pluck('id')->all());

        // Grouped once by job (keys as ints), so building the groups is linear in the number of bills and dues.
        $billsByJob = $bills->groupBy(fn ($b) => (int) $b->job_id);
        $duesByJob = $dues->groupBy(fn ($d) => (int) $d['lr']->job_id);
        $jobIds = $billsByJob->keys()->merge($duesByJob->keys())->unique()->values();
        $jobs = Job::with(['customer:id,name', 'loadingPoint:id,name', 'deliveryPoint:id,name'])->whereIn('id', $jobIds)->get()->keyBy('id');

        return $jobIds->filter(fn ($id) => $jobs->has($id))->map(function ($id) use ($jobs, $billsByJob, $duesByJob, $lrPaid) {
            $jobBills = $billsByJob->get($id, collect())->values();
            $jobDues = $duesByJob->get($id, collect())->values();
            $dates = $jobBills->pluck('due_date')->filter()->merge($jobDues->pluck('due_on')->filter());

            return [
                'job' => $jobs[$id],
                'bills' => $jobBills,
                'lr_dues' => $jobDues,
                'lr_paid' => array_intersect_key($lrPaid, array_flip($jobBills->pluck('id')->all())),
                'owed' => round($jobBills->sum(fn ($b) => max(0, $b->balanceDue())) + $jobDues->sum('amount'), 2),
                'overdue' => $jobBills->contains(fn ($b) => $this->payables->overdue($b)),
                'first_due' => $dates->sort()->first(),
            ];
        })->sort(function (array $a, array $b) {
            return [! $a['overdue'], $a['first_due'] === null, $a['first_due']?->timestamp, $a['job']->id]
                <=> [! $b['overdue'], $b['first_due'] === null, $b['first_due']?->timestamp, $b['job']->id];
        })->values();
    }

    /** @return Collection<int, array{lr: LrRegister, part: string, amount: float, due_on: ?Carbon, blocked: ?string}> oldest LR first */
    public function lrDues(User $user, ?int $vendorId = null): Collection
    {
        return LrRegister::query()
            ->where('status', 'used')
            ->whereNotNull('trip_freight')
            ->tap(fn ($q) => JobScope::apply($q, $user, 'job_id'))
            ->when($vendorId, fn ($q) => $q->where('transporter_id', $vendorId))
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('advance_payable', '>', 0)->where(fn ($p) => $p->whereNull('advance_paid')->orWhere('advance_paid', '<=', 0)))
                ->orWhere(fn ($b) => $b->where('balance_payable', '>', 0)->whereNull('balance_paid_on')))
            ->with(['transporter:id,name', 'freightExpense.vendorBill:id,bill_no,status'])
            ->orderBy('lr_date')->orderBy('id')
            ->get()
            ->flatMap(fn (LrRegister $lr) => $this->duesOf($lr))
            ->values();
    }

    /**
     * What is still owed on one LR, as rows: the advance while it is unpaid, and the balance. Nothing once a vendor bill
     * carries the truck's freight: the bill is for the whole freight, advance included, and is paid as a bill.
     * While the advance is unpaid the LR's balance still includes it, so the balance row is what is left after the
     * advance, and it waits for the advance to be paid.
     *
     * @return array<int, array{lr: LrRegister, part: string, amount: float, due_on: ?Carbon, blocked: ?string}>
     */
    public function duesOf(LrRegister $lr): array
    {
        if ($lr->status !== 'used' || $lr->trip_freight === null || $this->onBill($lr)) {
            return [];
        }

        $rows = [];
        $advanceDue = $this->advanceDue($lr);

        if ($advanceDue) {
            $rows[] = $this->row($lr, 'advance', (float) $lr->advance_payable, null);
        }

        if ($this->balanceOpen($lr)) {
            $amount = round((float) $lr->balance_payable - ($advanceDue ? (float) $lr->advance_payable : 0), 2);
            if ($amount > 0.009) {
                $rows[] = $this->row($lr, 'balance', $amount, $advanceDue ? self::ADVANCE_FIRST : null);
            }
        }

        return $rows;
    }

    public function advanceDue(LrRegister $lr): bool
    {
        return (float) $lr->advance_payable > 0.009 && (float) $lr->advance_paid <= 0;
    }

    /** The trip balance is still to pay: something is owed and it is not marked paid. */
    public function balanceOpen(LrRegister $lr): bool
    {
        return (float) $lr->balance_payable > 0.009 && $lr->balance_paid_on === null;
    }

    /** A vendor bill (not a rejected one) carries this truck's freight. */
    public function onBill(LrRegister $lr): bool
    {
        $bill = $lr->freightExpense?->vendorBill;

        return $bill !== null && $bill->status !== 'rejected';
    }

    /**
     * What was already paid on the LR for the trucks whose freight is on each bill: the advance, and the balance once it
     * is marked paid. The bill does not take these off, so they are shown beside it to stop the truck being paid twice.
     *
     * @return array<int, float> bill id => amount
     */
    private function paidOnLrs(array $billIds): array
    {
        if ($billIds === []) {
            return [];
        }

        return ExpenseEntry::query()
            ->whereIn('expense_entries.vendor_bill_id', $billIds)
            ->where('expense_entries.lr_charge', 'trip_freight')
            ->join('lr_register', 'lr_register.id', '=', 'expense_entries.lr_register_id')
            ->groupBy('expense_entries.vendor_bill_id')
            ->selectRaw('expense_entries.vendor_bill_id AS bill_id, SUM(COALESCE(lr_register.advance_paid, 0)
                + CASE WHEN lr_register.balance_paid_on IS NOT NULL THEN COALESCE(lr_register.balance_payable, 0) ELSE 0 END) AS paid')
            ->pluck('paid', 'bill_id')
            ->map(fn ($v) => round((float) $v, 2))
            ->filter(fn ($v) => $v > 0)
            ->all();
    }

    private function row(LrRegister $lr, string $part, float $amount, ?string $blocked): array
    {
        return ['lr' => $lr, 'part' => $part, 'amount' => round($amount, 2), 'due_on' => $lr->lr_date, 'blocked' => $blocked];
    }
}
