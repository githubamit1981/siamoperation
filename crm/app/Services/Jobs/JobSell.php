<?php

namespace App\Services\Jobs;

use App\Models\CostSheet;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobSellChange;
use App\Models\NumberSequence;
use App\Models\Receipt;
use App\Models\User;
use App\Services\CostSheets\CostSheetBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Managing a job's sell from its Cost and Sell tab.
 *  - Admin changes the sell rate of a cost sheet row, with a reason. The change is kept by the row's key and put back
 *    on every rebuild (CostSheetBuilder), so it is never lost; it can be reset to the quoted rate.
 *  - Admin adds an extra sell charge (a hand-added cost sheet line, which a rebuild keeps), with a reason.
 *  - An advance received before the work is recorded as a receipt tied to the job, and applied to the job's
 *    invoice when it is issued (or by hand).
 * Plus what the tab shows: billing status per charge head, and whether the job is ready to bill.
 */
class JobSell
{
    public function __construct(private CostSheetBuilder $builder)
    {
    }

    public function changeRate(Job $job, User $admin, string $lineKey, float $newRate, string $reason): CostSheet
    {
        $this->assertAdmin($admin);
        $sheet = $this->editableSheet($job);
        $line = $sheet->lines->firstWhere('line_key', $lineKey);
        if (! $line || $line->is_manual) {
            throw new RuntimeException('That row is not on the cost sheet any more. Rebuild it and try again.');
        }

        // Changed again: "old" stays the quoted rate, so the row and "Back to the quoted rate" always name the quotation's.
        $quoted = JobSellChange::where('job_id', $job->id)->where('kind', 'rate')->where('line_key', $lineKey)->orderBy('id')->value('old_rate') ?? $line->sale_rate;

        JobSellChange::create([
            'job_id' => $job->id, 'kind' => 'rate', 'line_key' => $lineKey, 'charge_head_id' => $line->charge_head_id,
            'description' => $line->description, 'quantity' => $line->quantity, 'old_rate' => $quoted,
            'new_rate' => $newRate, 'reason' => $reason, 'created_by' => $admin->id,
        ]);

        return $this->builder->buildFor($job->fresh(), $admin->id);
    }

    /** Back to the quoted rate: the row's changes are removed (the audit log keeps them) and the sheet rebuilt. */
    public function resetRate(Job $job, User $admin, string $lineKey): CostSheet
    {
        $this->assertAdmin($admin);
        $this->editableSheet($job);
        JobSellChange::where('job_id', $job->id)->where('kind', 'rate')->where('line_key', $lineKey)->get()->each->delete();

        return $this->builder->buildFor($job->fresh(), $admin->id);
    }

    public function addExtra(Job $job, User $admin, ?int $chargeHeadId, string $description, float $quantity, float $rate, string $reason): JobSellChange
    {
        $this->assertAdmin($admin);
        $sheet = $job->costSheet ?? $this->builder->buildFor($job, $admin->id);
        if ($sheet->isLocked()) {
            throw new RuntimeException('The cost sheet is locked. Create a revision to change the sell.');
        }

        return DB::transaction(function () use ($job, $admin, $sheet, $chargeHeadId, $description, $quantity, $rate, $reason) {
            $fx = (float) ($sheet->exchange_rate ?: 1);
            $amount = round($quantity * $rate, 4);
            $line = $sheet->lines()->create([
                'charge_head_id' => $chargeHeadId, 'description' => $description, 'basis' => 'lumpsum', 'quantity' => $quantity,
                'exchange_rate' => $fx, 'payment_terms' => 'prepaid',
                'sale_rate' => $rate, 'sale_amount' => $amount, 'sale_amount_inr' => round($amount * $fx, 4),
                'cost_rate' => 0, 'cost_amount' => 0, 'cost_amount_inr' => 0,
                'is_manual' => true, 'sort_order' => ((int) $sheet->lines()->max('sort_order')) + 1,
            ]);
            $sheet->load('lines');
            $sheet->recalculateTotals();
            $sheet->save();

            return JobSellChange::create([
                'job_id' => $job->id, 'kind' => 'extra', 'charge_head_id' => $chargeHeadId, 'description' => $description,
                'quantity' => $quantity, 'new_rate' => $rate, 'reason' => $reason, 'cost_sheet_line_id' => $line->id, 'created_by' => $admin->id,
            ]);
        });
    }

