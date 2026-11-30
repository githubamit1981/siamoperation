<?php

namespace App\Services\Billing;

use App\Models\ChargeHead;
use App\Models\CostSheetLine;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceCategory;
use App\Models\Job;
use App\Models\NumberSequence;
use App\Models\Setting;
use App\Services\Tax\TaxContext;
use App\Services\Tax\TaxRegimeDriver;
use App\Services\Tax\TaxRegimeManager;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InvoiceBuilder
{
    public function __construct(
        private TaxRegimeManager $taxes,
        private BillingGate $gate
    ) {
    }

    /**
     * Drafts an invoice from the job's cost sheet, taking the revenue side of
     * every line that has one. Nothing is numbered yet: a draft can still be
     * edited or thrown away, and only issuing takes a number from the series.
     */
    public function draftFromJob(Job $job, int $userId, array $options = []): Invoice
    {
        $job->loadMissing(['costSheet.lines.chargeHead', 'customer.state', 'customer.country', 'billingEntity.state', 'billingEntity.country']);

        $sheet = $job->costSheet;

        if (! $sheet || $sheet->lines->isEmpty()) {
            throw new RuntimeException('Build the cost sheet before raising an invoice.');
        }

        // A loss-making job is billed only once Admin has approved it (a proforma is not a bill).
        if (($options['type'] ?? 'tax') === 'tax') {
            app(LossApproval::class)->assertCanBill($job);
        }

        if (! $this->gate->passes($job) && ! ($options['override_gate'] ?? false)) {
            throw new RuntimeException($this->gate->blockReason($job));
        }

        $entity = $job->billingEntity;

        if (! $entity) {
            throw new RuntimeException('The job has no booking account, so there is no entity to invoice from.');
        }

        $customer = Customer::find($options['customer_id'] ?? $job->billing_to_customer_id ?? $job->customer_id);

        if (! $customer) {
            throw new RuntimeException('No billing party is set on this job.');
        }

        $isExport = (bool) ($options['is_export'] ?? ($customer->country?->iso2 !== null && $customer->country?->iso2 !== 'IN'));
        $lut = app(Lut::class);
        $invoiceOn = \Illuminate\Support\Carbon::parse($options['invoice_date'] ?? now());
        // A LUT recorded on the company entity decides; the company-wide setting is the fallback where none is recorded.
        $hasLut = (bool) ($options['is_lut'] ?? ($lut->covers($entity, $invoiceOn) ?: Setting::where('key', 'billing.lut_on_file')->value('value')));

        if ($isExport && $hasLut && $problem = $lut->problem($entity, $invoiceOn)) {
            throw new RuntimeException($problem);
        }
        $withPayment = (bool) ($options['export_with_payment'] ?? false);

        $context = $this->taxes->contextFor($entity, $customer, $isExport, $hasLut, $withPayment);
        $driver = $this->taxes->driverFor($entity);

        // The bill type decides which charges go on the bill and how they are taxed. Without one (older callers) the
        // whole sell is billed at each charge's SAC rate, as before bill types existed.
        $category = filled($options['invoice_category_id'] ?? null) ? InvoiceCategory::findOrFail($options['invoice_category_id']) : null;
        $type = $options['type'] ?? 'tax';
        $gtaOption = $category?->gst_process === 'gta'
            ? ($options['gta_option'] ?? $customer->default_gta_option ?? 'rcm5')
            : null;

        if ($category?->gst_process === 'exempt' && empty($options['exemption_confirmed'])) {
            throw new RuntimeException('Tick that the goods on this bill are exempt from GST: the system does not decide it from the cargo.');
        }

        $lines = $sheet->lines->filter(fn ($line) => (float) $line->sale_amount > 0);

        if ($category) {
            $lines = isset($options['line_ids'])
                ? $lines->whereIn('id', array_map('intval', (array) $options['line_ids']))
                : $lines->filter(fn ($line) => InvoiceCategory::forHead($line->chargeHead)?->id === $category->id);

            // A charge already on a bill is not billed again (a proforma is only a request, so it may repeat one).
            if ($type === 'tax') {
                $lines = $lines->reject(fn ($line) => in_array($line->id, $this->billedSheetLineIds($job), true));
            }

            if ($lines->isEmpty()) {
                throw new RuntimeException("Nothing on this job is left to bill on a {$category->name}: tick the charges to bill, or pick another bill type.");
            }
        }

        return DB::transaction(function () use ($job, $lines, $entity, $customer, $context, $driver, $userId, $isExport, $hasLut, $withPayment, $options, $category, $gtaOption) {
            $invoice = Invoice::create([
                // Drafts carry a temporary marker; the real number is taken at issue.
                'invoice_no' => 'DRAFT-' . str()->upper(str()->random(8)),
                'billing_entity_id' => $entity->id,
                'financial_year_id' => $job->financial_year_id,
                'job_id' => $job->id,
                'customer_id' => $customer->id,
                'type' => $options['type'] ?? 'tax',
                'invoice_date' => $options['invoice_date'] ?? now()->toDateString(),
                // Credit days run from the invoice date: a back-dated invoice is due back-dated too.
                'due_date' => \Illuminate\Support\Carbon::parse($options['invoice_date'] ?? now())->addDays($customer->credit_days ?: 0)->toDateString(),
                'currency_id' => $job->currency_id,
                'exchange_rate' => $job->exchange_rate ?: 1,
                'tax_regime' => $driver->key(),
                'place_of_supply' => $context->placeOfSupplyStateCode,
                'is_export' => $isExport,
                'is_lut' => $hasLut,
                'lut_no' => $hasLut && $isExport ? $entity->lut_no : null,
                'is_zero_rated' => $isExport && ! $withPayment,
                'is_reverse_charge' => $gtaOption === 'rcm5',
                'invoice_category_id' => $category?->id,
                'gta_option' => $gtaOption,
                'exemption_text' => $category?->gst_process === 'exempt' ? (trim((string) ($options['exemption_text'] ?? '')) ?: $category->declaration) : null,
                'exemption_confirmed_by' => $category?->gst_process === 'exempt' ? $userId : null,
                'consignee_id' => $options['consignee_id'] ?? $job->consignee_id,
                'status' => 'draft',
                'issued_by' => $userId,
            ] + array_intersect_key($options, Invoice::HEADER_FIELDS));

            $order = 0;

            foreach ($lines as $line) {
                $isRcm = $gtaOption === 'rcm5' || (bool) ($options['rcm_heads'][$line->chargeHead?->id] ?? false);
                $this->createLine($invoice, $line, $context, $driver, $category, $gtaOption, $isRcm, $customer->id, $options['line_details'][$line->id] ?? null, $order++);
            }

            if ($invoice->lines()->count() === 0) {
                throw new RuntimeException('The cost sheet has no revenue lines to invoice.');
            }

            return $this->recalculate($invoice);
        });
    }

    /** One invoice line from a cost sheet line: its sell, taxed by the bill type's GST process or the charge's SAC rate. */
    private function createLine(Invoice $invoice, CostSheetLine $line, TaxContext $context, TaxRegimeDriver $driver, ?InvoiceCategory $category,
        ?string $gtaOption, bool $isRcm, int $customerId, ?string $details, int $order): void
    {
        $head = $line->chargeHead;
        $ratePercent = $category?->ratePercent($gtaOption) ?? $this->rateFor($head, $context->isInterState());

        $tax = $driver->calculateLine((float) $line->sale_amount, $ratePercent, $context, $isRcm);
        // Outside GST (reimbursement) prints no SAC; a type may print its own SAC (exempt transport: 996511).
        $sac = match (true) {
            $category?->gst_process === 'none' => null,
            filled($category?->hsn_sac_code) => $category->hsn_sac_code,
            default => $head?->hsnSacCode?->code,
        };

        $invoice->lines()->create([
            'charge_head_id' => $head?->id,
            'cost_sheet_line_id' => $line->id,
            'billing_to_customer_id' => $customerId,
            'narration_text' => $line->description,
            'details' => $details,
            'hsn_sac_code_id' => $sac === $head?->hsnSacCode?->code ? $head?->hsn_sac_code_id : null,
            'hsn_sac_code' => $sac,
            'quantity' => $line->quantity ?: 1,
            'rate' => $line->sale_rate ?: $line->sale_amount,
            'currency_id' => $line->currency_id ?? $invoice->currency_id,
            'exchange_rate' => $line->exchange_rate ?: 1,
            'basic_amount' => $tax->basicAmount,
            'cgst_percent' => $tax->cgstPercent,
            'cgst_amount' => $tax->cgstAmount,
            'sgst_percent' => $tax->sgstPercent,
            'sgst_amount' => $tax->sgstAmount,
            'igst_percent' => $tax->igstPercent,
            'igst_amount' => $tax->igstAmount,
            'is_rcm' => $tax->isRcm,
            'total_value' => $tax->totalValue(),
            'total_value_inr' => round($tax->totalValue() * ($line->exchange_rate ?: 1), 4),
            'sort_order' => $order,
        ]);
    }

    /**
     * Adds a cost sheet line to an existing invoice (a charge added to a proforma), taxed with the invoice's own
     * context and bill type, and works out the totals again.
     */
    public function addCostSheetLine(Invoice $invoice, CostSheetLine $line): Invoice
    {
        $invoice->loadMissing(['billingEntity.state', 'billingEntity.country', 'customer.state', 'customer.country', 'category']);
        $line->loadMissing('chargeHead.hsnSacCode');

        $context = $this->taxes->contextFor($invoice->billingEntity, $invoice->customer, (bool) $invoice->is_export, (bool) $invoice->is_lut,
            (bool) $invoice->is_export && ! $invoice->is_zero_rated);
        $driver = $this->taxes->driverFor($invoice->billingEntity);

        $this->createLine($invoice, $line, $context, $driver, $invoice->category, $invoice->gta_option, $invoice->gta_option === 'rcm5',
            (int) $invoice->customer_id, null, ((int) $invoice->lines()->max('sort_order')) + 1);

        return $this->recalculate($invoice->fresh());
    }

    /**
     * Turns a draft proforma into a draft tax invoice with the same lines. A draft has no number yet, so none is
     * wasted: issuing gives it the bill type's tax invoice number. Refused as assertBillableAsTax says.
     */
    public function proformaToTax(Invoice $invoice, bool $overrideGate = false): Invoice
    {
        if ($invoice->type !== 'proforma' || $invoice->status !== 'draft') {
            throw new RuntimeException('Only a draft proforma can be changed to a tax invoice. For an issued one, use "Make tax invoice from this PI".');
        }

        $this->assertBillableAsTax($invoice, $overrideGate);

        return DB::transaction(function () use ($invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            if ($invoice->type !== 'proforma' || $invoice->status !== 'draft') {
                throw new RuntimeException('This proforma has just been changed or issued.');
            }

            // The tax invoice is dated the day it is made, with the customer's credit period from then.
            $invoice->update([
                'type' => 'tax',
                'invoice_date' => today()->toDateString(),
                'due_date' => today()->addDays((int) ($invoice->customer?->credit_days ?: 0))->toDateString(),
            ]);

            return $invoice->fresh();
        });
    }

    /**
     * A new draft tax invoice from an issued proforma: the same charges, customer, bill type and header details,
     * dated today. The proforma stays as it is, the record of what the customer was asked for; its PI number stays in
     * the PI series. Refused as assertBillableAsTax says, so the same proforma never makes two tax invoices.
     */
    public function taxFromProforma(Invoice $proforma, int $userId, bool $overrideGate = false): Invoice
    {
        if ($proforma->type !== 'proforma' || ! $proforma->isIssued()) {
            throw new RuntimeException('Only an issued proforma makes a new tax invoice. A draft one can be changed to a tax invoice itself.');
        }

        return DB::transaction(function () use ($proforma, $userId, $overrideGate) {
            // One at a time per proforma: a second click waits here, then finds its charges already billed.
            $proforma = Invoice::lockForUpdate()->with('lines')->findOrFail($proforma->id);
            $this->assertBillableAsTax($proforma, $overrideGate);

            $lines = $proforma->lines;
            $tax = $this->draftFromJob($proforma->job, $userId, [
                'type' => 'tax',
                'invoice_category_id' => $proforma->invoice_category_id,
                'customer_id' => $proforma->customer_id,
                'consignee_id' => $proforma->consignee_id,
                'line_ids' => $lines->pluck('cost_sheet_line_id')->all(),
                'line_details' => $lines->filter(fn ($l) => filled($l->details))->mapWithKeys(fn ($l) => [$l->cost_sheet_line_id => $l->details])->all(),
                'rcm_heads' => $lines->filter(fn ($l) => $l->is_rcm)->mapWithKeys(fn ($l) => [$l->charge_head_id => true])->all(),
                'gta_option' => $proforma->gta_option,
                'exemption_confirmed' => filled($proforma->exemption_confirmed_by),
                'exemption_text' => $proforma->exemption_text,
                'is_export' => (bool) $proforma->is_export,
                'is_lut' => (bool) $proforma->is_lut,
                'export_with_payment' => (bool) $proforma->is_export && ! $proforma->is_zero_rated,
                'invoice_date' => today()->toDateString(),
                'override_gate' => true, // checked above
            ] + array_filter($proforma->only(array_keys(Invoice::HEADER_FIELDS)), fn ($v) => $v !== null));

            $tax->update(['remarks' => trim("Made from proforma {$proforma->invoice_no}. " . (string) $proforma->remarks)]);

            return $tax->fresh();
        });
    }

    /**
     * Whether a proforma's charges may go on a tax invoice now. Refused when a charge is no longer on the job's cost
     * sheet at the same amount (a rebuild or a rate change since: it would bill old figures, or slip past the next
     * check), when a charge is already on a tax invoice, while a loss-making job waits for Admin's approval, or when
     * the billing gate is not passed (unless $overrideGate, as for a user who may finalise).
     */
    private function assertBillableAsTax(Invoice $proforma, bool $overrideGate): void
    {
        $job = $proforma->job;
        if (! $job) {
            throw new RuntimeException('This proforma is not on a job, so it cannot become a tax invoice.');
        }

        $sheetLines = $job->costSheet?->lines()->get()->keyBy('id') ?? collect();
        $changed = $proforma->lines()->get()->filter(function ($line) use ($sheetLines) {
            $sheetLine = $line->cost_sheet_line_id ? $sheetLines->get($line->cost_sheet_line_id) : null;

            return ! $sheetLine
                || abs((float) $line->basic_amount - (float) $sheetLine->sale_amount) > 0.009
                || abs((float) $line->quantity - (float) ($sheetLine->quantity ?: 1)) > 0.00001;
        })->pluck('narration_text');
        if ($changed->isNotEmpty()) {
            throw new RuntimeException('The job\'s charges changed since this proforma was made (' . $changed->implode(', ')
                . '). Make the tax invoice from the job, or a new proforma.');
        }

        $billedOn = $this->billedOn($job);
        $clash = $proforma->lines()->get()->filter(fn ($l) => isset($billedOn[(int) $l->cost_sheet_line_id]))
            ->map(fn ($l) => "{$l->narration_text} (on {$billedOn[(int) $l->cost_sheet_line_id]})");
        if ($clash->isNotEmpty()) {
            throw new RuntimeException('Already on a tax invoice: ' . $clash->implode(', ') . '. Take it off this proforma, or credit the other invoice first.');
        }

        app(LossApproval::class)->assertCanBill($job);

        if (! $overrideGate && ! $this->gate->passes($job)) {
            throw new RuntimeException($this->gate->blockReason($job));
        }
    }

    /**
     * Takes the next number from the entity's series and freezes the invoice.
     * From here the document is immutable: corrections go through a credit or
     * debit note, which is what keeps the series gapless and auditable.
     */
    public function issue(Invoice $invoice, int $userId): Invoice
    {
        if ($invoice->isIssued()) {
            throw new RuntimeException('This invoice has already been issued.');
        }

        if ($invoice->lines()->count() === 0) {
            throw new RuntimeException('An invoice cannot be issued with no lines.');
        }

        // Checked again on issue: the margin may have turned negative, or grown worse, since the draft was made.
        if ($invoice->type === 'tax' && $invoice->job) {
            app(LossApproval::class)->assertCanBill($invoice->job);
        }

        return DB::transaction(function () use ($invoice, $userId) {
            $category = $invoice->type === 'tax' ? $invoice->category : null;
            $documentType = match (true) {
                $category !== null => 'invoice:' . $category->code,
                $invoice->type === 'credit_note' => 'credit_note',
                $invoice->type === 'debit_note' => 'debit_note',
                $invoice->type === 'proforma' => 'proforma',
                default => 'tax_invoice',
            };

            $prefix = match ($invoice->type) {
                'credit_note' => 'CN',
                'debit_note' => 'DN',
                'proforma' => 'PI',
                default => $invoice->billingEntity?->short_code === 'SI' ? 'SITR' : 'SLTR',
            };

            $number = NumberSequence::nextFor(
                $documentType,
                $invoice->billing_entity_id,
                $invoice->financial_year_id,
                null,
                // Each bill type has its own series, printed as SLCF/26-27/001; older series keep their own format.
                $category ? ['prefix' => $category->prefix, 'padding' => 3, 'format' => '{PREFIX}{FY}/{SEQ}'] : ['prefix' => $prefix, 'padding' => 3, 'format' => '{PREFIX}{FYC}/{SEQ}']
            );

            $invoice->update([
                'invoice_no' => $number,
                'status' => 'issued',
                'issued_at' => now(),
                'issued_by' => $userId,
            ]);

            $this->markJobBilled($invoice, $userId);

            // An advance taken for the job goes against this invoice at once.
            if (in_array($invoice->type, ['tax', 'debit_note'], true) && $invoice->job) {
                app(\App\Services\Jobs\JobSell::class)->applyAdvances($invoice->job);
            }

            return $invoice;
        });
    }

    /**
     * A tax invoice on a job that has been delivered marks the job billed. Nothing else does: a proforma is only a request
     * for payment, and a credit or debit note corrects a bill that already exists, so neither may move the job, and above
     * all neither may re-open a job that has been closed. The change is written to the job's history.
     */
    private function markJobBilled(Invoice $invoice, int $userId): void
    {
        $job = $invoice->job;

        if ($invoice->type !== 'tax' || ! $job || ! in_array($job->status, ['delivered', 'docs_pending', 'billing_pending'], true)) {
            return;
        }

        // A job split over several bills (Service, Transport, Reimbursement) is billed once all of its sell is invoiced.
        $sell = (float) ($job->costSheet?->revenue_total_inr ?? 0);
        $invoiced = (float) (\App\Services\Jobs\JobStatement::snapshot([$job->id])[$job->id]['invoiced'] ?? 0);

        if ($sell > 0 && $invoiced < $sell - 1) {
            return;
        }

        $from = $job->status;
        $job->update(['status' => 'billed']);

        \App\Models\JobStatusHistory::create([
            'job_id' => $job->id, 'from_status' => $from, 'to_status' => 'billed',
            'reason' => 'Invoice ' . $invoice->invoice_no . ' issued', 'changed_by' => $userId,
        ]);
    }

    /**
     * The cost-sheet lines of a job already on a live tax invoice (draft or issued, not cancelled) and not taken back by a
     * credit note, each with the number of the bill it is on ("a draft" while that bill has no number yet).
     *
     * @return array<int, string>
     */
    public function billedOn(Job $job): array
    {
        $lines = fn (string $type) => \App\Models\InvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q->where('job_id', $job->id)->where('type', $type)->where('status', '!=', 'cancelled'))
            ->with('invoice:id,invoice_no,status')->get();
        $label = fn ($line) => $line->invoice->isIssued() ? $line->invoice->invoice_no : 'a draft';
        $credited = $lines('credit_note')->whereNotNull('cost_sheet_line_id')->pluck('cost_sheet_line_id')->countBy();
        $taxLines = $lines('tax');
        $billed = [];

        foreach ($taxLines->whereNotNull('cost_sheet_line_id')->groupBy('cost_sheet_line_id') as $id => $group) {
            if ($group->count() > ($credited[$id] ?? 0)) {
                $billed[(int) $id] = $label($group->last());
            }
        }

        // An invoice from before bill types did not record its cost-sheet lines: a charge head it billed counts as billed.
        $older = $taxLines->whereNull('cost_sheet_line_id')->whereNotNull('charge_head_id')->keyBy('charge_head_id');

        foreach ($older->isNotEmpty() ? ($job->costSheet?->lines ?? collect()) : [] as $sheetLine) {
            if (isset($older[$sheetLine->charge_head_id])) {
                $billed[$sheetLine->id] ??= $label($older[$sheetLine->charge_head_id]);
            }
        }

        return $billed;
    }

    /** @return list<int> the cost-sheet lines already on a bill (see billedOn) */
    public function billedSheetLineIds(Job $job): array
    {
        return array_keys($this->billedOn($job));
    }

    /** Reverses an issued invoice with its own numbered credit note. */
    public function creditNote(Invoice $invoice, int $userId, string $reason, ?array $lineIds = null): Invoice
    {
        if (! $invoice->isIssued()) {
            throw new RuntimeException('Only an issued invoice can be credited.');
        }

        return DB::transaction(function () use ($invoice, $userId, $reason, $lineIds) {
            $note = $invoice->replicate(['invoice_no', 'issued_at', 'paid_amount', 'emailed_at'])->unsetRelations();
            $note->fill([
                'invoice_no' => 'DRAFT-' . str()->upper(str()->random(8)),
                'type' => 'credit_note',
                'against_invoice_id' => $invoice->id,
                'invoice_date' => now()->toDateString(),
                'status' => 'draft',
                'paid_amount' => 0,
                'remarks' => $reason,
                'issued_by' => $userId,
            ]);
            $note->save();

            $lines = $invoice->lines()
                ->when($lineIds, fn ($q) => $q->whereIn('id', $lineIds))
                ->get();

            foreach ($lines as $line) {
                $copy = $line->replicate();
                $copy->invoice_id = $note->id;
                $copy->save();
            }

            $this->recalculate($note);

            return $note;
        });
    }

    /**
     * A debit note raises a further charge against an issued tax invoice (extra detention, a rate
     * revision, a missed charge). It keeps the invoice's own tax treatment, so a zero-rated export
     * stays zero-rated and an inter-state supply stays IGST; each line is taxed at its charge head's rate.
     *
     * @param  array<int, array{charge_head_id: ?int, description: string, amount: float|int|string}>  $lines
     */
    public function debitNote(Invoice $invoice, int $userId, string $reason, array $lines): Invoice
    {
        if (! $invoice->isIssued() || $invoice->type !== 'tax') {
            throw new RuntimeException('A debit note can only be raised against an issued tax invoice.');
        }

        $lines = array_values(array_filter($lines, fn ($l) => (float) ($l['amount'] ?? 0) > 0));

        if ($lines === []) {
            throw new RuntimeException('Add at least one charge with an amount.');
        }

        $invoice->loadMissing(['billingEntity.state', 'billingEntity.country', 'customer.state', 'customer.country']);

        $withPayment = $invoice->is_export && ! $invoice->is_zero_rated;
        $context = $this->taxes->contextFor($invoice->billingEntity, $invoice->customer, (bool) $invoice->is_export, (bool) $invoice->is_lut, $withPayment);
        $driver = $this->taxes->driverFor($invoice->billingEntity);

        return DB::transaction(function () use ($invoice, $userId, $reason, $lines, $context, $driver) {
            $note = $invoice->replicate(['invoice_no', 'issued_at', 'paid_amount', 'emailed_at'])->unsetRelations();
            $note->fill([
                'invoice_no' => 'DRAFT-' . str()->upper(str()->random(8)),
                'type' => 'debit_note',
                'against_invoice_id' => $invoice->id,
                'invoice_date' => now()->toDateString(),
                'status' => 'draft',
                'paid_amount' => 0,
                'remarks' => $reason,
                'issued_by' => $userId,
            ]);
            $note->save();

            $rate = (float) ($invoice->exchange_rate ?: 1);

            foreach ($lines as $order => $line) {
                $head = filled($line['charge_head_id'] ?? null) ? ChargeHead::with('hsnSacCode')->find($line['charge_head_id']) : null;
                // The note keeps its invoice's bill type: a GTA bill's rate and reverse charge, an exempt or reimbursement bill's nil tax.
                $taxRate = $invoice->category?->ratePercent($invoice->gta_option) ?? $this->rateFor($head, $context->isInterState());
                $tax = $driver->calculateLine((float) $line['amount'], $taxRate, $context, $invoice->gta_option === 'rcm5');

                $note->lines()->create([
                    'charge_head_id' => $head?->id,
                    'billing_to_customer_id' => $invoice->customer_id,
                    'narration_text' => $line['description'],
                    'hsn_sac_code_id' => $head?->hsn_sac_code_id,
                    'hsn_sac_code' => $head?->hsnSacCode?->code,
                    'quantity' => 1,
                    'rate' => $tax->basicAmount,
                    'currency_id' => $invoice->currency_id,
                    'exchange_rate' => $rate,
                    'basic_amount' => $tax->basicAmount,
                    'cgst_percent' => $tax->cgstPercent,
                    'cgst_amount' => $tax->cgstAmount,
                    'sgst_percent' => $tax->sgstPercent,
                    'sgst_amount' => $tax->sgstAmount,
                    'igst_percent' => $tax->igstPercent,
                    'igst_amount' => $tax->igstAmount,
                    'is_rcm' => $tax->isRcm,
                    'total_value' => $tax->totalValue(),
                    'total_value_inr' => round($tax->totalValue() * $rate, 4),
                    'sort_order' => $order,
                ]);
            }

            return $this->recalculate($note);
        });
    }

    public function cancel(Invoice $invoice, string $reason): Invoice
    {
        if ($invoice->paid_amount > 0) {
            throw new RuntimeException('An invoice with payments against it cannot be cancelled. Raise a credit note instead.');
        }

        $invoice->update(['status' => 'cancelled', 'cancellation_reason' => $reason]);

        return $invoice;
    }

    /** Header totals are always the sum of the lines. */
    public function recalculate(Invoice $invoice): Invoice
    {
        $invoice->loadMissing('lines');

        $basic = (float) $invoice->lines->sum('basic_amount');
        $cgst = (float) $invoice->lines->sum('cgst_amount');
        $sgst = (float) $invoice->lines->sum('sgst_amount');
        $igst = (float) $invoice->lines->sum('igst_amount');

        // Reverse-charge tax is the recipient's to pay, so it is excluded here.
        $payableTax = (float) $invoice->lines
            ->where('is_rcm', false)
            ->sum(fn ($l) => (float) $l->cgst_amount + (float) $l->sgst_amount + (float) $l->igst_amount);

        $gross = $basic + $payableTax;
        $rounded = round($gross);

        $invoice->update([
            'basic_total' => round($basic, 4),
            'cgst_total' => round($cgst, 4),
            'sgst_total' => round($sgst, 4),
            'igst_total' => round($igst, 4),
            'round_off' => round($rounded - $gross, 4),
            'grand_total' => $rounded,
            'grand_total_inr' => round($rounded * ((float) $invoice->exchange_rate ?: 1), 4),
        ]);

        return $invoice->fresh('lines');
    }

    /** The rate for a head, split or full depending on the supply. */
    private function rateFor(?ChargeHead $head, bool $interState): float
    {
        $code = $head?->hsnSacCode;

        if (! $code) {
            return 0.0;
        }

        return $interState
            ? (float) $code->igst_percent
            : (float) $code->cgst_percent + (float) $code->sgst_percent;
    }
}
