<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\ScopesToCustomer;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\Receipt;
use App\Support\CustomerView;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Self-service reports for a customer, each on screen and as Excel, always limited to their own shipments and invoices
 * and built only from customer-visible fields.
 */
class CustomerReportsController extends Controller
{
    use ScopesToCustomer;

    public function index(): View
    {
        return view('portal.customer.reports.index');
    }

    /** Every shipment in a period. */
    public function shipments(Request $request)
    {
        [$from, $to] = $this->period($request);
        $jobs = $this->jobs($this->customerId($request))->whereBetween('job_date', [$from, $to])
            ->with(['vehicles.milestones', 'invoices', 'loadingPoint', 'deliveryPoint', 'consignee'])->orderBy('job_date')->orderBy('id')->get();

        $rows = $jobs->map(function (Job $j) {
            $units = $j->vehicles->where('status', '!=', 'cancelled');
            $delivered = $units->flatMap->milestones->where('code', 'unloading')->max('actual_date');

            return [
                'job' => $j, 'job_no' => $j->job_no, 'date' => $j->job_date, 'mode' => ucfirst($j->operation_type), 'direction' => ucfirst($j->shipment_type),
                'from' => $j->loadingPoint?->name, 'to' => $j->deliveryPoint?->name, 'consignee' => $j->consignee?->name, 'order_no' => $j->customer_order_no,
                'units' => $units->count(), 'weight' => $j->gross_weight ? (float) $j->gross_weight . ' ' . $j->weight_type : null, 'packages' => $j->no_of_packages,
                'stage' => CustomerView::stageLabel($j), 'delivered' => $delivered && $units->every(fn ($u) => $u->status === 'delivered') ? Carbon::parse($delivered) : null,
            ];
        });

        if ($request->input('export') === 'xlsx') {
            return $this->xlsx("Shipment register {$from} to {$to}.xlsx",
                ['Job no', 'Date', 'Mode', 'Direction', 'From', 'To', 'Consignee', 'Your order no', 'Units', 'Weight', 'Packages', 'Stage', 'Delivered on'],
                $rows->map(fn ($r) => [$r['job_no'], $r['date'], $r['mode'], $r['direction'], $r['from'], $r['to'], $r['consignee'], $r['order_no'], $r['units'], $r['weight'], $r['packages'], $r['stage'], $r['delivered']]));
        }

        return view('portal.customer.reports.shipments', compact('rows', 'from', 'to'));
    }

    /**
     * LR register: every consignment note issued on the customer's shipments in a period, with their own references
     * (order, trip, SO/STO, delivery and billing numbers) so it can be matched against their system. Only the
     * customer-eligible LR fields are used; transporter money never appears.
     */
    public function lrs(Request $request)
    {
        [$from, $to] = $this->period($request);
        $lrs = \App\Models\LrRegister::whereIn('job_id', $this->jobs($this->customerId($request))->select('id'))
            ->where('status', 'used')->whereDate('lr_date', '>=', $from)->whereDate('lr_date', '<=', $to)->with('job:id,job_no')->orderBy('lr_date')->orderBy('lr_no')->get();

        $rows = $lrs->map(fn ($lr) => ['lr' => $lr, 'job_no' => $lr->job?->job_no] + CustomerView::lr($lr));

        if ($request->input('export') === 'xlsx') {
            return $this->xlsx("LR register {$from} to {$to}.xlsx",
                ['LR no', 'LR date', 'Job no', 'Vehicle no', 'From', 'To', 'Consignee', 'Goods', 'Packages', 'Actual weight', 'Charged weight', 'Unit',
                    'E-way bill', 'E-way bill date', 'Your order no', 'Trip no', 'SO / STO no', 'Delivery no', 'Shipment no', 'Billing document no', 'Your invoice no'],
                $rows->map(fn ($r) => [$r['lr_no'], $r['lr_date'], $r['job_no'], $r['vehicle_no'], $r['from_place'], $r['to_place'], $r['consignee_name'],
                    $r['goods_description'], $r['packages_count'], $r['actual_weight'] !== null ? (float) $r['actual_weight'] : null,
                    $r['charged_weight'] !== null ? (float) $r['charged_weight'] : null, $r['weight_unit'], $r['eway_bill_no'], $r['eway_bill_date'], $r['order_no'], $r['trip_no'],
                    $r['so_sto_no'], $r['delivery_number'], $r['shipment_no'], $r['billing_document_no'], $r['customer_invoice_no']]));
        }

        return view('portal.customer.reports.lrs', compact('rows', 'from', 'to'));
    }

