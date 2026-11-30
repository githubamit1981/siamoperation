<?php

namespace App\Http\Controllers;

use App\Models\BillingEntity;
use App\Models\Customer;
use App\Models\DetentionEntry;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /** Reports that are live today, plus the ones still to come. */
    public function index(): View
    {
        $this->authorize('reports.view');

        return view('reports.index', [
            'available' => [
                ['key' => 'transport-record', 'name' => 'Transport Record', 'icon' => 'truck',
                 'description' => "Reproduces the client's live transport sheet: load point, destination, vehicle, dates, LR, cost and profit."],
                ['key' => 'detention-register', 'name' => 'Detention Register', 'icon' => 'hourglass-split',
                 'description' => 'Per-vehicle detention with payable, billable and margin, by clock dates.'],
                ['key' => 'detention-recovery', 'name' => 'Detention Recovery', 'icon' => 'cash-coin',
                 'description' => 'Detention billable, payable and margin by customer, and how much is not yet invoiced.'],
                ['key' => 'cost-variance', 'name' => 'Estimated vs Actual Cost', 'icon' => 'plus-slash-minus',
                 'description' => 'Jobs whose approved cost ran over (or under) what was estimated up front.'],
                ['key' => 'performance', 'name' => 'Transporter Performance', 'icon' => 'speedometer2',
                 'description' => 'Trips, vehicle utilisation, days in transit and detention by transporter or lane.'],
                ['key' => 'dsr', 'name' => 'Daily Status Report (DSR)', 'icon' => 'calendar-check',
                 'description' => 'Customer-facing position of every vehicle against its current milestone.'],
                ['key' => 'jobs-register', 'name' => 'Open / Closed Jobs', 'icon' => 'folder2-open',
                 'description' => 'Job registers matching the client register sheets.'],
                ['key' => 'gst-register', 'name' => 'GST Output Register', 'icon' => 'percent',
                 'description' => 'Every issued invoice with its taxable value and CGST/SGST/IGST split, ready for GSTR-1.'],
                ['key' => 'gstr3b', 'name' => 'GSTR-3B Summary', 'icon' => 'clipboard-data',
                 'description' => 'Outward supplies, input credit and reverse charge for a period, laid out like the return, for your CA.'],
                ['key' => 'profitability', 'route' => 'cost-sheets.profitability', 'name' => 'Profitability', 'icon' => 'graph-up',
                 'description' => 'Revenue, cost and margin by customer, lane, mode, month, transporter or company.'],
                ['key' => 'vendor-ageing', 'route' => 'vendor-bills.ageing', 'name' => 'Vendor Payables Ageing', 'icon' => 'hourglass-bottom',
                 'description' => 'What is owed to transporters and other vendors, by how late it is.'],
                ['key' => 'billing-register', 'name' => 'Billing Register', 'icon' => 'journal-text',
                 'description' => 'Invoices raised, collected and outstanding over a period.'],
                ['key' => 'accounts-export', 'name' => 'Accounts Export (Tally)', 'icon' => 'journal-arrow-up',
                 'description' => 'Sales, purchase, receipt and payment vouchers for a period, as Tally import XML or an Excel check sheet.'],
                ['key' => 'tds-receivable', 'name' => 'TDS Receivable', 'icon' => 'percent',
                 'description' => 'Tax customers deducted at source when paying, by customer: what to claim back and match to Form 26AS.'],
                ['key' => 'milestone-tat', 'name' => 'Milestone TAT & Delays', 'icon' => 'stopwatch',
                 'description' => 'Average days between milestones and how often each step runs late.'],
                ...(request()->user()->can('lr.view') ? [
                    ['key' => 'transporter-payments', 'name' => 'Transporter Payments', 'icon' => 'cash-stack',
                     'description' => 'Every truck\'s freight, advance, TDS and balance, with its sell and margin, and what is owed to each transporter.'],
                ] : []),
            ],
            'planned' => [
                'Scheduled report delivery by email on a timetable (the daily status report already goes out; other reports do not)',
                'Live e-Invoice IRN / QR generation through a GSP',
            ],
        ]);
    }

    /**
     * Column-for-column rebuild of the client's transport record sheet, so the
     * spreadsheet can be retired rather than run alongside.
     */
    public function transportRecord(Request $request): View|StreamedResponse
    {
        $this->authorize('reports.view');

        $rows = $this->transportRecordQuery($request)->paginate(\App\Support\Pager::size(50))->withQueryString();

        if (in_array($request->input('export'), ['csv', 'xlsx'], true)) {
            $this->authorize('reports.export');

            return $this->streamCsv(
                'transport-record-' . now()->format('Y-m-d') . '.csv',
                ['Sr No', 'Job No', 'Load Point', 'Destination', 'Vehicle No', 'Transport',
                 'Reporting Date', 'Loading Date', 'Unloading Date', 'LR No',
                 'Detention Payable', 'Detention Billable', 'Detention Margin'],
                $this->transportRecordQuery($request)->cursor(),
                function (JobVehicle $vehicle, int $index) {
                    $milestones = $vehicle->milestones->keyBy('code');

                    return [
                        $index,
                        $vehicle->job?->job_no,
                        $vehicle->job?->loadingPoint?->name,
                        $vehicle->job?->deliveryPoint?->name,
                        $vehicle->displayVehicleNo(),
                        $vehicle->transporter?->name,
                        // get(): a container or consignment's chain has no "reporting" step.
                        $milestones->get('reporting')?->actual_date?->format('d/m/Y'),
                        $milestones->get('loading')?->actual_date?->format('d/m/Y'),
                        $milestones->get('unloading')?->actual_date?->format('d/m/Y'),
                        $vehicle->lr_no,
                        $vehicle->detention?->payable_total,
                        $vehicle->detention?->billable_total,
                        $vehicle->detention?->detention_margin,
                    ];
                }
            );
        }

        return view('reports.transport-record', [
            'rows' => $rows,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function detentionRegister(Request $request): View
    {
        $this->authorize('reports.view');

        $entries = DetentionEntry::query()
            ->tap(fn ($scoped) => \App\Support\JobScope::apply($scoped, $request->user(), 'job_id'))
            ->with(['job.customer', 'jobVehicle.transporter', 'jobVehicle.vehicleType'])
            ->when($request->filled('customer_id'), fn ($q) => $q->whereHas(
                'job',
                fn ($j) => $j->where('customer_id', $request->input('customer_id'))
            ))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('clock_end_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('clock_end_date', '<=', $request->input('to')))
            ->latest('clock_end_date')
            ->paginate(\App\Support\Pager::size(50))
            ->withQueryString();

        return view('reports.detention-register', [
            'entries' => $entries,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Detention by customer: what is billable, what is owed to transporters, and how much of the
     * billable amount sits on jobs that have not been invoiced yet. Detention is not tied to an invoice
     * line, so "invoiced" here means the job has at least one issued tax invoice.
     */
    public function detentionRecovery(Request $request): View
    {
        $this->authorize('reports.view');

        // Totalled in the database, one row per customer: detention entries run to the hundreds of thousands.
        // "Invoiced" is looked up per entry through the invoices' job index, never by listing every invoice.
        $invoiced = 'EXISTS (SELECT 1 FROM invoices WHERE invoices.job_id = detention_entries.job_id AND invoices.type = \'tax\''
            . " AND invoices.status IN ('issued', 'part_paid', 'paid'))";

        $rows = DetentionEntry::query()
            ->join('jobs', 'jobs.id', '=', 'detention_entries.job_id')
            ->leftJoin('customers', 'customers.id', '=', 'jobs.customer_id')
            ->tap(fn ($scoped) => \App\Support\JobScope::apply($scoped, $request->user(), 'detention_entries.job_id'))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('detention_entries.clock_end_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('detention_entries.clock_end_date', '<=', $request->input('to')))
            ->groupBy('jobs.customer_id', 'customers.name')
            ->selectRaw("customers.name AS customer, COUNT(*) AS vehicles, SUM(detention_entries.total_days) AS days, SUM(detention_entries.billable_total) AS billable,
                SUM(detention_entries.payable_total) AS payable, SUM(detention_entries.detention_margin) AS margin,
                SUM(CASE WHEN {$invoiced} THEN detention_entries.billable_total ELSE 0 END) AS invoiced")
            ->get()
            ->map(fn ($r) => [
                'customer' => $r->customer ?? 'No customer',
                'vehicles' => (int) $r->vehicles,
                'days' => (int) $r->days,
                'billable' => (float) $r->billable,
                'payable' => (float) $r->payable,
                'margin' => (float) $r->margin,
                'invoiced' => (float) $r->invoiced,
                'pending' => (float) $r->billable - (float) $r->invoiced,
            ])
            ->sortByDesc('pending')
            ->values();

        return view('reports.detention-recovery', ['rows' => $rows]);
    }

    /**
     * Estimated against actual cost, job by job: the list to manage estimates from. Shows jobs with an estimate (all,
     * over or under it) or jobs with costs booked and no estimate at all; searchable, with totals and an Excel download.
     */
    public function costVariance(Request $request): View|StreamedResponse
    {
        $this->authorize('reports.view');

        if (in_array($request->input('export'), ['csv', 'xlsx'], true)) {
            $this->authorize('reports.export');

            return $this->streamCsv(
                'estimated-vs-actual-' . now()->format('Y-m-d') . '.csv',
                ['Job No', 'Job date', 'Customer', 'Status', 'Estimated', 'Actual (approved)', 'Waiting approval', 'Variance', 'Variance %', 'Projected variance'],
                $this->costVarianceQuery($request)->cursor(),
                function (Job $job) {
                    $r = $this->costVarianceRow($job);

                    return [$job->job_no, $job->job_date?->format('d/m/Y'), $job->customer?->name, $job->status,
                        $r['estimated'], $r['actual'], $r['waiting'], $r['variance'], $r['percent'], $r['projected_variance']];
                }
            );
        }

        $rows = $this->costVarianceQuery($request)
            ->paginate(\App\Support\Pager::size(50))
            ->withQueryString()
            ->through(fn (Job $job) => ['job' => $job] + $this->costVarianceRow($job));

        // Totals over every matching job, not just this page.
        $totals = \Illuminate\Support\Facades\DB::query()->fromSub($this->costVarianceQuery($request)->reorder(), 't')
            ->selectRaw('COUNT(*) AS jobs, COALESCE(SUM(estimated), 0) AS estimated, COALESCE(SUM(actual), 0) AS actual,
                COALESCE(SUM(waiting), 0) AS waiting, SUM(CASE WHEN estimated > 0 AND actual - estimated > 0.004 THEN 1 ELSE 0 END) AS over_count')
            ->first();

        return view('reports.cost-variance', [
            'rows' => $rows,
            'totals' => $totals,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Each job's estimate, approved cost and waiting cost summed in the database, filtered, sorted and paged there, so
     * the report reads 50 jobs at a time however many there are. Figures follow CostVariance: expenses before tax, in
     * rupees at each entry's rate; "waiting" is booked and not yet approved. The job page shows the same, line by line.
     */
    private function costVarianceQuery(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        $estimates = \Illuminate\Support\Facades\DB::table('job_cost_estimates')->selectRaw('job_id, SUM(amount_inr) AS estimated')->groupBy('job_id');
        $costs = \App\Models\ExpenseEntry::query()
            ->selectRaw("job_id,
                SUM(CASE WHEN status = 'approved' THEN basic_amount * COALESCE(NULLIF(exchange_rate, 0), 1) ELSE 0 END) AS actual,
                SUM(CASE WHEN status IN ('draft', 'submitted') THEN basic_amount * COALESCE(NULLIF(exchange_rate, 0), 1) ELSE 0 END) AS waiting")
            ->groupBy('job_id');
        $estimated = 'COALESCE(est.estimated, 0)';
        $variance = "(COALESCE(cost.actual, 0) - {$estimated})";

        return Job::query()
            ->tap(fn ($scoped) => \App\Support\JobScope::apply($scoped, $request->user(), 'jobs.id'))
            ->leftJoinSub($estimates, 'est', 'est.job_id', '=', 'jobs.id')
            ->leftJoinSub($costs, 'cost', 'cost.job_id', '=', 'jobs.id')
            ->tap(function ($q) use ($request, $variance) {
                match ($request->input('only')) {
                    'over' => $q->whereNotNull('est.job_id')->whereRaw("{$variance} > 0.004"),
                    'under' => $q->whereNotNull('est.job_id')->whereRaw("{$variance} <= 0.004"),
                    'none' => $q->whereNull('est.job_id')->whereRaw('COALESCE(cost.actual, 0) + COALESCE(cost.waiting, 0) > 0'),
                    default => $q->whereNotNull('est.job_id'),
                };
            })
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->whereIn('jobs.id', \App\Support\Search::jobNoIds($request->input('q')))
                ->orWhereIn('jobs.customer_id', \App\Support\Search::customerIds($request->input('q')))))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('jobs.customer_id', $request->input('customer_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('jobs.job_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('jobs.job_date', '<=', $request->input('to')))
            ->select('jobs.*')
            ->selectRaw("{$estimated} AS estimated, COALESCE(cost.actual, 0) AS actual, COALESCE(cost.waiting, 0) AS waiting, {$variance} AS variance")
            ->with('customer:id,name')
            ->orderByDesc('variance')->orderByDesc('jobs.job_date');
    }

    /** @return array{estimated: float, actual: float, waiting: float, variance: float, percent: ?float, projected_variance: float} */
    private function costVarianceRow(Job $job): array
    {
        $estimated = round((float) $job->estimated, 2);
        $actual = round((float) $job->actual, 2);
        $waiting = round((float) $job->waiting, 2);

        return ['estimated' => $estimated, 'actual' => $actual, 'waiting' => $waiting, 'variance' => round($actual - $estimated, 2),
            'percent' => $estimated > 0 ? round(($actual - $estimated) / $estimated * 100, 1) : null,
            'projected_variance' => round($actual + $waiting - $estimated, 2)];
    }

    /** Per-vehicle position against the milestone chain, for the customer. */
    public function dsr(Request $request): View
    {
        $this->authorize('reports.view');

        $vehicles = JobVehicle::query()
            ->tap(fn ($scoped) => \App\Support\JobScope::apply($scoped, $request->user(), 'job_id'))
            ->with(['job.customer', 'job.project', 'job.loadingPoint', 'job.deliveryPoint', 'milestones', 'detention'])
            ->when($request->filled('customer_id'), fn ($q) => $q->whereHas(
                'job',
                fn ($j) => $j->where('customer_id', $request->input('customer_id'))
            ))
            ->whereIn('status', $request->boolean('include_delivered') ? [...JobVehicle::MOVING_STATUSES, 'delivered'] : JobVehicle::MOVING_STATUSES)
            ->paginate(\App\Support\Pager::size(50))
            ->withQueryString();

        return view('reports.dsr', [
            'vehicles' => $vehicles,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function openJobs(Request $request): View
    {
        $this->authorize('reports.view');

        $closed = $request->input('register') === 'closed';

        $jobs = Job::query()
            ->visibleTo($request->user())
            ->with(['customer', 'tradeLane', 'vehicles'])
            ->when($closed, fn ($q) => $q->whereIn('status', ['closed', 'cancelled']), fn ($q) => $q->open())
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->input('customer_id')))
            ->when($request->filled('trade_lane_id'), fn ($q) => $q->where('trade_lane_id', $request->input('trade_lane_id')))
            ->when($request->filled('mode'), fn ($q) => $q->where('operation_type', $request->input('mode')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('job_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('job_date', '<=', $request->input('to')))
            ->latest('job_date')
            ->paginate(\App\Support\Pager::size(50))
            ->withQueryString();

        return view('reports.jobs-register', [
            'jobs' => $jobs,
            'closed' => $closed,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'lanes' => \App\Models\TradeLane::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * GST output register: the taxable value and tax split of every issued
     * invoice in the period, which is what feeds a GSTR-1 return.
     */
    public function gstRegister(Request $request): View|StreamedResponse
    {
        $this->authorize('reports.view');

        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());

        // The same filter is applied twice: once for the listing and once for
        // the period totals. The totals query carries no ordering, because
        // MySQL rejects ordered columns alongside aggregates with no GROUP BY.
        // A reimbursement bill is outside GST, so it is not in the GST register.
        $filter = fn ($q) => $q
            ->whereIn('status', ['issued', 'part_paid', 'paid'])
            ->underGst()
            ->whereBetween('invoice_date', [$from, $to])
            ->when(
                $request->filled('billing_entity_id'),
                fn ($inner) => $inner->where('billing_entity_id', $request->input('billing_entity_id'))
            );

        $query = $filter(Invoice::query())
            ->with(['customer.state', 'billingEntity', 'job'])
            ->orderBy('invoice_date')
            ->orderBy('invoice_no');

        if (in_array($request->input('export'), ['csv', 'xlsx'], true)) {
            $this->authorize('reports.export');

            return $this->streamCsv(
                "gst-register-{$from}-to-{$to}.csv",
                ['Invoice No', 'Date', 'Customer', 'Customer GSTIN', 'Place of Supply', 'Type',
                 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Invoice Total'],
                $query->cursor(),
                fn (Invoice $invoice) => [
                    $invoice->invoice_no,
                    $invoice->invoice_date?->format('d/m/Y'),
                    $invoice->customer?->name,
                    $invoice->customer?->gstin,
                    $invoice->place_of_supply,
                    $invoice->is_zero_rated ? 'Zero-rated export' : ($invoice->type === 'credit_note' ? 'Credit note' : 'Taxable'),
                    $invoice->signed('basic_total'),
                    $invoice->signed('cgst_total'),
                    $invoice->signed('sgst_total'),
                    $invoice->signed('igst_total'),
                    $invoice->signed('grand_total'),
                ]
            );
        }

        $invoices = $query->paginate(\App\Support\Pager::size(50))->withQueryString();

        // Totals span the whole period, not just the page on screen.
        $totals = $filter(Invoice::query())->selectRaw(
            "COALESCE(SUM(CASE WHEN type = 'credit_note' THEN -basic_total ELSE basic_total END),0) AS taxable,
             COALESCE(SUM(CASE WHEN type = 'credit_note' THEN -cgst_total ELSE cgst_total END),0) AS cgst,
             COALESCE(SUM(CASE WHEN type = 'credit_note' THEN -sgst_total ELSE sgst_total END),0) AS sgst,
             COALESCE(SUM(CASE WHEN type = 'credit_note' THEN -igst_total ELSE igst_total END),0) AS igst,
             COALESCE(SUM(CASE WHEN type = 'credit_note' THEN -grand_total ELSE grand_total END),0) AS total"
        )->first();

        return view('reports.gst-register', [
            'invoices' => $invoices,
            'totals' => $totals,
            'entities' => BillingEntity::where('is_active', true)->orderBy('name')->get(),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** A working summary laid out like GSTR-3B. It summarises the books; a CA still prepares and files the return. */
    public function gstr3b(Request $request): View|StreamedResponse
    {
        $this->authorize('reports.view');

        $from = $request->input('from', now()->subMonthNoOverflow()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->subMonthNoOverflow()->endOfMonth()->toDateString());
        $entityId = $request->filled('billing_entity_id') ? (int) $request->input('billing_entity_id') : null;

        $summary = app(\App\Services\Billing\Gstr3bSummary::class)->build($from, $to, $entityId);

        // CSV or Excel: streamCsv writes whichever the button asked for.
        if (in_array($request->input('export'), ['csv', 'xlsx'], true)) {
            $this->authorize('reports.export');

            $lines = collect($summary['outward'])->map(fn ($r) => [$r['label'], $r['taxable'], $r['igst'], $r['cgst'], $r['sgst']])->values()
                ->push(['4(A) Input tax credit available (approved expenses with tax)', '', $summary['itc']['igst'], $summary['itc']['cgst'], $summary['itc']['sgst']])
                ->push(['3.1(d) Inward supplies on reverse charge (taxable value, tax)', $summary['rcm_inward']['taxable'], $summary['rcm_inward']['tax'], '', ''])
                ->push(['Indicative net output tax after credit (ordinary supplies only)', '', $summary['liability']['igst'], $summary['liability']['cgst'], $summary['liability']['sgst']]);

            return $this->streamCsv("gstr3b-summary-{$from}-to-{$to}.csv", ['Table', 'Taxable value', 'IGST', 'CGST', 'SGST'], $lines, fn ($row) => $row);
        }

        return view('reports.gstr3b', [
            'summary' => $summary,
            'entities' => BillingEntity::where('is_active', true)->orderBy('name')->get(),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * How each transporter (or lane) performs: trips, vehicles used, days from first milestone to unloading, and detention.
     * Utilisation is trips per distinct vehicle registration in the period.
     */
    public function performance(Request $request): View|StreamedResponse
    {
        $this->authorize('reports.view');

        $group = $request->input('group') === 'lane' ? 'lane' : 'transporter';
        $from = $request->input('from', now()->subMonths(3)->startOfMonth()->toDateString());
        $to = $request->input('to', now()->toDateString());
        $scoped = $request->user()->isOperationScoped() ? Job::query()->visibleTo($request->user())->select('id') : null;
        $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
        $days = $driver === 'sqlite' ? 'julianday(unl) - julianday(first_on)' : 'DATEDIFF(unl, first_on)';
        $milestone = fn (string $fn, bool $unloadingOnly) => "(select {$fn}(m.actual_date) from job_milestones m where m.job_vehicle_id = v.id and m.actual_date is not null" . ($unloadingOnly ? " and m.code = 'unloading'" : '') . ')';

        // Everything is worked out in the database: a period can hold a hundred thousand trips, far too many to load.
        $inner = \Illuminate\Support\Facades\DB::table('job_vehicles as v')
            ->join('jobs as j', 'j.id', '=', 'v.job_id')
            ->leftJoin('trade_lanes as tl', 'tl.id', '=', 'j.trade_lane_id')
            ->leftJoin('vendors as t', 't.id', '=', 'v.transporter_id')
            ->leftJoin('detention_entries as d', 'd.job_vehicle_id', '=', 'v.id')
            ->whereNull('v.deleted_at')->whereNull('j.deleted_at')->where('v.status', '!=', 'cancelled')
            ->whereBetween('j.job_date', [$from, $to])
            ->when($scoped, fn ($q) => $q->whereIn('v.job_id', $scoped))
            ->selectRaw(
                ($group === 'lane' ? "COALESCE(tl.name, 'No lane')" : "COALESCE(t.name, 'No transporter assigned')") . ' AS label, '
                . 'v.vehicle_no, v.status, d.total_days, d.payable_total, '
                . $milestone('max', true) . ' AS unl, ' . $milestone('min', false) . ' AS first_on'
            );

        $rows = \Illuminate\Support\Facades\DB::query()->fromSub($inner, 'x')
            ->selectRaw(
                'label, COUNT(*) AS trips, COUNT(DISTINCT vehicle_no) AS vehicles, '
                . "SUM(CASE WHEN status = 'delivered' OR unl IS NOT NULL THEN 1 ELSE 0 END) AS delivered, "
                . "AVG(CASE WHEN unl IS NOT NULL AND first_on IS NOT NULL THEN {$days} END) AS avg_transit, "
                . 'AVG(total_days) AS avg_detention_days, COALESCE(SUM(payable_total), 0) AS detention_payable'
            )
            ->groupBy('label')->orderByDesc('trips')->limit(500)->get()
            ->map(fn ($r) => [
                'name' => $r->label,
                'trips' => (int) $r->trips,
                'vehicles' => (int) $r->vehicles,
                'utilisation' => $r->vehicles > 0 ? round($r->trips / $r->vehicles, 1) : null,
                'delivered' => (int) $r->delivered,
                'avg_transit' => $r->avg_transit !== null ? round((float) $r->avg_transit, 1) : null,
                'avg_detention_days' => $r->avg_detention_days !== null ? round((float) $r->avg_detention_days, 1) : null,
                'detention_payable' => (float) $r->detention_payable,
            ])->values();

        if (in_array($request->input('export'), ['csv', 'xlsx'], true)) {
            $this->authorize('reports.export');

            return $this->streamCsv(
                "performance-by-{$group}-{$from}-to-{$to}.csv",
                [ucfirst($group), 'Trips', 'Distinct vehicles', 'Trips per vehicle', 'Delivered', 'Avg transit days', 'Avg detention days', 'Detention payable'],
                $rows,
                fn ($r) => [$r['name'], $r['trips'], $r['vehicles'], $r['utilisation'], $r['delivered'], $r['avg_transit'], $r['avg_detention_days'], $r['detention_payable']]
            );
        }

        return view('reports.performance', compact('rows', 'group', 'from', 'to'));
    }

    /** Invoices raised, collected and still outstanding over a period. */
    public function billingRegister(Request $request): View
    {
        $this->authorize('reports.view');

        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());

        $invoices = Invoice::query()
            ->where('type', '!=', 'proforma')
            ->whereBetween('invoice_date', [$from, $to])
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->input('customer_id')))
            ->with(['customer', 'job', 'billingEntity'])
            ->orderBy('invoice_date')
            ->paginate(\App\Support\Pager::size(50))
            ->withQueryString();

        return view('reports.billing-register', [
            'invoices' => $invoices,
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * The period's vouchers for the accounts package, previewed here and downloaded as Tally XML or Excel. It needs the right to
     * see both sales and purchases, because it carries both.
     */
    public function accountsExport(Request $request, \App\Services\Accounts\AccountsExport $export): View|StreamedResponse|\Illuminate\Http\Response
    {
        $this->authorize('reports.view');
        $this->authorize('invoices.view');
        $this->authorize('vendor_bills.view');

        $from = $request->input('from', now()->startOfMonth()->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());
        $kinds = array_values(array_intersect((array) $request->input('kinds', ['sales', 'purchases', 'receipts', 'payments']), ['sales', 'purchases', 'receipts', 'payments']));
        $vouchers = $export->vouchers($from, $to, $kinds);

        if ($request->filled('export')) {
            $this->authorize('reports.export');
        }

        if ($request->input('export') === 'xml') {
            return response($export->tallyXml($vouchers), 200, [
                'Content-Type' => 'application/xml; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="tally-vouchers-' . $from . '-to-' . $to . '.xml"',
            ]);
        }

        if ($request->filled('export')) {
            return $this->streamCsv('accounts-export-' . $from . '-to-' . $to, ['Date', 'Voucher type', 'Number', 'Party', 'Ledger', 'Debit', 'Credit', 'Narration'], $export->rows($vouchers), fn ($row) => $row);
        }

        return view('reports.accounts-export', [
            'vouchers' => $vouchers, 'from' => $from, 'to' => $to, 'kinds' => $kinds,
            'counts' => $vouchers->groupBy('type')->map->count(),
        ]);
    }

    /**
     * Tax that customers deducted at source when they paid, by customer. It settled part of an invoice but was never
     * money received, so it is owed to the company by the tax department until claimed: this is the list to match to Form 26AS.
     */
    public function tdsReceivable(Request $request): View|StreamedResponse
    {
        $this->authorize('reports.view');

        $from = $request->input('from', now()->startOfMonth()->subMonths(2)->toDateString());
        $to = $request->input('to', now()->endOfMonth()->toDateString());

        $rows = \App\Models\ReceiptAllocation::query()
            ->where('tds_amount', '>', 0)
            ->whereHas('receipt', fn ($q) => $q->whereBetween('receipt_date', [$from, $to])
                ->when($request->filled('customer_id'), fn ($w) => $w->where('customer_id', $request->input('customer_id'))))
            ->with(['receipt.customer', 'invoice'])
            ->get()
            ->sortBy(fn ($a) => $a->receipt->receipt_date->format('Y-m-d') . $a->receipt_id)
            ->values();

        if ($request->filled('export')) {
            $this->authorize('reports.export');

            return $this->streamCsv('tds-receivable-' . $from . '-to-' . $to, ['Receipt date', 'Receipt no', 'Customer', 'Customer PAN', 'Invoice', 'Invoice total', 'TDS deducted'], $rows, fn ($a) => [
                $a->receipt->receipt_date->format('Y-m-d'), $a->receipt->receipt_no, $a->receipt->customer?->name, $a->receipt->customer?->pan, $a->invoice?->invoice_no,
                (float) $a->invoice?->grand_total_inr, (float) $a->tds_amount,
            ]);
        }

        return view('reports.tds-receivable', [
            'rows' => $rows,
            'byCustomer' => $rows->groupBy(fn ($a) => $a->receipt->customer_id)->map(fn ($group) => [
                'name' => $group->first()->receipt->customer?->name ?? '-', 'pan' => $group->first()->receipt->customer?->pan, 'count' => $group->count(), 'total' => $group->sum(fn ($a) => (float) $a->tds_amount),
            ])->sortByDesc('total')->values(),
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * What is owed to transporters, truck by truck, with each truck's sell and margin, and totals per transporter. The
     * figures are the ones entered on each truck's Cost and Sell page (the sell falls back to the quoted rate).
     */
    public function transporterPayments(Request $request, \App\Services\Reports\TransporterPayments $report): View|StreamedResponse
    {
        $this->authorize('reports.view');
        $this->authorize('lr.view');

        $rows = $report->rows($request, $request->user());
        [$from, $to] = $report->period($request);

        if (in_array($request->input('export'), ['csv', 'xlsx'], true)) {
            $this->authorize('reports.export');

            return $this->streamCsv("transporter-payments-{$from}-to-{$to}.csv",
                ['LR date', 'LR no', 'Job no', 'Customer', 'Vehicle', 'Transporter', 'Weight (MT)', 'Freight', 'LR charges', 'Advance paid', 'TDS', 'Debit',
                 'Balance payable', 'Balance paid on', 'Vendor bill no', 'Sell', 'Sell from', 'Margin', 'Expense'],
                $rows, fn (array $r) => [
                    $r['lr']->lr_date?->format('Y-m-d'), $r['lr']->lr_no, $r['job']?->job_no, $r['customer'], $r['lr']->vehicle_no, $r['transporter'], $r['weight_mt'],
                    $r['freight'], $r['charges'], $r['advance'], $r['tds'], $r['debit'], $r['balance'], $r['balance_paid_on']?->format('Y-m-d'), $r['vendor_bill_no'],
                    $r['sell'], $r['sell_source'], $r['margin'], $r['expense'],
                ]);
        }

        $page = max(1, $request->integer('page', 1));
        $perPage = \App\Support\Pager::size(50);

        return view('reports.transporter-payments', [
            'rows' => new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
                ['path' => $request->url(), 'query' => $request->query()]),
            'all' => $rows,
            'byTransporter' => $report->byTransporter($rows),
            'transporters' => \App\Models\Vendor::transporters()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * How long each leg of the chain actually takes, and how often it runs
     * late against the planned date.
     */
    public function milestoneTat(Request $request): View
    {
        $this->authorize('reports.view');

        // Read from the monthly totals that siam:build-milestone-stats prepares each night (milestones run to the tens of
        // millions; adding up a quarter of them live takes minutes). The period is whole months, by default the last six.
        $month = fn (?string $value) => $value && preg_match('/^\d{4}-\d{2}$/', $value) ? $value : null;
        $from = $month($request->input('from')) ?? now()->subMonths(5)->format('Y-m');
        $to = $month($request->input('to')) ?? now()->format('Y-m');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $user = $request->user();
        $stats = \Illuminate\Support\Facades\DB::table('milestone_stats')->whereBetween('ym', [$from, $to])
            ->when($user->isOperationScoped(), fn ($q) => $q->whereIn('operation_type', $user->allowedOperationTypes()));

        $rows = (clone $stats)->where('kind', 'leg')->groupBy('from_name', 'name')
            ->selectRaw('from_name, name, SUM(samples) AS samples, SUM(total_days) AS total_days, MIN(min_days) AS fastest, MAX(max_days) AS slowest')
            ->get()
            ->map(fn ($r) => [
                'leg' => $r->from_name . ' → ' . $r->name,
                'samples' => (int) $r->samples,
                'average' => $r->samples > 0 ? round($r->total_days / $r->samples, 1) : 0.0,
                'fastest' => (int) $r->fastest,
                'slowest' => (int) $r->slowest,
            ])->sortByDesc('average')->values();

        $delays = (clone $stats)->where('kind', 'step')->groupBy('name')
            ->selectRaw('name, SUM(samples) AS total, SUM(late) AS late, SUM(late_days) AS late_days')
            ->get()
            ->map(fn ($r) => [
                'name' => $r->name,
                'total' => (int) $r->total,
                'late' => (int) $r->late,
                'late_percent' => $r->total > 0 ? round($r->late / $r->total * 100, 1) : 0,
                'avg_delay' => $r->late > 0 ? round($r->late_days / $r->late, 1) : 0,
            ])
            ->sortByDesc('late_percent')
            ->values();

        $builtAt = \Illuminate\Support\Facades\DB::table('milestone_stats')->max('built_at');

        return view('reports.milestone-tat', compact('rows', 'delays', 'from', 'to', 'builtAt'));
    }

    // ------------------------------------------------------------------ helpers

    private function transportRecordQuery(Request $request)
    {

        return JobVehicle::query()
            ->tap(fn ($scoped) => \App\Support\JobScope::apply($scoped, $request->user(), 'job_id'))
            ->with(['job.customer', 'job.loadingPoint', 'job.deliveryPoint', 'transporter', 'milestones', 'detention'])
            ->when($request->filled('customer_id'), fn ($q) => $q->whereHas(
                'job',
                fn ($j) => $j->where('customer_id', $request->input('customer_id'))
            ))
            ->when($request->filled('from'), fn ($q) => $q->whereHas(
                'job',
                fn ($j) => $j->where('job_date', '>=', $request->input('from'))
            ))
            ->when($request->filled('to'), fn ($q) => $q->whereHas(
                'job',
                fn ($j) => $j->where('job_date', '<=', $request->input('to'))
            ))
            ->orderBy('job_id')
            ->orderBy('id');
    }

    /** Streams the rows as CSV, or as an Excel workbook when the request asks for `export=xlsx`. */
    private function streamCsv(string $filename, array $headers, iterable $rows, callable $mapper): StreamedResponse
    {
        if (request()->input('export') === 'xlsx') {
            return response()->streamDownload(function () use ($headers, $rows, $mapper) {
                $writer = new \OpenSpout\Writer\XLSX\Writer();
                $writer->openToFile('php://output');
                $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues($headers));

                $index = 1;

                foreach ($rows as $row) {
                    $writer->addRow(\OpenSpout\Common\Entity\Row::fromValues(array_map(
                        fn ($v) => is_object($v) && method_exists($v, '__toString') ? (string) $v : $v,
                        $mapper($row, $index++)
                    )));
                }

                $writer->close();
            }, preg_replace('/\.csv$/', '.xlsx', $filename), ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->streamDownload(function () use ($headers, $rows, $mapper) {
            $handle = fopen('php://output', 'w');
            // UTF-8 byte-order mark: without it Excel reads the file in the Windows code page and garbles non-English names.
            fwrite($handle, '﻿');
            fputcsv($handle, $headers);

            $index = 1;

            foreach ($rows as $row) {
                fputcsv($handle, $mapper($row, $index++));
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
