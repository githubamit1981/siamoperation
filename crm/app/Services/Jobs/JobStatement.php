<?php

namespace App\Services\Jobs;

use App\Models\CostSheet;
use App\Models\ExpenseEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\LrRegister;
use App\Models\VendorBill;
use App\Services\CostSheets\CostSheetBuilder;
use App\Services\Reports\TransporterPayments;
use Illuminate\Support\Collection;

/**
 * A job's whole money picture in one place: what it earns and costs (the cost sheet, line by line), every expense behind
 * the cost, each truck's sell and cost, what was billed and collected, and what is owed to vendors. Built from the same
 * records the rest of the site uses, so it always agrees with them. Shown on screen and downloaded as Excel or PDF.
 */
class JobStatement
{
    /** Invoice types that bill the customer (a credit note takes back; a proforma is not a bill). */
    private const BILLING_TYPES = ['tax', 'debit_note', 'credit_note'];

    public function __construct(private CostSheetBuilder $costSheets, private TransporterPayments $trucks)
    {
    }

    /**
     * The few figures a list needs to say where each job stands, for a page of jobs at once (a handful of grouped
     * queries, not a statement per row): what was invoiced before GST, how many invoices, what is still to collect,
     * and costs waiting approval.
     *
     * @param  iterable<int>  $jobIds
     * @return array<int, array{invoiced: float, invoices: int, to_collect: float, cost_waiting: float}>
     */
    public static function snapshot(iterable $jobIds): array
    {
        $ids = collect($jobIds)->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        $billing = Invoice::whereIn('job_id', $ids)->whereIn('type', self::BILLING_TYPES)->where('status', '!=', 'cancelled')
            ->groupBy('job_id')
            ->selectRaw("job_id,
                SUM(CASE WHEN type = 'credit_note' THEN -1 ELSE 1 END * basic_total * COALESCE(NULLIF(exchange_rate, 0), 1)) AS invoiced,
                SUM(CASE WHEN type = 'tax' THEN 1 ELSE 0 END) AS invoices,
                SUM(CASE WHEN type = 'credit_note' THEN 0 WHEN grand_total_inr > paid_amount THEN grand_total_inr - paid_amount ELSE 0 END) AS to_collect")
            ->get()->keyBy('job_id');

        $costs = ExpenseEntry::whereIn('job_id', $ids)
            ->groupBy('job_id')
            ->selectRaw("job_id,
                SUM(CASE WHEN status IN ('draft', 'submitted') THEN basic_amount * COALESCE(NULLIF(exchange_rate, 0), 1) ELSE 0 END) AS cost_waiting")
            ->get()->keyBy('job_id');

        return $ids->mapWithKeys(fn ($id) => [$id => [
            'invoiced' => round((float) ($billing[$id]->invoiced ?? 0), 2),
            'invoices' => (int) ($billing[$id]->invoices ?? 0),
            'to_collect' => round((float) ($billing[$id]->to_collect ?? 0), 2),
            'cost_waiting' => round((float) ($costs[$id]->cost_waiting ?? 0), 2),
        ]])->all();
    }

    /** @return array<string, mixed> */
    public function for(Job $job): array
    {
        $job->loadMissing(['customer', 'loadingPoint', 'deliveryPoint', 'tradeLane', 'quotation', 'billingEntity', 'vehicles']);

        $sales = $this->sales($job);
        $expenses = $this->expenses($job);
        $invoices = $this->invoices($job);
        $vendorBills = $this->vendorBills($job);

        $revenue = round($sales['lines']->sum('sale'), 2);
        $cost = round($sales['lines']->sum('cost'), 2);
        $billedBasic = round($invoices['rows']->sum('signed_basic'), 2);

        return [
            'job' => $job,
            'overview' => $this->overview($job),
            'quoted' => $this->quoted($job),
            'sales' => $sales,
            'expenses' => $expenses,
            'trucks' => $this->trucks($job),
            'units' => $this->units($job),
            'detention' => $this->detention($job),
            'parking' => $this->parking($job),
            'invoices' => $invoices,
            'invoiceLines' => $this->invoiceLines($job),
            'receipts' => $this->receipts($invoices['rows']),
            'vendorBills' => $vendorBills,
            'billingByHead' => $this->billingByHead($sales['lines'], $job),
            'summary' => [
                'revenue' => $revenue,
                'cost' => $cost,
                'profit' => round($revenue - $cost, 2),
                'margin_percent' => $revenue > 0 ? round(($revenue - $cost) / $revenue * 100, 2) : null,
                'cost_waiting' => round($expenses['rows']->whereIn('status', ['draft', 'submitted'])->sum('basic'), 2),
                'billed_basic' => $billedBasic,
                'billed_total' => round($invoices['rows']->sum('signed_total'), 2),
                'not_billed' => round(max(0, $revenue - $billedBasic), 2),
                'over_billed' => round(max(0, $billedBasic - $revenue), 2),
                'received' => round($invoices['rows']->sum('received'), 2),
                'customer_tds' => round($invoices['rows']->sum('tds'), 2),
                'to_collect' => round($invoices['rows']->sum('outstanding'), 2),
                'vendor_owed' => round($vendorBills->sum('balance'), 2),
                'cost_not_billed_by_vendor' => round($expenses['rows']->where('status', 'approved')->whereNull('vendor_bill_no')->sum('basic'), 2),
            ],
        ];
    }

    /** @return array<string, string> the job itself: who, what, where, when — label => value (blank ones left out) */
    private function overview(Job $job): array
    {
        $job->loadMissing(['consignee', 'billingToCustomer', 'project', 'incoterm', 'cargo', 'currency', 'transporter', 'creator', 'tradeLane']);
        $date = fn ($d) => $d ? \App\Support\Format::date($d) : null;
        $weight = fn ($w) => $w !== null && (float) $w > 0 ? rtrim(rtrim(number_format((float) $w, 3), '0'), '.') . ' ' . ($job->weight_type ?? '') : null;

        return array_filter([
            'Job no' => $job->job_no,
            'Job date' => $date($job->job_date),
            'Status' => Job::STATUSES[$job->status] ?? $job->status,
            'Booking account' => $job->billingEntity?->name,
            'Mode / type' => (Job::OPERATION_TYPES[$job->operation_type] ?? $job->operation_type) . ', ' . ucfirst((string) $job->shipment_type),
            'Customer' => $job->customer?->name,
            'Billed to' => $job->billingToCustomer?->name ?? $job->customer?->name,
            'Consignee' => $job->consignee?->name,
            'Project' => $job->project?->name,
            'Quotation' => $job->quotation?->quotation_no,
            'Customer order no' => $job->customer_order_no,
            'Trade lane' => $job->tradeLane?->name,
            'Route' => trim(($job->loadingPoint?->name ?? '') . ' → ' . ($job->deliveryPoint?->name ?? ''), ' →') ?: null,
            'Cargo' => trim(($job->cargo?->name ?? '') . ($job->item_details ? ' — ' . $job->item_details : ''), ' —') ?: null,
            'Gross / net weight' => trim(($weight($job->gross_weight) ?? '') . ' / ' . ($weight($job->net_weight) ?? ''), ' /') ?: null,
            'Packages' => $job->no_of_packages ? $job->no_of_packages . ' ' . ($job->packing_type ?? '') : null,
            'Units' => (string) $job->vehicles->where('status', '!=', 'cancelled')->count() . ' ' . \App\Support\UnitLabels::title($job->operation_type, true),
            'Incoterm' => $job->incoterm?->code,
            'Currency' => $job->currency?->code ? $job->currency->code . ($job->exchange_rate && (float) $job->exchange_rate != 1 ? ' @ ' . (float) $job->exchange_rate : '') : null,
            'Shipping Bill' => $job->sb_no ? $job->sb_no . ($job->sb_date ? ' dt. ' . $date($job->sb_date) : '') : null,
            'Bill of Entry' => $job->be_no ? $job->be_no . ($job->be_date ? ' dt. ' . $date($job->be_date) : '') : null,
            'Closed on' => $date($job->closed_at),
            'Created by' => $job->creator?->name,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** @return Collection<int, array<string, mixed>> the price agreed with the customer: the quotation's lines */
    private function quoted(Job $job): Collection
    {
        $job->loadMissing(['quotation.lines.chargeHead', 'quotation.lines.vehicleType']);

        return collect($job->quotation?->lines ?? [])->sortBy('sort_order')->map(fn ($l) => [
            'head' => $l->chargeHead?->name ?? '—', 'description' => $l->description, 'vehicle_type' => $l->vehicleType?->name,
            'basis' => $l->basis, 'quantity' => (float) $l->quantity, 'rate' => (float) $l->rate,
            'amount' => round((float) ($l->amount_inr ?: $l->amount), 2),
        ])->values();
    }

    /**
     * Every unit on the job (truck, container, wagon…) with its key dates, detention and parking: what happened to it.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function units(Job $job): Collection
    {
        return $job->vehicles()->with(['vehicleType:id,name', 'transporter:id,name', 'milestones', 'detention', 'parkingEntries'])->orderBy('id')->get()
            ->map(function ($v) {
                $done = $v->milestones->whereNotNull('actual_date')->sortBy('sequence');

                return [
                    'unit' => $v->displayVehicleNo(),
                    'type' => $v->vehicleType?->name,
                    'transporter' => $v->transporter?->name,
                    'lr_no' => $v->lr_no,
                    'status' => ucfirst(str_replace('_', ' ', (string) $v->status)),
                    'first' => $done->first() ? $done->first()->name . ' ' . \App\Support\Format::date($done->first()->actual_date) : null,
                    'last' => $done->last() ? $done->last()->name . ' ' . \App\Support\Format::date($done->last()->actual_date) : null,
                    'progress' => $v->progressPercent(),
                    'weight' => $v->weight ? rtrim(rtrim(number_format((float) $v->weight, 3), '0'), '.') . ' ' . $v->weight_type : null,
                    'detention_payable' => round((float) $v->detention?->payable_total, 2),
                    'detention_billable' => round((float) $v->detention?->billable_total, 2),
                    'parking' => round((float) $v->parkingEntries->sum('amount'), 2),
                    'pod' => $v->pod_received_at ? \App\Support\Format::date($v->pod_received_at) . ($v->pod_condition && $v->pod_condition !== 'ok' ? ' (' . $v->pod_condition . ')' : '') : null,
                ];
            });
    }

    /** @return Collection<int, array<string, mixed>> detention per unit: the clock, days, what the vendor charges and what is billed */
    private function detention(Job $job): Collection
    {
        return $job->detentionEntries()->with('jobVehicle:id,vehicle_no')->orderBy('id')->get()->map(fn ($d) => [
            'unit' => $d->jobVehicle?->vehicle_no,
            'from' => \App\Support\Format::date($d->clock_start_date),
            'to' => \App\Support\Format::date($d->clock_end_date),
            'days' => (int) $d->total_days,
            'payable' => round((float) $d->payable_total, 2),
            'billable' => round((float) $d->billable_total, 2),
            'margin' => round((float) $d->detention_margin, 2),
            'approved' => (bool) $d->approved_at,
        ]);
    }

    /** @return Collection<int, array<string, mixed>> parking slips for the job's units */
    private function parking(Job $job): Collection
    {
        return \App\Models\ParkingEntry::whereIn('job_vehicle_id', $job->vehicles->pluck('id'))->with(['jobVehicle:id,vehicle_no', 'port:id,name', 'vendor:id,name'])
            ->orderBy('entry_date')->get()->map(fn ($p) => [
                'unit' => $p->jobVehicle?->vehicle_no, 'yard' => $p->port?->name, 'vendor' => $p->vendor?->name, 'slip' => $p->slip_no,
                'in' => \App\Support\Format::date($p->entry_date), 'out' => $p->exit_date ? \App\Support\Format::date($p->exit_date) : null,
                'amount' => round((float) $p->amount, 2), 'billable' => (bool) $p->is_billable,
            ]);
    }

    /** @return Collection<int, array<string, mixed>> every line billed, invoice by invoice: what the customer was charged for */
    private function invoiceLines(Job $job): Collection
    {
        return \App\Models\InvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q->where('job_id', $job->id)->whereIn('type', self::BILLING_TYPES)->where('status', '!=', 'cancelled'))
            ->with(['invoice:id,invoice_no,type,exchange_rate,invoice_date', 'chargeHead:id,name', 'jobVehicle:id,vehicle_no'])
            ->orderBy('invoice_id')->orderBy('sort_order')->get()
            ->map(function ($l) {
                $sign = $l->invoice->type === 'credit_note' ? -1 : 1;
                $rate = (float) $l->invoice->exchange_rate ?: 1;

                return [
                    'invoice_no' => $l->invoice->invoice_no,
                    'head' => $l->chargeHead?->name ?? '—',
                    'narration' => $l->narration_text,
                    'unit' => $l->jobVehicle?->vehicle_no,
                    'sac' => $l->hsn_sac_code,
                    'quantity' => (float) $l->quantity,
                    'rate' => (float) $l->rate,
                    'basic' => round($sign * (float) $l->basic_amount * $rate, 2),
                    'gst' => round($sign * ((float) $l->cgst_amount + (float) $l->sgst_amount + (float) $l->igst_amount) * $rate, 2),
                    'total' => round($sign * (float) $l->total_value_inr, 2),
                ];
            });
    }

    /**
     * Money received against the job's invoices: each receipt's share, with the TDS the customer deducted.
     *
     * @param  Collection<int, array<string, mixed>>  $invoiceRows
     * @return Collection<int, array<string, mixed>>
     */
    private function receipts(Collection $invoiceRows): Collection
    {
        $ids = $invoiceRows->map(fn ($r) => $r['invoice']->id);

        return \App\Models\ReceiptAllocation::whereIn('invoice_id', $ids)->with(['receipt:id,receipt_no,receipt_date,mode,reference_no', 'invoice:id,invoice_no'])
            ->get()->sortBy(fn ($a) => $a->receipt?->receipt_date?->format('Y-m-d') . $a->id)->values()
            ->map(fn ($a) => [
                'receipt_no' => $a->receipt?->receipt_no, 'date' => \App\Support\Format::date($a->receipt?->receipt_date),
                'mode' => $a->receipt?->mode, 'reference' => $a->receipt?->reference_no, 'invoice_no' => $a->invoice?->invoice_no,
                'amount' => round((float) $a->amount, 2), 'tds' => round((float) $a->tds_amount, 2),
            ]);
    }

    /**
     * Revenue and cost by line, from the job's latest cost sheet; before one is built, the same lines worked out from
     * the quotation and the approved costs (nothing is saved).
     *
     * @return array{lines: Collection<int, array<string, mixed>>, sheet: ?CostSheet, preview: bool}
     */
    private function sales(Job $job): array
    {
        $sheet = $job->costSheet()->with('lines.chargeHead')->first();

        $lines = $sheet
            ? $sheet->lines->sortBy('sort_order')->map(fn ($l) => [
                'head' => $l->chargeHead?->name ?? '—', 'charge_head_id' => $l->charge_head_id, 'description' => $l->description, 'basis' => $l->basis,
                'quantity' => (float) $l->quantity, 'sale_rate' => (float) $l->sale_rate, 'sale' => (float) $l->sale_amount_inr,
                'cost_rate' => (float) $l->cost_rate, 'cost' => (float) $l->cost_amount_inr, 'manual' => (bool) $l->is_manual,
            ])
            : collect($this->costSheets->previewLines($job))->map(fn ($l) => [
                'head' => \App\Models\ChargeHead::find($l['charge_head_id'] ?? 0)?->name ?? '—', 'charge_head_id' => $l['charge_head_id'] ?? null,
                'description' => $l['description'], 'basis' => $l['basis'], 'quantity' => (float) $l['quantity'], 'sale_rate' => (float) $l['sale_rate'],
                'sale' => (float) $l['sale_amount_inr'], 'cost_rate' => (float) $l['cost_rate'], 'cost' => (float) $l['cost_amount_inr'], 'manual' => false,
            ]);

        $lines = $lines->map(fn ($l) => $l + ['margin' => round($l['sale'] - $l['cost'], 2)])->values();

        // A saved cost sheet can fall behind: costs approved, trucks placed or detention worked out after it was built.
        // What it would say if rebuilt now is shown beside it, so the gap is plain (its hand-added lines aside).
        $stale = $sheet ? $this->drift($sheet, $job) : null;

        return ['lines' => $lines, 'sheet' => $sheet, 'preview' => $sheet === null, 'stale' => $stale];
    }

    /**
     * How far a saved cost sheet is behind the job: its built lines (hand-added ones aside) against what a rebuild
     * would give now. A rebuild leaves out a charge head typed by hand, so the comparison does too. Null when they
     * agree within a rupee.
     *
     * @return array{sale: float, cost: float, now_sale: float, now_cost: float}|null
     */
    public function drift(CostSheet $sheet, ?Job $job = null): ?array
    {
        $job ??= $sheet->job;
        $built = $sheet->lines->where('is_manual', false);
        $sale = round((float) $built->sum('sale_amount_inr'), 2);
        $cost = round((float) $built->sum('cost_amount_inr'), 2);
        $now = collect($this->costSheets->withoutHandTyped(
            $this->costSheets->previewLines($job),
            $sheet->lines->where('is_manual', true)->pluck('charge_head_id')
        ));
        $nowSale = round((float) $now->sum('sale_amount_inr'), 2);
        $nowCost = round((float) $now->sum('cost_amount_inr'), 2);

        return abs($nowSale - $sale) > 1 || abs($nowCost - $cost) > 1
            ? ['sale' => $sale, 'cost' => $cost, 'now_sale' => $nowSale, 'now_cost' => $nowCost]
            : null;
    }

    /**
     * Cost typed on the cost sheet by hand that no approved expense backs, charge head by charge head. Such a cost is
     * in the margin but cannot be paid or tracked against a vendor until it is booked.
     *
     * @return array{total: float, heads: list<string>}
     */
    public function unbookedCost(CostSheet $sheet): array
    {
        $sheet->loadMissing('lines.chargeHead');
        $booked = ExpenseEntry::where('job_id', $sheet->job_id)->where('status', 'approved')->get(['charge_head_id', 'basic_amount', 'exchange_rate'])
            ->groupBy('charge_head_id')->map(fn ($rows) => $rows->sum(fn ($e) => (float) $e->basic_amount * ((float) $e->exchange_rate ?: 1)));

        $gaps = $sheet->lines->where('is_manual', true)->groupBy('charge_head_id')
            ->map(fn ($lines, $head) => [
                'name' => $lines->first()->chargeHead?->name ?? ($lines->first()->description ?: 'Other'),
                'gap' => round((float) $lines->sum('cost_amount_inr') - (float) ($booked[$head] ?? 0), 2),
            ])
            ->filter(fn ($row) => $row['gap'] > 1);

        return ['total' => round($gaps->sum('gap'), 2), 'heads' => $gaps->pluck('name')->values()->all()];
    }

    /** @return array{rows: Collection<int, array<string, mixed>>} every expense booked on the job, with its state */
    private function expenses(Job $job): array
    {
        $rows = ExpenseEntry::where('job_id', $job->id)
            ->with(['chargeHead:id,name', 'vendor:id,name', 'jobVehicle:id,vehicle_no', 'lrRegister:id,lr_no', 'vendorBill:id,bill_no,status'])
            ->orderBy('id')->get()
            ->map(fn (ExpenseEntry $e) => [
                'id' => $e->id,
                'date' => $e->created_at,
                'head' => $e->chargeHead?->name ?? '—',
                'narration' => $e->narration_text,
                'vendor' => $e->vendor?->name,
                'vehicle' => $e->jobVehicle?->vehicle_no,
                'lr_no' => $e->lrRegister?->lr_no,
                'basic' => round((float) $e->basic_amount * ((float) $e->exchange_rate ?: 1), 2),
                'gst' => round(((float) $e->cgst_amount + (float) $e->sgst_amount + (float) $e->igst_amount) * ((float) $e->exchange_rate ?: 1), 2),
                'total' => round((float) $e->total_amount * ((float) $e->exchange_rate ?: 1), 2),
                'status' => $e->status,
                'vendor_bill_no' => $e->vendorBill?->bill_no,
            ]);

        return ['rows' => $rows];
    }

    /** @return Collection<int, array<string, mixed>> each truck's sell, cost and money to the transporter (road jobs) */
    private function trucks(Job $job): Collection
    {
        if ($job->operation_type !== 'road') {
            return collect();
        }

        $lrs = LrRegister::where('job_id', $job->id)->where('status', 'used')
            ->with(['transporter:id,name,pan', 'jobVehicle:id,vehicle_type_id,status', 'freightExpense'])
            ->orderBy('lr_date')->orderBy('serial_no')->get();
        $job->loadMissing(['quotation.lines.chargeHead', 'quotation.lines.vehicleType', 'customer']);
        $lrs->each->setRelation('job', $job);

        return $lrs->map(fn (LrRegister $lr) => $this->trucks->row($lr));
    }

    /** @return array{rows: Collection<int, array<string, mixed>>} invoices and notes, signed (a credit note takes back) */
    private function invoices(Job $job): array
    {
        $rows = Invoice::where('job_id', $job->id)->whereIn('type', self::BILLING_TYPES)->where('status', '!=', 'cancelled')
            ->with('allocations')->orderBy('invoice_date')->orderBy('id')->get()
            ->map(function (Invoice $i) {
                $sign = $i->type === 'credit_note' ? -1 : 1;
                $rate = (float) $i->exchange_rate ?: 1;
                $received = (float) $i->allocations->sum('amount');
                $tds = (float) $i->allocations->sum('tds_amount');
                $total = (float) $i->grand_total_inr;

                return [
                    'invoice' => $i,
                    'type' => ['tax' => 'Invoice', 'debit_note' => 'Debit note', 'credit_note' => 'Credit note'][$i->type] ?? $i->type,
                    'basic' => round((float) $i->basic_total * $rate, 2),
                    'gst' => round(((float) $i->cgst_total + (float) $i->sgst_total + (float) $i->igst_total) * $rate, 2),
                    'total' => round($total, 2),
                    'signed_basic' => round($sign * (float) $i->basic_total * $rate, 2),
                    'signed_total' => round($sign * $total, 2),
                    'received' => round($received, 2),
                    'tds' => round($tds, 2),
                    'outstanding' => $sign > 0 ? round(max(0, $total - $received - $tds), 2) : 0.0,
                ];
            });

        return ['rows' => $rows];
    }

    /** @return Collection<int, array<string, mixed>> bills from vendors for this job, and what is still to pay */
    private function vendorBills(Job $job): Collection
    {
        $billIds = ExpenseEntry::where('job_id', $job->id)->whereNotNull('vendor_bill_id')->pluck('vendor_bill_id');

        return VendorBill::query()->where(fn ($q) => $q->where('job_id', $job->id)->orWhereIn('id', $billIds))
            ->with('vendor:id,name')->orderBy('bill_date')->get()
            ->map(fn (VendorBill $b) => [
                'bill' => $b,
                'vendor' => $b->vendor?->name,
                'total' => round((float) $b->total_amount * ((float) $b->exchange_rate ?: 1), 2),
                'tds' => round((float) $b->tds_amount * ((float) $b->exchange_rate ?: 1), 2),
                'payable' => round((float) $b->payable_amount * ((float) $b->exchange_rate ?: 1), 2),
                'paid' => round((float) $b->paid_amount * ((float) $b->exchange_rate ?: 1), 2),
                'balance' => round(max(0, ((float) $b->payable_amount - (float) $b->paid_amount) * ((float) $b->exchange_rate ?: 1)), 2),
            ]);
    }

    /**
     * What the cost sheet says each charge head earns against what has actually been billed for it (before GST), so an
     * unbilled or over-billed head stands out.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function billingByHead(Collection $lines, Job $job): Collection
    {
        $billed = \App\Models\InvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q->where('job_id', $job->id)->whereIn('type', self::BILLING_TYPES)->where('status', '!=', 'cancelled'))
            ->with(['invoice:id,type,exchange_rate', 'chargeHead:id,name'])->get()
            ->groupBy(fn ($l) => $l->charge_head_id ?? 0)
            ->map(fn ($group) => [
                'head' => $group->first()->chargeHead?->name ?? ($group->first()->narration_text ?: 'Other'),
                'billed' => round($group->sum(fn ($l) => ($l->invoice->type === 'credit_note' ? -1 : 1) * (float) $l->basic_amount * ((float) $l->invoice->exchange_rate ?: 1)), 2),
            ]);

        $sheet = $lines->groupBy(fn ($l) => $l['charge_head_id'] ?? 0)->map(fn ($group) => ['head' => $group->first()['head'], 'sale' => round($group->sum('sale'), 2)]);

        return $sheet->keys()->merge($billed->keys())->unique()->map(fn ($k) => [
            'head' => $sheet[$k]['head'] ?? $billed[$k]['head'] ?? '—',
            'sale' => $sheet[$k]['sale'] ?? 0.0,
            'billed' => $billed[$k]['billed'] ?? 0.0,
            'difference' => round(($sheet[$k]['sale'] ?? 0.0) - ($billed[$k]['billed'] ?? 0.0), 2),
        ])->filter(fn ($r) => $r['sale'] != 0 || $r['billed'] != 0)->values();
    }
}
