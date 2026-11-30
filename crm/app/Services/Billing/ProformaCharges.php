<?php

namespace App\Services\Billing;

use App\Models\ChargeHead;
use App\Models\CostSheetLine;
use App\Models\InvoiceCategory;
use App\Models\InvoiceLine;
use App\Models\JobSellChange;
use App\Models\Invoice;
use App\Models\InvoiceRevision;
use App\Models\JobNote;
use App\Models\User;
use App\Services\Jobs\JobSell;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Admin adding a charge to a proforma (draft or issued) so it gets billed: the charge goes on the job's cost sheet as
 * an extra sell charge (with the reason, as on the job's Cost and Sell tab) and on the proforma as a line taxed like
 * its others. On an issued proforma the earlier version is kept under Edit history.
 */
class ProformaCharges
{
    public function __construct(private JobSell $sell, private InvoiceBuilder $builder)
    {
    }

    public function add(Invoice $invoice, User $admin, ?int $chargeHeadId, string $description, float $quantity, float $rate, string $reason): Invoice
    {
        $this->assertOpenProforma($invoice);

        // A charge is taxed by the bill type it belongs to: on a proforma of another type it would carry the wrong GST.
        $head = ChargeHead::find($chargeHeadId);
        $belongsTo = InvoiceCategory::forHead($head);
        if ($invoice->category && $belongsTo && ! $invoice->category->fits($head)) {
            throw new RuntimeException("{$head->name} is billed on the {$belongsTo->name} bill, not on this "
                . ($invoice->category?->name ?? 'bill') . ' proforma. Make a proforma of that type for it.');
        }

        return DB::transaction(function () use ($invoice, $admin, $chargeHeadId, $description, $quantity, $rate, $reason) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);

            // A double click (or a second submit) would add the same charge twice: refuse the same one again within a minute.
            $amount = round($quantity * $rate, 2);
            $repeat = $invoice->lines()->where('charge_head_id', $chargeHeadId)->where('narration_text', $description)
                ->where('created_at', '>=', now()->subMinute())->get()
                ->contains(fn ($line) => abs((float) $line->basic_amount - $amount) < 0.01);
            if ($repeat) {
                throw new RuntimeException("\"{$description}\" was just added to this proforma. Refresh the page to see it.");
            }

            $this->keepVersion($invoice, $admin, $reason);

            $change = $this->sell->addExtra($invoice->job, $admin, $chargeHeadId, $description, $quantity, $rate, $reason);
            $invoice = $this->builder->addCostSheetLine($invoice, CostSheetLine::with('chargeHead.hsnSacCode')->findOrFail($change->cost_sheet_line_id));

            if ($invoice->isIssued()) {
                JobNote::create(['job_id' => $invoice->job_id, 'is_internal' => true, 'created_by' => $admin->id,
                    'body' => "Charge \"{$description}\" added to proforma {$invoice->invoice_no} by {$admin->name}: {$reason}. Total now ₹ "
                        . \App\Support\Format::money($invoice->grand_total_inr) . '.']);
            }

            return $invoice;
        });
    }

    /**
     * Ticked charges from the job's cost sheet added to the proforma, taxed like its other lines. The job's sell does
     * not change: these charges are already on it. On an issued proforma the earlier version is kept with $reason.
     *
     * @param  list<int>  $lineIds
     */
    public function addLines(Invoice $invoice, User $user, array $lineIds, ?string $reason = null): Invoice
    {
        $this->assertOpenProforma($invoice);

        $lineIds = array_values(array_unique(array_map('intval', $lineIds)));
        $sheetLines = $invoice->job->costSheet?->lines()->with('chargeHead.hsnSacCode')->whereIn('id', $lineIds)->get() ?? collect();
        if ($lineIds === [] || $sheetLines->count() !== count($lineIds)) {
            throw new RuntimeException('Tick charges from the cost sheet of this proforma\'s job.');
        }

        $onIt = $invoice->lines()->whereIn('cost_sheet_line_id', $lineIds)->pluck('narration_text');
        if ($onIt->isNotEmpty()) {
            throw new RuntimeException('Already on this proforma: ' . $onIt->implode(', ') . '.');
        }

        foreach ($sheetLines as $line) {
            if ((float) $line->sale_amount <= 0) {
                throw new RuntimeException("{$line->description} has no sell amount on the cost sheet.");
            }
            if ($invoice->category && ! $invoice->category->fits($line->chargeHead)) {
                throw new RuntimeException("{$line->description} is billed on the " . InvoiceCategory::forHead($line->chargeHead)?->name
                    . " bill, not on this {$invoice->category->name} proforma.");
            }
        }

        return DB::transaction(function () use ($invoice, $user, $sheetLines, $reason) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->lines()->whereIn('cost_sheet_line_id', $sheetLines->pluck('id'))->exists()) {
                throw new RuntimeException('These charges were just added to this proforma. Refresh the page to see them.');
            }

            $this->keepVersion($invoice, $user, (string) $reason);

            foreach ($sheetLines as $line) {
                $invoice = $this->builder->addCostSheetLine($invoice, $line);
            }

            if ($invoice->isIssued()) {
                JobNote::create(['job_id' => $invoice->job_id, 'is_internal' => true, 'created_by' => $user->id,
                    'body' => 'Added to proforma ' . $invoice->invoice_no . ' by ' . $user->name . ': ' . $sheetLines->pluck('description')->implode(', ')
                        . ". {$reason}. Total now ₹ " . \App\Support\Format::money($invoice->grand_total_inr) . '.']);
            }

            return $invoice;
        });
    }

    /**
     * Takes a charge off a proforma and works out the totals again. A charge made with "New charge" (an extra sell
     * charge) also leaves the job's cost sheet when no other invoice has it, so it does not stay in the job's sell;
     * that changes the sell, so it is Admin's. A charge ticked from the job stays on the cost sheet. The last charge
     * cannot go: delete the draft instead. On an issued proforma the earlier version is kept with $reason.
     */
    public function removeLine(Invoice $invoice, InvoiceLine $line, User $user, ?string $reason = null): Invoice
    {
        $this->assertOpenProforma($invoice);

        return DB::transaction(function () use ($invoice, $line, $user, $reason) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $line = $invoice->lines()->whereKey($line->id)->first();
            if (! $line) {
                throw new RuntimeException('That charge is no longer on this proforma. Refresh the page.');
            }
            if ($invoice->lines()->count() <= 1) {
                throw new RuntimeException('A proforma needs at least one charge. '
                    . ($invoice->isIssued() ? 'Cancel the proforma instead.' : 'Delete the draft instead.'));
            }

            // A "New charge" this proforma alone carries goes off the job's sell with it.
            $extra = $line->cost_sheet_line_id
                ? JobSellChange::where('kind', 'extra')->where('cost_sheet_line_id', $line->cost_sheet_line_id)->first()
                : null;
            $elsewhere = $extra && InvoiceLine::where('cost_sheet_line_id', $line->cost_sheet_line_id)->whereKeyNot($line->id)
                ->whereHas('invoice', fn ($q) => $q->where('status', '!=', 'cancelled'))->exists();
            if ($extra && ! $elsewhere && ! $user->isAdmin()) {
                throw new RuntimeException("\"{$line->narration_text}\" was added as a new charge to the job's sell: only Admin can remove it.");
            }

            $this->keepVersion($invoice, $user, (string) $reason);

            $description = $line->narration_text;
            $line->delete();
            if ($extra && ! $elsewhere) {
                $this->sell->removeExtra($extra, $user);
            }
            $invoice = $this->builder->recalculate($invoice->fresh());

            if ($invoice->isIssued()) {
                JobNote::create(['job_id' => $invoice->job_id, 'is_internal' => true, 'created_by' => $user->id,
                    'body' => "\"{$description}\" removed from proforma {$invoice->invoice_no} by {$user->name}: {$reason}. Total now ₹ "
                        . \App\Support\Format::money($invoice->grand_total_inr) . '.']);
            }

            return $invoice;
        });
    }
    private function assertOpenProforma(Invoice $invoice): void
    {
        if ($invoice->type !== 'proforma') {
            throw new RuntimeException('Charges can be added to a proforma only. To bill more on a tax invoice, raise a debit note on it.');
        }
        if ($invoice->status === 'cancelled') {
            throw new RuntimeException('This proforma is cancelled.');
        }
        if (! $invoice->job) {
            throw new RuntimeException('This proforma is not on a job, so there is no cost sheet to add the charge to.');
        }
    }

    /** An issued proforma's version before a change, kept under Edit history with the reason. Nothing for a draft. */
    private function keepVersion(Invoice $invoice, User $user, string $reason): void
    {
        if (! $invoice->isIssued()) {
            return;
        }

        $invoice->load('lines');
        InvoiceRevision::create([
            'invoice_id' => $invoice->id,
            'revision' => ((int) $invoice->revisions()->max('revision')) + 1,
            'snapshot' => ['invoice' => $invoice->only(['invoice_no', 'invoice_date', 'due_date', 'basic_total', 'cgst_total', 'sgst_total', 'igst_total', 'round_off', 'grand_total', 'grand_total_inr', 'remarks']),
                'lines' => $invoice->lines->map->only(['id', 'narration_text', 'hsn_sac_code', 'quantity', 'rate', 'basic_amount', 'cgst_amount', 'sgst_amount', 'igst_amount', 'total_value'])->values()->all()],
            'reason' => $reason,
            'changed_by' => $user->id,
        ]);
    }
}