    /** Corrects an extra sell charge: its cost sheet line and its record, with the reason for the change. */
    public function updateExtra(JobSellChange $change, User $admin, ?int $chargeHeadId, string $description, float $quantity, float $rate, string $reason): JobSellChange
    {
        $this->assertAdmin($admin);
        $sheet = $this->editableSheet($change->job);
        $line = $change->cost_sheet_line_id ? $sheet->lines->firstWhere('id', $change->cost_sheet_line_id) : null;
        if (! $line) {
            throw new RuntimeException('That extra charge is not on the current cost sheet. Remove it and add it again.');
        }

        return DB::transaction(function () use ($change, $sheet, $line, $chargeHeadId, $description, $quantity, $rate, $reason) {
            $fx = (float) ($sheet->exchange_rate ?: 1);
            $amount = round($quantity * $rate, 4);
            $line->update([
                'charge_head_id' => $chargeHeadId, 'description' => $description, 'quantity' => $quantity,
                'sale_rate' => $rate, 'sale_amount' => $amount, 'sale_amount_inr' => round($amount * $fx, 4),
            ]);
            $sheet->load('lines');
            $sheet->recalculateTotals();
            $sheet->save();

            $change->update(['charge_head_id' => $chargeHeadId, 'description' => $description, 'quantity' => $quantity, 'new_rate' => $rate, 'reason' => $reason]);

            return $change;
        });
    }

    public function removeExtra(JobSellChange $change, User $admin): void
    {
        $this->assertAdmin($admin);
        $sheet = $this->editableSheet($change->job);

        DB::transaction(function () use ($change, $sheet) {
            if ($change->cost_sheet_line_id) {
                $sheet->lines()->whereKey($change->cost_sheet_line_id)->delete();
                $sheet->load('lines');
                $sheet->recalculateTotals();
                $sheet->save();
            }
            $change->delete();
        });
    }

