<?php

namespace App\Http\Controllers;

use App\Models\ChargeHead;
use App\Models\CostSheet;
use App\Models\Currency;
use App\Models\Job;
use App\Services\CostSheets\CostSheetBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

class CostSheetController extends Controller
{
    public function __construct(private CostSheetBuilder $builder)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('cost_sheets.view');

        $base = \App\Support\JobScope::apply(CostSheet::query(), $request->user());

        $sheets = (clone $base)
            ->with(['job.customer', 'job.tradeLane', 'approver'])
            ->when($request->filled('q'), fn ($q) => $q->whereIn('job_id', \App\Support\Search::jobNoIds($request->input('q'))))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->input('only') === 'loss', fn ($q) => $q->where('grand_total_inr', '<', 0))
            ->latest('id')
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        // Each job's current revision is checked against the job as it stands now: behind if a rebuild would change it.
        $statement = app(\App\Services\Jobs\JobStatement::class);
        $current = CostSheet::whereIn('job_id', $sheets->pluck('job_id'))->groupBy('job_id')->selectRaw('job_id, MAX(revision) AS revision')->pluck('revision', 'job_id');
        $sheets->getCollection()->loadMissing('lines');
        $behind = $sheets->getCollection()
            ->filter(fn (CostSheet $s) => $s->job && (int) ($current[$s->job_id] ?? 0) === (int) $s->revision)
            ->mapWithKeys(fn (CostSheet $s) => [$s->id => $statement->drift($s) !== null])
            ->all();

        // Loss-making current sheets: whether billing them is approved, waiting for Admin, or not yet asked.
        $lossApproval = app(\App\Services\Billing\LossApproval::class);
        $billing = $sheets->getCollection()
            ->filter(fn (CostSheet $s) => $s->job && (float) $s->grand_total_inr < 0 && (int) ($current[$s->job_id] ?? 0) === (int) $s->revision)
            ->mapWithKeys(fn (CostSheet $s) => [$s->id => $lossApproval->state($s->job)])
            ->all();

        return view('cost-sheets.index', [
            'sheets' => $sheets,
            'behind' => $behind,
            'billing' => $billing,
            'checks' => \App\Services\Jobs\JobStatement::snapshot($sheets->pluck('job_id')),
            'canStatement' => $request->user()->can('invoices.view'),
            'stats' => [
                'revenue' => (clone $base)->sum('revenue_total_inr'),
                'cost' => (clone $base)->sum('cost_total_inr'),
                'margin' => (clone $base)->sum('grand_total_inr'),
                'lossMaking' => (clone $base)->where('grand_total_inr', '<', 0)->count(),
            ],
        ]);
    }

    public function show(CostSheet $costSheet): View
    {
        $this->authorize('cost_sheets.view');

        $costSheet->load([
            'job.customer', 'job.consignee', 'job.agent', 'job.coloader', 'job.currency',
            'lines.chargeHead', 'lines.currency', 'approver',
        ]);

        // Only the job's current revision is compared with the job; older revisions are history.
        $statement = app(\App\Services\Jobs\JobStatement::class);
        $isCurrent = $costSheet->job && $costSheet->job->costSheet?->id === $costSheet->id;

        return view('cost-sheets.show', [
            'sheet' => $costSheet,
            'drift' => $isCurrent ? $statement->drift($costSheet) : null,
            'costWaiting' => \App\Services\Jobs\JobStatement::snapshot([$costSheet->job_id])[$costSheet->job_id]['cost_waiting'] ?? 0,
            'chargeHeads' => ChargeHead::where('is_active', true)->orderBy('sort_order')->get(),
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(),
        ]);
    }

    /** Builds or rebuilds the sheet from the quotation, expenses and detention. */
    public function build(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('cost_sheets.create');

        try {
            $sheet = $this->builder->buildFor($job, $request->user()->id);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Built from the invoice screen: straight back to raising the invoice.
        if ($request->input('then') === 'invoice' && $request->user()->can('invoices.create')) {
            return redirect()->route('invoices.create', $job)
                ->with('success', 'Cost sheet built. Its sale lines are now ready to invoice.');
        }

        return redirect()->route('cost-sheets.show', $sheet)
            ->with('success', 'Cost sheet built from the quotation, approved expenses and detention.');
    }

    /** Lines a user adds by hand survive a rebuild. */
    public function addLine(Request $request, CostSheet $costSheet): RedirectResponse
    {
        $this->authorize('cost_sheets.edit');

        if ($costSheet->isLocked()) {
            return back()->with('error', 'This cost sheet is locked.');
        }

        $data = $request->validate([
            'charge_head_id' => ['nullable', 'exists:charge_heads,id'],
            'description' => ['required', 'string', 'max:191'],
            'basis' => ['required', 'string', 'max:30'],
            'quantity' => ['required', 'numeric', 'min:0'],
            'sale_rate' => ['required', 'numeric', 'min:0'],
            'cost_rate' => ['required', 'numeric', 'min:0'],
            'payment_terms' => ['required', 'in:prepaid,collect'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
        ]);

        $rate = (float) ($costSheet->exchange_rate ?: 1);
        $quantity = (float) $data['quantity'];
        $sale = round($quantity * (float) $data['sale_rate'], 4);
        $cost = round($quantity * (float) $data['cost_rate'], 4);

        DB::transaction(function () use ($costSheet, $data, $quantity, $sale, $cost, $rate) {
            $costSheet->lines()->create([
                'charge_head_id' => $data['charge_head_id'] ?? null,
                'description' => $data['description'],
                'basis' => $data['basis'],
                'quantity' => $quantity,
                'currency_id' => $data['currency_id'] ?? null,
                'exchange_rate' => $rate,
                'payment_terms' => $data['payment_terms'],
                'sale_rate' => $data['sale_rate'],
                'sale_amount' => $sale,
                'sale_amount_inr' => round($sale * $rate, 4),
                'cost_rate' => $data['cost_rate'],
                'cost_amount' => $cost,
                'cost_amount_inr' => round($cost * $rate, 4),
                'is_manual' => true,
                'sort_order' => ($costSheet->lines()->max('sort_order') ?? 0) + 1,
            ]);

            $costSheet->load('lines');
            $costSheet->recalculateTotals();
            $costSheet->save();
        });

        return back()->with('success', 'Line added.');
    }

    public function deleteLine(CostSheet $costSheet, int $line): RedirectResponse
    {
        $this->authorize('cost_sheets.edit');

        if ($costSheet->isLocked()) {
            return back()->with('error', 'This cost sheet is locked.');
        }

        $costSheet->lines()->where('id', $line)->delete();
        $costSheet->load('lines');
        $costSheet->recalculateTotals();
        $costSheet->save();

        return back()->with('success', 'Line removed.');
    }

    public function approve(Request $request, CostSheet $costSheet): RedirectResponse
    {
        $this->authorize('cost_sheets.approve');

        $this->builder->approve($costSheet, $request->user()->id, $request->boolean('lock'));

        return back()->with('success', $request->boolean('lock')
            ? 'Cost sheet approved and locked.'
            : 'Cost sheet approved.');
    }

    /**
     * Admin unlocks a locked cost sheet so it can be changed again, with a reason. If the job already has issued tax
     * invoices, Admin must also confirm knowing the sell may then differ from what was billed. Logged on the job.
     */
    public function unlock(Request $request, CostSheet $costSheet): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403, 'Only Admin can unlock a cost sheet.');
        if (! $costSheet->isLocked()) {
            return back()->with('error', 'This cost sheet is not locked.');
        }

        $issued = \App\Models\Invoice::where('job_id', $costSheet->job_id)->where('type', 'tax')->whereNotNull('invoice_no')->where('status', '!=', 'cancelled')->pluck('invoice_no');
        $data = $request->validate(array_filter([
            'reason' => ['required', 'string', 'max:500'],
            'confirm_invoiced' => $issued->isNotEmpty() ? ['accepted'] : null,
        ]), ['confirm_invoiced.accepted' => 'Tick to confirm you know this job is already invoiced.'], ['reason' => 'reason for unlocking']);

        $costSheet->update(['status' => 'approved']);
        \App\Models\JobNote::create(['job_id' => $costSheet->job_id, 'is_internal' => true, 'created_by' => $request->user()->id,
            'body' => "Cost sheet {$costSheet->ref_no} (revision {$costSheet->revision}) unlocked by {$request->user()->name}: {$data['reason']}"
                . ($issued->isNotEmpty() ? '. Already invoiced: ' . $issued->implode(', ') . '.' : '.')]);

        return back()->with('success', 'Cost sheet unlocked: it can be rebuilt and changed again. Lock it again when it is final.'
            . ($issued->isNotEmpty() ? ' It is already invoiced (' . $issued->implode(', ') . '): correct billing with an edit, credit or debit note if the sell changes.' : ''));
    }

    public function revise(Request $request, CostSheet $costSheet): RedirectResponse
    {
        $this->authorize('cost_sheets.edit');

        $revision = $this->builder->revise($costSheet, $request->user()->id);

        return redirect()->route('cost-sheets.show', $revision)
            ->with('success', "Revision {$revision->revision} created; the approved version is kept.");
    }

    /** Profitability roll-ups by customer, lane, mode, month, transporter and billing entity. */
    public function profitability(Request $request): View
    {
        $this->authorize('cost_sheets.view');

        $dimension = $request->input('by', 'customer');

        // Month formatting differs per driver, so it is resolved rather than
        // hard-coded to MySQL's DATE_FORMAT.
        $monthExpression = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', jobs.job_date)",
            'pgsql' => "to_char(jobs.job_date, 'YYYY-MM')",
            'sqlsrv' => "FORMAT(jobs.job_date, 'yyyy-MM')",
            default => "DATE_FORMAT(jobs.job_date, '%Y-%m')",
        };

        $groupExpression = match ($dimension) {
            'lane' => 'trade_lanes.name',
            'mode' => 'jobs.operation_type',
            'month' => $monthExpression,
            // A job with several transporters is counted under the first one assigned to it.
            'transporter' => "COALESCE(transporters.name, 'No transporter assigned')",
            'entity' => 'billing_entities.name',
            default => 'customers.name',
        };

        $rows = CostSheet::query()
            ->join('jobs', 'jobs.id', '=', 'cost_sheets.job_id')
            ->leftJoin('customers', 'customers.id', '=', 'jobs.customer_id')
            ->leftJoin('trade_lanes', 'trade_lanes.id', '=', 'jobs.trade_lane_id')
            ->leftJoin('billing_entities', 'billing_entities.id', '=', 'jobs.billing_entity_id')
            ->leftJoin('vendors AS transporters', 'transporters.id', '=', DB::raw('COALESCE(jobs.transporter_id, (SELECT jv.transporter_id FROM job_vehicles jv WHERE jv.job_id = jobs.id AND jv.transporter_id IS NOT NULL ORDER BY jv.id LIMIT 1))'))
            ->tap(fn ($scoped) => \App\Support\JobScope::apply($scoped, $request->user(), 'cost_sheets.job_id'))
            ->selectRaw("{$groupExpression} AS label,
                COUNT(*) AS jobs_count,
                SUM(cost_sheets.revenue_total_inr) AS revenue,
                SUM(cost_sheets.cost_total_inr) AS cost,
                SUM(cost_sheets.grand_total_inr) AS margin")
            ->groupBy(DB::raw($groupExpression))
            ->orderByDesc('margin')
            ->get();

        return view('cost-sheets.profitability', compact('rows', 'dimension'));
    }
}
