<?php

namespace App\Services\Quotations;

use App\Models\ChargeHead;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobSellChange;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Services\Billing\InvoiceBuilder;
use App\Services\CostSheets\CostSheetBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Changes or removes one charge of a quotation at any stage, and carries it straight to the jobs made from it:
 * the quotation total is worked out again and each job's cost sheet is rebuilt from the new rates. A road truck's
 * quoted sell reads the quotation live, so it follows on its own.
 */
class QuotationLineEditor
{
    public const BASES = ['per_vehicle' => 'Per vehicle', 'per_mt' => 'Per MT', 'per_package' => 'Per package', 'lumpsum' => 'Lump sum'];

    public function __construct(
        private readonly QuotationService $quotations,
        private readonly CostSheetBuilder $sheets,
        private readonly InvoiceBuilder $invoices,
    ) {
    }

    public function update(QuotationLine $line, array $data): array
    {
        // The charge as it was, so a draft that already bills it can be named.
        $was = ['head' => $line->charge_head_id, 'text' => (string) $line->description];

        return $this->apply($line->quotation, fn () => $line->update($this->values($line->quotation, $data)), $was);
    }

    /** A new charge on the quotation, carried to its jobs like a changed one. */
    public function add(Quotation $quotation, array $data): array
    {
        return $this->apply($quotation, fn () => $quotation->lines()->create($this->values($quotation, $data) + [
            'currency_id' => $quotation->currency_id,
            'sort_order' => (int) $quotation->lines()->max('sort_order') + 1,
        ]));
    }

    /** Removes a charge; the last one may go too, leaving the quotation (and its jobs' sell) at nil until a charge is added. */
    public function delete(QuotationLine $line): array
    {
        return $this->apply($line->quotation, fn () => $line->delete());
    }

    /** The stored values of a charge from the form: its amount worked out at the quotation's exchange rate. */
    private function values(Quotation $quotation, array $data): array
    {
        $head = ! empty($data['charge_head_id']) ? ChargeHead::find($data['charge_head_id']) : null;
        $quantity = (float) $data['quantity'];
        $rate = (float) $data['rate'];
        $amount = round($quantity * $rate, 4);
        $exchange = (float) $quotation->exchange_rate ?: 1;

        return [
            'charge_head_id' => $head?->id,
            'vehicle_type_id' => $quotation->operation_type === 'road' ? ($data['vehicle_type_id'] ?? null) : null,
            'description' => filled($data['description'] ?? null) ? $data['description'] : ($head?->name ?? 'Charge'),
            'basis' => $data['basis'],
            'quantity' => $quantity,
            'rate' => $rate,
            'exchange_rate' => $exchange,
            'amount' => $amount,
            'amount_inr' => round($amount * $exchange, 4),
        ];
    }

    /** The jobs that use this quotation; a cancelled job is left as it is. */
    public function jobsOf(Quotation $quotation): Collection
    {
        return $quotation->jobs()->where('status', '!=', 'cancelled')->with('costSheet')->get();
    }

    /** Why the charges cannot change now, or null when they can. */
    public function blocker(Quotation $quotation): ?string
    {
        if ($quotation->status === 'expired') {
            return 'This quotation has expired. Make a revision to change its charges.';
        }

        foreach ($this->jobsOf($quotation) as $job) {
            if ($job->status === 'closed') {
                return "Job {$job->job_no} made from this quotation is closed, so its charges can no longer change.";
            }

            if ($job->costSheet?->isLocked()) {
                return "The cost sheet of job {$job->job_no} is locked. Create a revision of it before changing the quoted charges.";
            }
        }

        return null;
    }