    /**
     * Invoiced before GST, by charge head (credit notes take back; cancelled invoices and proformas do not count).
     *
     * @return Collection<int|string, float> keyed by charge head id ('' for lines without one)
     */
    public function billedByHead(Job $job): Collection
    {
        return \App\Models\InvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q->where('job_id', $job->id)->whereIn('type', ['tax', 'debit_note', 'credit_note'])->where('status', '!=', 'cancelled'))
            ->with('invoice:id,type,exchange_rate')
            ->get()
            ->groupBy(fn ($l) => (string) ($l->charge_head_id ?? ''))
            ->map(fn ($lines) => round($lines->sum(fn ($l) => ($l->invoice->type === 'credit_note' ? -1 : 1) * (float) $l->basic_amount * ((float) $l->invoice->exchange_rate ?: 1)), 2));
    }

    /**
     * What stands between the job and its tax invoice: blockers (must be fixed) and checks worth doing first.
     *
     * @return array{ready: bool, items: list<array{ok: bool, blocker: bool, label: string, fix: ?string, url: ?string}>}
     */
    public function readiness(Job $job, ?User $user = null): array
    {
        $sheet = $job->costSheet;
        $gate = app(\App\Services\Billing\BillingGate::class)->check($job);
        $loss = app(\App\Services\Billing\LossApproval::class)->state($job);
        $drift = $sheet ? app(JobStatement::class)->drift($sheet) : null;
        $snap = JobStatement::snapshot([$job->id])[$job->id] ?? ['cost_waiting' => 0, 'invoiced' => 0];
        $waiting = $snap['cost_waiting'];
        $missing = collect($gate['missing'])->pluck('name')->implode(', ');
        $left = round((float) ($sheet?->revenue_total_inr ?? 0) - (float) $snap['invoiced'], 2);

        $items = [
            ['ok' => ! $sheet || $left > 1, 'blocker' => true,
                'label' => ! $sheet ? 'Nothing invoiced yet' : ($left > 1 ? '₹ ' . \App\Support\Format::money($left) . ' of the sell left to invoice'
                    : ($left < -1 ? 'Already invoiced ₹ ' . \App\Support\Format::money(-$left) . ' above the sell: check before billing again' : 'Already fully invoiced: nothing left to bill')),
                'fix' => 'See the invoices below', 'url' => null],
            ['ok' => (bool) $sheet && $sheet->lines->isNotEmpty(), 'blocker' => true, 'label' => 'Cost sheet built',
                'fix' => 'Build the cost sheet (button above)', 'url' => null],
            ['ok' => $gate['passed'], 'blocker' => true,
                'label' => $gate['passed'] ? 'Required documents in hand' . ($gate['received'] ? ' (' . collect($gate['received'])->pluck('name')->implode(', ') . ')' : '') : 'Required documents missing: ' . $missing,
                'fix' => 'Record the originals', 'url' => route('documents.index', $job)],
            ['ok' => ! $loss['blocked'], 'blocker' => true,
                'label' => $loss['needed'] ? ($loss['blocked'] ? 'Negative margin: Admin approval needed' : 'Billing at a loss approved by Admin') : 'Margin is not negative',
                'fix' => 'Ask Admin to approve', 'url' => route('invoices.create', $job) . '#loss-approval'],
            ['ok' => ! $drift, 'blocker' => false, 'label' => $drift ? 'Cost sheet out of date: rebuild it first' : 'Cost sheet up to date',
                'fix' => 'Rebuild the cost sheet (button above)', 'url' => null],
            ['ok' => $waiting <= 0, 'blocker' => false,
                'label' => $waiting > 0 ? '₹ ' . \App\Support\Format::money($waiting) . ' of costs waiting approval' : 'All costs approved',
                'fix' => 'Approve the costs', 'url' => route('expenses.index', ['q' => $job->job_no])],
        ];

        // A cost booked as an estimate until the real bill comes: billing on it may leave the margin wrong.
        $provisional = \App\Models\ExpenseEntry::where('job_id', $job->id)->where('is_provisional', true)->whereIn('status', ['draft', 'submitted', 'approved'])->count();
        $items[] = ['ok' => $provisional === 0, 'blocker' => false,
            'label' => $provisional ? $provisional . ' provisional ' . \Illuminate\Support\Str::plural('cost', $provisional) . ': the margin may change when the bill comes' : 'No provisional costs',
            'fix' => 'Update with the actual bill', 'url' => route('jobs.show', $job) . '#tab-costs'];

        return ['ready' => collect($items)->where('blocker', true)->every('ok'), 'items' => $items];
    }

    /** Records money received for the job before it is invoiced; a receipt tied to the job, not yet applied. */
    public function recordAdvance(Job $job, User $user, array $data): Receipt
    {
        $customerId = $job->billing_to_customer_id ?? $job->customer_id;
        if (! $customerId) {
            throw new RuntimeException('The job has no customer to take the advance from.');
        }

        $receipt = Receipt::create([
            'receipt_no' => NumberSequence::nextFor('receipt', $job->billing_entity_id, null, null, ['prefix' => 'RC', 'padding' => 5, 'format' => '{PREFIX}/{SEQ}']),
            'customer_id' => $customerId,
            'job_id' => $job->id,
            'billing_entity_id' => $job->billing_entity_id,
            'receipt_date' => $data['receipt_date'],
            'amount' => $data['amount'],
            'exchange_rate' => 1,
            'mode' => $data['mode'] ?? null,
            'reference_no' => $data['reference_no'] ?? null,
            'remarks' => trim('Advance for job ' . $job->job_no . '. ' . ($data['remarks'] ?? '')),
            'created_by' => $user->id,
        ]);

        // If the job is already invoiced, the advance goes against what is still owed straight away.
        $this->applyAdvances($job);

        return $receipt;
    }

    /**
     * Applies the job's unapplied advances to its issued invoices with money still owed, oldest first. Called when an
     * invoice is issued, when an advance is recorded, and by hand. Returns the amount applied.
     */
    public function applyAdvances(Job $job): float
    {
        return DB::transaction(function () use ($job) {
            $applied = 0.0;
            $advances = Receipt::where('job_id', $job->id)->orderBy('receipt_date')->orderBy('id')->lockForUpdate()->get()
                ->filter(fn (Receipt $r) => $r->unallocatedAmount() > 0.004);
            if ($advances->isEmpty()) {
                return 0.0;
            }
            $invoices = Invoice::where('job_id', $job->id)->whereIn('type', ['tax', 'debit_note'])->whereNotNull('invoice_no')
                ->whereNotIn('status', ['cancelled', 'draft', 'paid'])->orderBy('invoice_date')->orderBy('id')->lockForUpdate()->get();

            foreach ($invoices as $invoice) {
                foreach ($advances as $receipt) {
                    $due = $invoice->balanceDue();
                    $left = $receipt->unallocatedAmount();
                    if ($due <= 0.004) {
                        break;
                    }
                    if ($left <= 0.004) {
                        continue;
                    }
                    $amount = round(min($due, $left), 4);
                    $receipt->allocations()->create(['invoice_id' => $invoice->id, 'amount' => $amount, 'tds_amount' => 0]);
                    $paid = round((float) $invoice->paid_amount + $amount, 4);
                    $invoice->update(['paid_amount' => $paid, 'status' => $paid >= (float) $invoice->grand_total_inr - 0.001 ? 'paid' : 'part_paid']);
                    $applied += $amount;
                }
            }

            return round($applied, 2);
        });
    }

    /** @return array{received: float, applied: float, unapplied: float, rows: Collection<int, Receipt>} */
    public function advances(Job $job): array
    {
        $rows = Receipt::where('job_id', $job->id)->with('allocations.invoice:id,invoice_no')->orderBy('receipt_date')->get();
        $received = round((float) $rows->sum('amount'), 2);
        $applied = round((float) $rows->sum(fn ($r) => $r->allocations->sum('amount')), 2);

        return ['received' => $received, 'applied' => $applied, 'unapplied' => round($received - $applied, 2), 'rows' => $rows];
    }

    private function editableSheet(Job $job): CostSheet
    {
        $sheet = $job->costSheet()->with('lines')->first();
        if (! $sheet) {
            throw new RuntimeException('Build the cost sheet first.');
        }
        if ($sheet->isLocked()) {
            throw new RuntimeException('The cost sheet is locked. Create a revision to change the sell.');
        }

        return $sheet;
    }

    private function assertAdmin(User $user): void
    {
        if (! $user->isAdmin()) {
            throw new RuntimeException('Only Admin can change the sell.');
        }
    }
}