    /** Daily status: every truck, container or wagon still on the move, where it is and what comes next. */
    public function status(Request $request)
    {
        $units = JobVehicle::whereIn('job_id', $this->jobs($this->customerId($request))->open()->select('id'))
            ->whereIn('status', JobVehicle::MOVING_STATUSES)->with(['job.loadingPoint', 'job.deliveryPoint', 'milestones'])->orderBy('job_id')->orderBy('id')->get();

        $rows = $units->map(function (JobVehicle $u) {
            $last = CustomerView::lastStep($u);
            $next = $u->milestones->filter(fn ($m) => ! $m->actual_date)->sortBy('sequence')->first();
            $late = CustomerView::overdueSteps($u);

            return [
                'unit' => $u, 'job_no' => $u->job->job_no, 'unit_no' => $u->vehicle_no, 'lr_no' => $u->lr_no,
                'route' => trim(($u->job->loadingPoint?->name ?? '') . ' → ' . ($u->job->deliveryPoint?->name ?? ''), ' →'),
                'last' => $last?->name, 'last_on' => $last?->actual_date, 'next' => $next?->name, 'next_due' => $next?->planned_date,
                'delayed' => $late->isNotEmpty(), 'late_step' => $late->first()?->name,
            ];
        });

        if ($request->input('export') === 'xlsx') {
            return $this->xlsx('Daily status ' . now()->format('Y-m-d') . '.xlsx',
                ['Job no', 'Truck / container / wagon', 'LR no', 'Route', 'Last step', 'On', 'Next step', 'Due', 'Delayed'],
                $rows->map(fn ($r) => [$r['job_no'], $r['unit_no'], $r['lr_no'], $r['route'], $r['last'], $r['last_on'], $r['next'], $r['next_due'], $r['delayed'] ? 'Yes: ' . $r['late_step'] : 'No']));
        }

        return view('portal.customer.reports.status', compact('rows'));
    }

    /** Delivery performance: promised against actual delivery for every unit delivered in the period. */
    public function performance(Request $request)
    {
        [$from, $to] = $this->period($request);

        $units = JobVehicle::whereIn('job_id', $this->jobs($this->customerId($request))->select('id'))->where('status', 'delivered')
            ->whereHas('milestones', fn ($m) => $m->where('code', 'unloading')->whereBetween('actual_date', [$from, $to]))
            ->with(['job.loadingPoint', 'job.deliveryPoint', 'milestones'])->get();

        $rows = $units->map(function (JobVehicle $u) {
            $delivered = $u->milestones->firstWhere('code', 'unloading');
            $started = $u->milestones->filter(fn ($m) => $m->actual_date)->sortBy('sequence')->first()?->actual_date;
            $late = $delivered?->planned_date && $delivered->actual_date ? (int) $delivered->planned_date->diffInDays($delivered->actual_date, false) : null;

            return [
                'job_no' => $u->job->job_no, 'unit_no' => $u->vehicle_no,
                'route' => trim(($u->job->loadingPoint?->name ?? '') . ' → ' . ($u->job->deliveryPoint?->name ?? ''), ' →'),
                'started' => $started, 'promised' => $delivered?->planned_date, 'delivered' => $delivered?->actual_date,
                'transit_days' => $started && $delivered?->actual_date ? (int) $started->diffInDays($delivered->actual_date) : null,
                'days_late' => $late, 'on_time' => $late === null ? null : $late <= 0,
            ];
        })->sortBy('delivered')->values();

        $measured = $rows->whereNotNull('on_time');
        $summary = [
            'delivered' => $rows->count(),
            'on_time_pct' => $measured->isEmpty() ? null : round($measured->where('on_time', true)->count() / $measured->count() * 100),
            'avg_transit' => $rows->whereNotNull('transit_days')->avg('transit_days'),
        ];

        if ($request->input('export') === 'xlsx') {
            return $this->xlsx("Delivery performance {$from} to {$to}.xlsx",
                ['Job no', 'Truck / container / wagon', 'Route', 'Started', 'Promised delivery', 'Delivered', 'Transit days', 'Days late', 'On time'],
                $rows->map(fn ($r) => [$r['job_no'], $r['unit_no'], $r['route'], $r['started'], $r['promised'], $r['delivered'], $r['transit_days'], $r['days_late'],
                    $r['on_time'] === null ? '-' : ($r['on_time'] ? 'Yes' : 'No')]));
        }

        return view('portal.customer.reports.performance', compact('rows', 'summary', 'from', 'to'));
    }