    /**
     * @return array{jobs: Collection<int, Job>, billed: Collection<int, Job>, drafts_trimmed: Collection<int, Invoice>,
     *               drafts_removed: Collection<int, string>, drafts_stale: Collection<int, Invoice>}
     */
    private function apply(Quotation $quotation, \Closure $change, ?array $touched = null): array
    {
        if ($reason = $this->blocker($quotation)) {
            throw new RuntimeException($reason);
        }

        $jobs = $this->jobsOf($quotation);
        $trimmed = collect();
        $removed = collect();
        $stale = collect();

        DB::transaction(function () use ($quotation, $change, $jobs, $touched, &$trimmed, &$removed, &$stale) {
            $before = $jobs->mapWithKeys(fn (Job $job) => [$job->id => $this->soldCharges($job)]);
            $quotedBefore = $this->quotedKeys($quotation);

            $change();
            $this->quotations->recalculate($quotation->unsetRelation('lines'));

            // A charge the quotation no longer has: an Admin's rate change for it goes first, or the rebuild would keep it alive.
            $unquoted = array_diff($quotedBefore, $this->quotedKeys($quotation));

            foreach ($jobs as $job) {
                if ($unquoted) {
                    JobSellChange::where('job_id', $job->id)->where('kind', 'rate')->whereIn('line_key', $unquoted)->get()->each->delete();
                }

                // Each job's cost sheet takes its revenue from the quotation: rebuilt now, so the job shows the new sell at once.
                if ($job->costSheet) {
                    $this->sheets->buildFor($job->unsetRelation('quotation'));
                }

                // A charge the job no longer sells at all comes off its drafts.
                $gone = $before[$job->id]->diffKeys($this->soldCharges($job));

                foreach ($this->draftsOf($job) as $draft) {
                    $lines = $draft->lines->filter(fn ($line) => $gone->contains(fn ($charge) => $this->sameCharge($line, $charge)));

                    if ($lines->isNotEmpty()) {
                        $lines->each->delete();
                        $draft->unsetRelation('lines');

                        if ($draft->lines()->count() === 0) {
                            $removed->push($draft->type === 'proforma' ? 'proforma' : 'invoice');
                            $draft->delete();
                        } else {
                            $trimmed->push($this->invoices->recalculate($draft));
                        }

                        continue;
                    }

                    // A rate or quantity changed on a charge the draft already carries: the draft is named so it is made again.
                    if ($touched && $draft->lines->contains(fn ($line) => $this->sameCharge($line, $touched))) {
                        $stale->push($draft);
                    }
                }
            }
        });

        return [
            'jobs' => $jobs,
            'billed' => $jobs->filter(fn (Job $job) => $job->invoices()->whereIn('status', ['issued', 'part_paid', 'paid'])->where('type', 'tax')->exists()),
            'drafts_trimmed' => $trimmed,
            'drafts_removed' => $removed,
            'drafts_stale' => $stale,
        ];
    }

    /**
     * The charges the job's cost sheet sells, keyed like the sheet's lines (head:12, or text:Description).
     *
     * @return Collection<string, array{head: ?int, text: string}>
     */
    private function soldCharges(Job $job): Collection
    {
        $sheet = $job->costSheet()->with('lines')->first();

        return ($sheet?->lines ?? collect())
            ->filter(fn ($line) => (float) $line->sale_amount != 0.0)
            ->mapWithKeys(fn ($line) => [($line->line_key ?: ($line->charge_head_id ? 'head:' . $line->charge_head_id : 'text:' . $line->description)) => ['head' => $line->charge_head_id, 'text' => (string) $line->description]]);
    }

    /**
     * The charges the quotation prices, keyed as the cost sheet keys them (head:12, or text:Description).
     *
     * @return array<int, string>
     */
    private function quotedKeys(Quotation $quotation): array
    {
        // As CostSheetBuilder::deriveLines: a charge quoted for one kind of truck is its own row, "|vt:{type}" on the key.
        return $quotation->lines()->get(['charge_head_id', 'description', 'vehicle_type_id'])
            ->map(fn ($line) => ($line->charge_head_id ? 'head:' . $line->charge_head_id : 'text:' . $line->description)
                . ($line->vehicle_type_id ? '|vt:' . $line->vehicle_type_id : ''))
            ->unique()->values()->all();
    }

    /** Draft invoices and proformas of the job: not yet issued, so they may still change. */
    private function draftsOf(Job $job): Collection
    {
        return Invoice::where('job_id', $job->id)->where('status', 'draft')->with('lines')->get();
    }

    /** Whether an invoice line bills the given charge: by its charge head, or by its wording when it has none. */
    private function sameCharge($invoiceLine, array $charge): bool
    {
        return $charge['head'] ? (int) $invoiceLine->charge_head_id === (int) $charge['head'] : ! $invoiceLine->charge_head_id && trim((string) $invoiceLine->narration_text) === trim($charge['text']);
    }
}