    /** Account summary: billed, paid and outstanding by month, and how old the outstanding is. */
    public function account(Request $request)
    {
        $customerId = $this->customerId($request);
        $today = Carbon::today();
        $invoices = $this->invoices($customerId);

        if ($request->input('export') === 'xlsx') {
            // Streamed in batches, however many invoices the customer has.
            return $this->xlsx('Account summary ' . now()->format('Y-m-d') . '.xlsx', ['Invoice', 'Date', 'Job', 'Due', 'Total', 'Balance', 'Status', 'Disputed'],
                (clone $invoices)->with('job:id,job_no')->orderBy('invoice_date')->orderBy('id')->lazy(1000)->map(fn (Invoice $i) => [$i->invoice_no, $i->invoice_date, $i->job?->job_no, $i->due_date,
                    round($i->signed('grand_total_inr'), 2), round($i->signedBalance(), 2), ucfirst(str_replace('_', ' ', $i->status)), $i->isDisputed() ? 'Yes' : '']));
        }

        // Totals by month and by age, worked out in the database (a large customer has tens of thousands of invoices).
        $signedTotal = "CASE WHEN invoices.type = 'credit_note' THEN -invoices.grand_total_inr ELSE invoices.grand_total_inr END";
        $openBalance = "CASE WHEN invoices.status IN ('issued', 'part_paid') THEN " . Invoice::signedBalanceSql() . ' ELSE 0 END';
        $month = \App\Support\Sql::yearMonth('invoices.invoice_date');

        $received = Receipt::where('customer_id', $customerId)
            ->selectRaw(\App\Support\Sql::yearMonth('receipt_date') . ' AS ym, SUM(amount) AS amount')->groupBy('ym')->pluck('amount', 'ym');

        $months = (clone $invoices)->selectRaw("{$month} AS ym, SUM({$signedTotal}) AS billed, SUM({$openBalance}) AS outstanding")
            ->groupBy('ym')->orderByDesc('ym')->toBase()->get()
            ->map(fn ($row) => [
                'month' => Carbon::createFromFormat('Y-m', $row->ym)->startOfMonth(),
                'billed' => (float) $row->billed,
                'outstanding' => (float) $row->outstanding,
                'received' => (float) ($received[$row->ym] ?? 0),
            ]);

        $late = \App\Support\Sql::daysBetween('invoices.due_date', '?');
        $buckets = ['Not yet due' => 0.0, '1–30 days' => 0.0, '31–60 days' => 0.0, '61–90 days' => 0.0, 'Over 90 days' => 0.0];
        (clone $invoices)->whereIn('status', ['issued', 'part_paid'])
            ->selectRaw("CASE WHEN invoices.due_date IS NULL OR {$late} <= 0 THEN 'Not yet due' WHEN {$late} <= 30 THEN '1–30 days' WHEN {$late} <= 60 THEN '31–60 days'
                WHEN {$late} <= 90 THEN '61–90 days' ELSE 'Over 90 days' END AS bucket, SUM(" . Invoice::signedBalanceSql() . ') AS amount', array_fill(0, 4, $today->toDateString()))
            ->groupBy('bucket')->toBase()->get()
            ->each(function ($row) use (&$buckets) {
                $buckets[$row->bucket] += (float) $row->amount;
            });

        return view('portal.customer.reports.account', [
            'months' => $months, 'buckets' => $buckets,
            'totals' => ['billed' => $months->sum('billed'), 'received' => (float) $received->sum(), 'outstanding' => array_sum($buckets)],
        ]);
    }

    /** @return array{0: string, 1: string} the period asked for, by default the last three months */
    private function period(Request $request): array
    {
        $from = $request->date('from')?->toDateString() ?? now()->subMonths(3)->startOfMonth()->toDateString();
        $to = $request->date('to')?->toDateString() ?? now()->toDateString();

        return $from <= $to ? [$from, $to] : [$to, $from];
    }
}
