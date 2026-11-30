<?php

namespace App\Support;

use App\Http\Controllers\AlertController;
use App\Models\CostSheet;
use App\Models\DetentionEntry;
use App\Models\Driver;
use App\Models\FinancialYear;
use App\Models\Invoice;
use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobStatusHistory;
use App\Models\JobVehicle;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VendorBill;
use Database\Seeders\SampleActivitySeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Everything the dashboard shows, worked out for one user. Each block answers a question somebody actually asks in the
 * morning (what is stuck, who owes us, what is due out, which quotes are about to lapse), returns nothing unless the user
 * holds the right to see it, and stays inside the operation modes an operation user may see. All figures are aggregated in
 * SQL, so the page costs the same with a hundred jobs or a hundred thousand.
 */
class DashboardData
{
    /** Job statuses in the order work moves through them; the pipeline strip follows this. */
    public const PIPELINE = ['confirmed', 'in_transit', 'under_clearance', 'delivered', 'docs_pending', 'billing_pending', 'billed'];

    /** Jobs whose work is finished, which is when their cost sheet says something true about margin. */
    public const COMPLETED = ['delivered', 'docs_pending', 'billing_pending', 'billed', 'closed'];

    private ?Builder $visibleJobIds;

    /**
     * The tiles, charts and totals of the dashboard. They add up whole tables, which on millions of rows takes seconds, so
     * with the scheduler running a page shows what siam:refresh-action-queues worked out within the last minute or so;
     * without it they are worked out here, now.
     */
    public static function summary(User $user): array
    {
        $key = 'dashboard.v4.' . $user->id;
        $cached = \Illuminate\Support\Facades\Cache::get($key);

        if (is_array($cached) && isset($cached['at'], $cached['data']) && ActionQueue::schedulerRunning() && now()->timestamp - $cached['at'] < 3600) {
            return $cached['data'];
        }

        return self::refreshSummary($user);
    }

    public static function refreshSummary(User $user): array
    {
        $data = new self($user);
        $summary = [
            'tiles' => $data->tiles(),
            'pipeline' => $data->pipeline(),
            'cash' => $data->cash(),
            'quotations' => $data->quotations(),
            'stuckVehicles' => $data->stuckVehicles(),
            'paperwork' => $data->expiringPaperwork(),
            'borderPositions' => $data->fleetPosition(),
            'monthly' => $data->monthly(),
            'growth' => $data->growth(),
            'money' => $data->money(),
            'laneMix' => $data->laneMix(),
            'jobsByMode' => $data->jobsByMode(),
            'byType' => $data->byType(),
            'updatedAt' => now()->timestamp,
        ];
        \Illuminate\Support\Facades\Cache::put('dashboard.v4.' . $user->id, ['at' => now()->timestamp, 'data' => $summary], 3600);

        return $summary;
    }

    public function __construct(private readonly User $user)
    {
        // No restriction to apply for Admin and Finance.
        $this->visibleJobIds = $user->isOperationScoped() ? Job::query()->visibleTo($user)->select('id') : null;
    }

    private function can(string $permission): bool
    {
        return $this->user->hasPermission($permission);
    }

    private function jobs(): Builder
    {
        return Job::query()->visibleTo($this->user);
    }

    private function inScope(Builder $query, string $column = 'job_id'): Builder
    {
        return $query->when($this->visibleJobIds, fn ($q) => $q->whereIn($column, $this->visibleJobIds));
    }

    // ------------------------------------------------------------------------------------------------ headline

    /** Two rows of headline tiles, each only holding what the user may see: operations, then finance. */
    public function tiles(): array
    {
        $ops = [];
        $finance = [];

        if ($this->can('jobs.view')) {
            $open = $this->jobs()->open()->count();
            $month = $this->jobs()->whereBetween('job_date', [now()->startOfMonth(), now()->endOfMonth()])->count();
            $ops[] = ['label' => 'Open jobs', 'value' => number_format($open), 'meta' => $month . ' booked this month', 'icon' => 'briefcase', 'tone' => 'blue', 'href' => route('jobs.index')];
        }

        if ($this->can('vehicles.view')) {
            $onRoad = $this->inScope(JobVehicle::query())->whereIn('status', ['placed', 'loaded', 'in_transit', 'at_border'])->count();
            $stuck = $this->inScope(JobVehicle::query())->stuckFor(3)->count();
            $ops[] = ['label' => 'Vehicles on the road', 'value' => number_format($onRoad), 'meta' => $stuck ? $stuck . ' stuck 3+ days' : 'None held up', 'icon' => 'truck', 'tone' => $stuck ? 'amber' : 'green', 'href' => route('vehicles.board')];
        }

        if ($this->can('detention.view')) {
            $entries = fn () => $this->inScope(DetentionEntry::query());
            $ops[] = ['label' => 'Detention exposure', 'value' => '₹ ' . Format::compactMoney($entries()->sum('billable_total')), 'meta' => '₹ ' . Format::compactMoney($entries()->sum('detention_margin')) . ' margin', 'icon' => 'hourglass-split', 'tone' => 'red', 'href' => route('detention.index')];
        }

        if ($this->can('jobs.view')) {
            $waiting = $this->jobs()->where('status', 'billing_pending')->count();
            $delivered = $this->jobs()->whereIn('status', ['delivered', 'docs_pending'])->count();
            $ops[] = ['label' => 'Ready to bill', 'value' => number_format($waiting), 'meta' => $delivered . ' delivered, still collecting papers', 'icon' => 'file-earmark-ruled', 'tone' => 'green', 'href' => route('jobs.index', ['status' => 'billing_pending'])];
        }

        // The money figures (billed, owed, payable, margin) are for Admin only.
        if ($this->user->isAdmin()) {
            $finance = $this->financeTiles();
        }

        return ['operations' => $ops, 'finance' => $finance];
    }

    /** Admin and Finance see the cash section (receivables by age, who to chase, payables); Operation does not. */
    private function seesCash(): bool
    {
        return $this->user->isAdmin() || $this->user->role?->slug === \App\Models\Role::FINANCE;
    }

    private function financeTiles(): array
    {
        $finance = [];

        if ($this->can('invoices.view')) {
            $billed = fn (string $from) => (float) Invoice::query()->whereIn('status', ['issued', 'part_paid', 'paid'])->where('type', '!=', 'proforma')
                ->where('invoice_date', '>=', $from)
                ->selectRaw("COALESCE(SUM(CASE WHEN type = 'credit_note' THEN -grand_total_inr ELSE grand_total_inr END), 0) AS total")->value('total');
            $finance[] = ['label' => 'Billed this year', 'value' => '₹ ' . Format::compactMoney($billed($this->yearStart())), 'meta' => '₹ ' . Format::compactMoney($billed(now()->startOfMonth()->toDateString())) . ' this month, ₹ ' . Format::compactMoney($this->collectedThisMonth()) . ' collected', 'icon' => 'receipt', 'tone' => 'blue', 'href' => route('invoices.index')];

            $owed = (float) Invoice::receivable()->selectRaw('COALESCE(SUM(' . Invoice::signedBalanceSql() . '), 0) AS total')->value('total');
            $late = $this->overdueReceivables();
            $finance[] = ['label' => 'Receivables outstanding', 'value' => '₹ ' . Format::compactMoney($owed), 'meta' => $late['count'] ? '₹ ' . Format::compactMoney($late['amount']) . ' overdue on ' . $late['count'] . ' invoice' . ($late['count'] === 1 ? '' : 's') : 'Nothing overdue', 'icon' => 'arrow-down-left-circle', 'tone' => $late['count'] ? 'red' : 'green', 'href' => route('invoices.ageing')];
        }

        if ($this->can('vendor_bills.view')) {
            $payable = $this->payables();
            $finance[] = ['label' => 'Payables due', 'value' => '₹ ' . Format::compactMoney($payable['total']), 'meta' => $payable['overdue_count'] ? '₹ ' . Format::compactMoney($payable['overdue']) . ' already past due' : 'Nothing past due', 'icon' => 'arrow-up-right-circle', 'tone' => $payable['overdue_count'] ? 'amber' : 'green', 'href' => route('vendor-bills.ageing')];
        }

        if ($this->can('cost_sheets.view')) {
            $row = $this->completedSheets()->where('jobs.job_date', '>=', $this->yearStart())
                ->selectRaw('COALESCE(SUM(cost_sheets.revenue_total_inr), 0) AS revenue, COALESCE(SUM(cost_sheets.grand_total_inr), 0) AS margin')->first();
            $revenue = (float) ($row->revenue ?? 0);
            $margin = (float) ($row->margin ?? 0);
            $finance[] = ['label' => 'Margin this year', 'value' => '₹ ' . Format::compactMoney($margin), 'meta' => $revenue > 0 ? round($margin / $revenue * 100, 1) . '% on ₹ ' . Format::compactMoney($revenue) . ' (finished jobs)' : 'No finished jobs with a cost sheet', 'icon' => 'graph-up-arrow', 'tone' => $margin < 0 ? 'red' : 'green', 'href' => route('cost-sheets.profitability')];
        }

        return $finance;
    }

    /** How many jobs sit at each stage, so a backlog shows as a fat step in the strip. */
    public function pipeline(): array
    {
        if (! $this->can('jobs.view')) {
            return [];
        }

        $counts = $this->jobs()->whereIn('status', self::PIPELINE)->select('status', DB::raw('COUNT(*) AS n'))->groupBy('status')->pluck('n', 'status');

        return collect(self::PIPELINE)->map(fn ($status) => [
            'key' => $status,
            'label' => Job::STATUSES[$status],
            'count' => (int) ($counts[$status] ?? 0),
            'tone' => Format::statusTone($status),
            'href' => route('jobs.index', ['status' => $status]),
        ])->all();
    }

    // ------------------------------------------------------------------------------------------------ money

    /** First day of the current financial year, or of the calendar year when none is marked current. */
    private function yearStart(): string
    {
        return (string) (FinancialYear::query()->where('is_current', true)->value('starts_on') ?? now()->startOfYear()->toDateString());
    }

    private function collectedThisMonth(): float
    {
        return (float) Receipt::query()->whereBetween('receipt_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->selectRaw('COALESCE(SUM(amount * exchange_rate), 0) AS total')->value('total');
    }

    /** @return array{amount: float, count: int} */
    private function overdueReceivables(): array
    {
        $row = Invoice::receivable()->where('type', '!=', 'credit_note')->whereNotNull('due_date')->whereDate('due_date', '<', now()->toDateString())
            ->whereColumn('paid_amount', '<', 'grand_total_inr')
            ->selectRaw('COALESCE(SUM(grand_total_inr - paid_amount), 0) AS amount, COUNT(*) AS n')->first();

        return ['amount' => (float) $row->amount, 'count' => (int) $row->n];
    }

    /** @return array{total: float, overdue: float, overdue_count: int, soon: float, soon_count: int} */
    private function payables(): array
    {
        $open = fn () => VendorBill::query()->whereIn('status', ['approved', 'part_paid']);
        $balance = 'COALESCE(SUM(payable_amount - paid_amount), 0)';
        $today = now()->toDateString();

        $overdue = $open()->whereNotNull('due_date')->whereDate('due_date', '<', $today)->selectRaw("{$balance} AS amount, COUNT(*) AS n")->first();
        $soon = $open()->whereBetween('due_date', [$today, now()->addDays(7)->toDateString()])->selectRaw("{$balance} AS amount, COUNT(*) AS n")->first();

        return [
            'total' => (float) $open()->selectRaw("{$balance} AS total")->value('total'),
            'overdue' => (float) $overdue->amount, 'overdue_count' => (int) $overdue->n,
            'soon' => (float) $soon->amount, 'soon_count' => (int) $soon->n,
        ];
    }

    /**
     * Who owes us, who is late, and what is due out. Null when the user can see neither invoices nor vendor bills.
     *
     * @return array<string, mixed>|null
     */
    public function cash(): ?array
    {
        $receivable = $this->can('invoices.view');
        $payable = $this->can('vendor_bills.view');

        if (! $this->seesCash() || (! $receivable && ! $payable)) {
            return null;
        }

        $data = ['receivable' => $receivable, 'payable' => $payable, 'ageing' => null, 'overdue_customers' => collect(), 'recent_receipts' => collect(), 'bills' => collect(), 'due_soon' => null];

        if ($receivable) {
            // Summed in the database (one row per bucket), not invoice by invoice: the open invoices can run to many thousands.
            // Same buckets as Invoice::ageingBucket().
            $ageing = ['Not due' => 0.0, '0-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];
            $late = \App\Support\Sql::daysBetween('invoices.due_date', '?');
            Invoice::receivable()
                ->selectRaw("CASE WHEN invoices.due_date IS NULL OR {$late} <= 0 THEN 'Not due' WHEN {$late} <= 30 THEN '0-30' WHEN {$late} <= 60 THEN '31-60'
                    WHEN {$late} <= 90 THEN '61-90' ELSE '90+' END AS bucket, SUM(" . Invoice::signedBalanceSql() . ') AS amount', array_fill(0, 4, now()->toDateString()))
                ->groupBy('bucket')->get()
                ->each(function ($row) use (&$ageing) {
                    $ageing[$row->bucket] += round((float) $row->amount, 4);
                });
            $data['ageing'] = $ageing;

            // The customers who are latest, biggest first: the people to phone this week.
            $data['overdue_customers'] = Invoice::receivable()->where('invoices.type', '!=', 'credit_note')->whereNotNull('invoices.due_date')
                ->where('invoices.due_date', '<', now()->toDateString())->whereColumn('invoices.paid_amount', '<', 'invoices.grand_total_inr')
                ->join('customers', 'customers.id', '=', 'invoices.customer_id')
                ->selectRaw('customers.id AS customer_id, customers.name AS name, COUNT(*) AS invoices, SUM(invoices.grand_total_inr - invoices.paid_amount) AS amount, MIN(invoices.due_date) AS oldest_due')
                ->groupBy('customers.id', 'customers.name')->orderByDesc('amount')->limit(5)->get()
                ->each(fn ($row) => $row->days_late = (int) Carbon::parse($row->oldest_due)->startOfDay()->diffInDays(now()->startOfDay()));

            $data['recent_receipts'] = Receipt::query()->with('customer:id,name')->latest('receipt_date')->latest('id')->limit(4)->get();
        }

        if ($payable) {
            $data['due_soon'] = $this->payables();
            $data['bills'] = VendorBill::query()->with('vendor:id,name')->whereIn('status', ['approved', 'part_paid'])->whereNotNull('due_date')
                ->orderBy('due_date')->limit(5)->get();
        }

        return $data;
    }

    // ------------------------------------------------------------------------------------------------ sales

    /**
     * The quotation pipeline: what is out with customers, what is about to lapse, and how often quotes are won.
     *
     * @return array<string, mixed>|null
     */
    public function quotations(): ?array
    {
        if (! $this->can('quotations.view')) {
            return null;
        }

        $sale = fn () => Quotation::query()->where('direction', 'sale');
        $byStatus = $sale()->whereIn('status', ['draft', 'sent', 'approved'])->select('status', DB::raw('COUNT(*) AS n'), DB::raw('COALESCE(SUM(grand_total), 0) AS value'))->groupBy('status')->get()->keyBy('status');

        $stages = collect(['draft', 'sent', 'approved'])->map(fn ($status) => [
            'label' => Quotation::STATUSES[$status], 'count' => (int) ($byStatus[$status]->n ?? 0), 'value' => (float) ($byStatus[$status]->value ?? 0),
            'href' => route('quotations.index', ['status' => $status]),
        ])->all();

        $expiring = $sale()->where('status', 'sent')->whereBetween('valid_until', [now()->toDateString(), now()->addDays(7)->toDateString()])->count();

        // Won against lost, over quotes dated in the last 90 days that have been decided one way or the other.
        $decided = $sale()->where('quotation_date', '>=', now()->subDays(90)->toDateString())->whereIn('status', ['approved', 'converted', 'rejected'])
            ->select('status', DB::raw('COUNT(*) AS n'))->groupBy('status')->pluck('n', 'status');
        $won = (int) (($decided['approved'] ?? 0) + ($decided['converted'] ?? 0));
        $lost = (int) ($decided['rejected'] ?? 0);

        return [
            'stages' => $stages,
            'open_value' => array_sum(array_column($stages, 'value')),
            'expiring' => $expiring,
            'win_rate' => $won + $lost > 0 ? (int) round($won / ($won + $lost) * 100) : null,
            'won' => $won, 'lost' => $lost,
            'enquiries' => Quotation::query()->where('direction', 'purchase')->whereIn('status', ['draft', 'sent'])->count(),
            'next' => $sale()->with('customer:id,name')->whereIn('status', ['sent', 'approved'])->orderByRaw('valid_until IS NULL')->orderBy('valid_until')->limit(5)->get(),
        ];
    }

    // ------------------------------------------------------------------------------------------------ fleet and paperwork

    /** Vehicles that have not moved for three days or more. */
    public function stuckVehicles(): Collection
    {
        if (! $this->can('vehicles.view')) {
            return collect();
        }

        return $this->inScope(JobVehicle::query())->stuckFor(3)->orderBy('job_vehicles.last_milestone_on')
            ->with(['job.customer', 'milestones'])->limit(6)->get()
            ->each(fn (JobVehicle $vehicle) => $vehicle->stuck_days = $vehicle->daysAtCurrentMilestone());
    }

    /** Vehicle and driver paperwork expired or due within 30 days, soonest first. */
    public function expiringPaperwork(): Collection
    {
        if (! $this->can('vehicles.view')) {
            return collect();
        }

        $cutoff = now()->addDays(30)->toDateString();
        $today = now()->startOfDay();
        $rows = collect();

        foreach (AlertController::VEHICLE_DOCUMENTS as $column => $label) {
            Vehicle::query()->where('is_active', true)->whereNotNull($column)->whereDate($column, '<=', $cutoff)->orderBy($column)->limit(6)->get(['id', 'vehicle_no', $column])
                ->each(fn ($vehicle) => $rows->push(['who' => $vehicle->vehicle_no, 'what' => $label, 'on' => Carbon::parse($vehicle->{$column})]));
        }

        Driver::query()->where('is_active', true)->whereNotNull('licence_expiry')->whereDate('licence_expiry', '<=', $cutoff)->orderBy('licence_expiry')->limit(6)->get(['id', 'name', 'licence_expiry'])
            ->each(fn ($driver) => $rows->push(['who' => $driver->name, 'what' => 'Driving licence', 'on' => Carbon::parse($driver->licence_expiry)]));

        return $rows->sortBy(fn ($row) => $row['on']->getTimestamp())->take(6)->values()
            ->map(fn ($row) => $row + ['days' => (int) $today->diffInDays($row['on']->copy()->startOfDay(), false)]);
    }

    /**
     * Where the fleet is sitting right now: each vehicle still moving, counted at its latest completed milestone.
     * Only moving vehicles are read, never the whole milestone history.
     */
    public function fleetPosition(): Collection
    {
        $latest = $this->inScope(JobMilestone::query(), 'job_milestones.job_id')
            ->join('job_vehicles', 'job_vehicles.id', '=', 'job_milestones.job_vehicle_id')
            ->whereIn('job_vehicles.status', JobVehicle::MOVING_STATUSES)->whereNull('job_vehicles.deleted_at')
            ->where('job_milestones.is_completed', true)
            ->groupBy('job_milestones.job_vehicle_id')
            ->selectRaw('job_milestones.job_vehicle_id AS vehicle_id, MAX(job_milestones.sequence) AS seq');

        return JobMilestone::query()
            ->joinSub($latest, 'latest', fn ($j) => $j->on('latest.vehicle_id', '=', 'job_milestones.job_vehicle_id')->on('latest.seq', '=', 'job_milestones.sequence'))
            ->whereNotIn('job_milestones.code', ['unloading'])
            ->select('job_milestones.code', DB::raw('MIN(job_milestones.name) AS name'), DB::raw('COUNT(*) AS vehicles'))
            ->groupBy('job_milestones.code')->orderByDesc('vehicles')->limit(8)->get();
    }

    // ------------------------------------------------------------------------------------------------ trends

    private function monthExpression(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', {$column})",
            default => "DATE_FORMAT({$column}, '%Y-%m')",
        };
    }

    private function months(): Collection
    {
        return collect(range(5, 0))->map(fn ($ago) => now()->startOfMonth()->subMonths($ago));
    }

    private function completedSheets(): Builder
    {
        return CostSheet::query()->join('jobs', 'jobs.id', '=', 'cost_sheets.job_id')->whereNull('jobs.deleted_at')
            ->whereIn('jobs.status', self::COMPLETED)
            ->when($this->visibleJobIds, fn ($q) => $q->whereIn('cost_sheets.job_id', $this->visibleJobIds));
    }

    /**
     * Month-by-month growth across the current financial year (April to March), for the "Business growth" chart: jobs
     * booked for anyone who sees jobs, and the amount billed (tax invoices less credit notes) for Admin only, like the
     * money tiles. The months before the year are read too, so April can be compared with March and the year to date
     * with the same months of last year.
     *
     * @return array<string, array<string, mixed>>
     */
    public function growth(): array
    {
        $year = FinancialYear::query()->where('is_current', true)->first();
        // Without a current year in the masters, the Indian financial year: 1 April.
        $start = $year?->starts_on ? \Illuminate\Support\Carbon::parse($year->starts_on)->startOfMonth()
            : now()->startOfMonth()->subMonths((now()->month + 8) % 12);
        // Named as on the top bar: "FY 2026-2027".
        $fyLabel = 'FY ' . ($year?->label ?: $start->format('Y') . '-' . $start->copy()->addYear()->format('Y'));
        $from = $start->copy()->subYear()->toDateString();
        $series = [];

        if ($this->can('jobs.view')) {
            $expression = $this->monthExpression('job_date');
            $booked = $this->jobs()->where('job_date', '>=', $from)
                ->selectRaw("{$expression} AS ym, COUNT(*) AS n")->groupBy(DB::raw($expression))->pluck('n', 'ym');
            $series['jobs'] = $this->growthSeries('Jobs booked', 'jobs', $start, $fyLabel, fn ($ym) => (float) ($booked[$ym] ?? 0));
        }

        if ($this->user->isAdmin() && $this->can('invoices.view')) {
            $expression = $this->monthExpression('invoice_date');
            $billed = Invoice::query()->whereIn('status', ['issued', 'part_paid', 'paid'])->where('type', '!=', 'proforma')
                ->where('invoice_date', '>=', $from)
                ->selectRaw("{$expression} AS ym, COALESCE(SUM(CASE WHEN type = 'credit_note' THEN -grand_total_inr ELSE grand_total_inr END), 0) AS total")
                ->groupBy(DB::raw($expression))->pluck('total', 'ym');
            // Billing first: it is the measure of the business's growth; jobs are the volume behind it.
            $series = ['billing' => $this->growthSeries('Billing', 'inr', $start, $fyLabel, fn ($ym) => (float) ($billed[$ym] ?? 0))] + $series;
        }

        return $series;
    }

    private function growthSeries(string $label, string $unit, \Illuminate\Support\Carbon $start, string $fyLabel, \Closure $value): array
    {
        $format = fn (float $v) => $unit === 'inr' ? '₹ ' . Format::compactMoney($v) : number_format($v);
        $at = fn (\Illuminate\Support\Carbon $month) => $value($month->format('Y-m'));
        $change = fn (float $now, float $before) => $before ? round(($now - $before) / abs($before) * 100, 1) : null;
        $thisMonth = now()->startOfMonth();
        $rows = [];

        // The twelve months of the year, April first; months still to come stay empty.
        foreach (range(0, 11) as $i) {
            $month = $start->copy()->addMonths($i);
            $future = $month->gt($thisMonth);
            $amount = $future ? 0.0 : $at($month);
            $rows[] = [
                'label' => $month->format('M'),
                'year' => $month->format('y'),
                'full' => $month->format('F Y'),
                'value' => $amount,
                'text' => $format($amount),
                'change' => $future ? null : $change($amount, $at($month->copy()->subMonth())),
                'current' => $month->equalTo($thisMonth),
                'future' => $future,
            ];
        }

        // Growth is judged on complete months: this month is still running, so it is shown "so far", not compared.
        $lastMonth = $thisMonth->copy()->subMonth();
        $sum = fn (\Illuminate\Support\Carbon $from, int $count) => array_sum(array_map(fn ($i) => $at($from->copy()->addMonths($i)), range(0, $count - 1)));
        $lastThree = $sum($thisMonth->copy()->subMonths(3), 3);
        $priorThree = $sum($thisMonth->copy()->subMonths(6), 3);

        // The year to date against the same months of last year (both up to the end of last month, so like for like).
        $done = max(0, $start->diffInMonths($thisMonth));
        $yearToDate = $done ? $sum($start, $done) : 0.0;
        $lastYearSame = $done ? $sum($start->copy()->subYear(), $done) : 0.0;

        return [
            'label' => $label,
            'unit' => $unit,
            'fy' => $fyLabel,
            'months' => $rows,
            'so_far' => $format($at($thisMonth)),
            'last_month' => $format($at($lastMonth)),
            'last_month_name' => $lastMonth->format('F'),
            'change' => $change($at($lastMonth), $at($lastMonth->copy()->subMonth())),
            'quarter_change' => $change($lastThree, $priorThree),
            'year_total' => $format($yearToDate + $at($thisMonth)),
            'year_change' => $done ? $change($yearToDate, $lastYearSame) : null,
            'year_months' => $done ? $start->format('M') . ($done > 1 ? '–' . $lastMonth->format('M') : '') : null,
        ];
    }

    /** Jobs booked per month for the last six months, oldest first. */
    public function monthly(): Collection
    {
        $months = $this->months();
        $expression = $this->monthExpression('job_date');
        $booked = $this->jobs()->where('job_date', '>=', $months->first())->selectRaw("{$expression} AS ym, COUNT(*) AS n")->groupBy(DB::raw($expression))->pluck('n', 'ym');

        return $months->map(fn ($m) => ['label' => $m->format('M y'), 'value' => (int) ($booked[$m->format('Y-m')] ?? 0)]);
    }

    /**
     * Revenue and margin by month and the biggest customers, from the cost sheets of finished jobs.
     *
     * @return array<string, mixed>|null
     */
    public function money(): ?array
    {
        // Revenue, margin and the biggest customers are money figures: Admin only, like the tiles.
        if (! $this->user->isAdmin() || ! $this->can('cost_sheets.view')) {
            return null;
        }

        $months = $this->months();
        $expression = $this->monthExpression('jobs.job_date');

        $byMonth = $this->completedSheets()->where('jobs.job_date', '>=', $months->first())
            ->selectRaw("{$expression} AS ym, SUM(cost_sheets.revenue_total_inr) AS revenue, SUM(cost_sheets.grand_total_inr) AS margin")
            ->groupBy(DB::raw($expression))->get()->keyBy('ym');

        $customers = $this->completedSheets()->join('customers', 'customers.id', '=', 'jobs.customer_id')
            ->selectRaw('customers.name AS label, SUM(cost_sheets.revenue_total_inr) AS revenue, SUM(cost_sheets.grand_total_inr) AS margin')
            ->groupBy('customers.id', 'customers.name')->having('revenue', '>', 0)->orderByDesc('revenue')->limit(5)->get();

        return [
            'revenue' => $months->map(fn ($m) => ['label' => $m->format('M y'), 'value' => (float) ($byMonth[$m->format('Y-m')]->revenue ?? 0)])->all(),
            'margin' => $months->map(fn ($m) => ['label' => $m->format('M y'), 'value' => (float) ($byMonth[$m->format('Y-m')]->margin ?? 0)])->all(),
            'customers' => $customers,
        ];
    }

    /** Where the work goes: jobs by trade lane, this financial year. */
    public function laneMix(): Collection
    {
        return Job::query()->when($this->visibleJobIds, fn ($q) => $q->whereIn('jobs.id', $this->visibleJobIds))
            ->where('jobs.job_date', '>=', $this->yearStart())
            ->leftJoin('trade_lanes', 'trade_lanes.id', '=', 'jobs.trade_lane_id')
            ->selectRaw("COALESCE(trade_lanes.name, 'No lane') AS label, COUNT(*) AS n")
            ->groupBy('trade_lanes.id', 'trade_lanes.name')->orderByDesc('n')->limit(5)->get();
    }

    /**
     * One card per mode (road, sea, air, rail) the user works in: open jobs by direction and
     * stage, what moves this week, and the checks that belong to that mode alone.
     */
    public function byType(): array
    {
        if (! $this->can('jobs.view')) {
            return [];
        }

        $modes = array_keys(Job::OPERATION_TYPES);
        if ($this->user->isOperationScoped()) {
            $modes = array_values(array_intersect($modes, $this->user->allowedOperationTypes()));
        }

        $open = $this->jobs()->open()->select('operation_type', 'shipment_type', 'status', DB::raw('COUNT(*) AS n'))
            ->groupBy('operation_type', 'shipment_type', 'status')->get()->groupBy('operation_type');
        $year = $this->jobsByMode();

        $today = today()->toDateString();
        $week = today()->addDays(7)->toDateString();
        $moving = ['confirmed', 'in_transit', 'under_clearance'];
        $in = "'" . implode("','", $moving) . "'";
        $watch = $this->jobs()->open()->select('operation_type')
            ->selectRaw("SUM(CASE WHEN eta < ? AND status IN ($in) THEN 1 ELSE 0 END) AS late", [$today])
            ->selectRaw("SUM(CASE WHEN etd BETWEEN ? AND ? AND status IN ('draft','confirmed') THEN 1 ELSE 0 END) AS leaving", [$today, $week])
            ->selectRaw("SUM(CASE WHEN eta BETWEEN ? AND ? AND status IN ($in) THEN 1 ELSE 0 END) AS arriving", [$today, $week])
            ->groupBy('operation_type')->get()->keyBy('operation_type');

        $units = $this->inScope(JobVehicle::query()->join('jobs', 'jobs.id', '=', 'job_vehicles.job_id'), 'job_vehicles.job_id')
            ->whereNull('jobs.deleted_at')->whereIn('job_vehicles.status', JobVehicle::MOVING_STATUSES)
            ->select('jobs.operation_type', DB::raw('COUNT(*) AS n'))->groupBy('jobs.operation_type')->pluck('n', 'operation_type');

        $stages = ['confirmed' => 'Confirmed', 'in_transit' => 'In transit', 'under_clearance' => 'Clearance', 'delivered' => 'Delivered', 'billing_pending' => 'Ready to bill'];
        $cards = [];

        foreach ($modes as $mode) {
            $rows = $open->get($mode, collect());
            $total = (int) $rows->sum('n');

            if (! $total && ! ($year[$mode] ?? 0)) {
                continue;
            }

            $link = fn (array $q = []) => route('jobs.index', ['mode' => $mode] + $q);
            $directions = [];
            foreach (['export' => 'Export', 'import' => 'Import', 'domestic' => 'Domestic'] as $type => $label) {
                if ($n = (int) $rows->where('shipment_type', $type)->sum('n')) {
                    $directions[] = ['label' => $label, 'count' => $n, 'href' => $link(['shipment_type' => $type, 'status' => 'open'])];
                }
            }

            $byStatus = $rows->groupBy('status')->map(fn ($g) => (int) $g->sum('n'));
            $strip = [];
            foreach ($stages as $status => $label) {
                $n = $byStatus[$status] ?? 0;
                // Delivered includes the jobs still collecting their papers.
                if ($status === 'delivered') {
                    $n += $byStatus['docs_pending'] ?? 0;
                }
                $strip[] = ['label' => $label, 'count' => $n, 'tone' => Format::statusTone($status), 'href' => $link(['status' => $status])];
            }

            $w = $watch[$mode] ?? null;
            $unit = UnitLabels::for($mode);
            $checks = [
                ['label' => 'Running late (past ETA)', 'count' => (int) ($w->late ?? 0), 'tone' => 'red', 'icon' => 'clock-history'],
                ['label' => 'Leaving in the next 7 days', 'count' => (int) ($w->leaving ?? 0), 'tone' => 'blue', 'icon' => 'box-arrow-up-right'],
                ['label' => 'Arriving in the next 7 days', 'count' => (int) ($w->arriving ?? 0), 'tone' => 'green', 'icon' => 'box-arrow-in-down-right'],
                ['label' => ucfirst($unit['plural']) . ' on the move', 'count' => (int) ($units[$mode] ?? 0), 'tone' => 'blue', 'icon' => $unit['icon']],
            ];

            if ($mode === 'sea') {
                $checks = array_merge($checks, $this->seaChecks());
            }

            $cards[] = [
                'mode' => $mode,
                'label' => Job::OPERATION_TYPES[$mode],
                'icon' => ['road' => 'truck', 'sea' => 'water', 'air' => 'airplane', 'rail' => 'train-front'][$mode] ?? 'briefcase',
                'open' => $total,
                'year' => (int) ($year[$mode] ?? 0),
                'href' => $link(['status' => 'open']),
                'directions' => $directions,
                'stages' => $strip,
                'checks' => $checks,
            ];
        }

        return $cards;
    }

    /** Sea alone: carrier cut-offs due within 2 days or missed, and bills of lading issued but not released. */
    private function seaChecks(): array
    {
        $cutOffs = 0;
        $booking = app(\App\Services\Jobs\SeaBooking::class);
        $limit = today()->addDays(2)->toDateString();

        $this->jobs()->open()->where('operation_type', 'sea')->where('shipment_type', 'export')
            ->where(fn ($q) => $q->where('si_cut_off_on', '<=', $limit)->orWhere('vgm_cut_off_on', '<=', $limit)->orWhere('cut_off_on', '<=', $limit))
            ->limit(500)->get()
            ->each(function (Job $job) use (&$cutOffs, $booking) {
                $due = collect($booking->cutOffs($job))->contains(fn ($c) => ! $c['cleared'] && $c['days'] <= 2);
                $cutOffs += $due ? 1 : 0;
            });

        $unreleased = $this->jobs()->open()->where('operation_type', 'sea')->where('bl_status', 'issued')->count();

        return [
            ['label' => 'Cut-off due or missed (SI, VGM, gate)', 'count' => $cutOffs, 'tone' => 'amber', 'icon' => 'alarm'],
            ['label' => 'B/L issued, not released yet', 'count' => $unreleased, 'tone' => 'amber', 'icon' => 'file-earmark-lock'],
        ];
    }

    public function jobsByMode(): Collection
    {
        return $this->jobs()->where('job_date', '>=', $this->yearStart())
            ->select('operation_type', DB::raw('COUNT(*) AS total'))->groupBy('operation_type')->pluck('total', 'operation_type');
    }

    public function recentJobs(): Collection
    {
        return $this->jobs()->with(['customer', 'tradeLane', 'vehicles'])->latest('job_date')->latest('id')->limit(8)->get();
    }

    /** The latest job status changes, so a returning user sees what moved while they were away. */
    public function activity(): Collection
    {
        if (! $this->can('jobs.view')) {
            return collect();
        }

        return JobStatusHistory::query()->with(['job:id,job_no', 'changedBy:id,name'])
            ->when($this->visibleJobIds, fn ($q) => $q->whereIn('job_id', $this->visibleJobIds))
            ->latest()->latest('id')->limit(6)->get();
    }

    // ------------------------------------------------------------------------------------------------ admin

    /**
     * Housekeeping only an administrator acts on: mail and job queues, and whether illustrative data is loaded.
     *
     * @return array<string, mixed>|null
     */
    public function system(): ?array
    {
        if (! $this->user->isAdmin()) {
            return null;
        }

        return [
            'queued' => DB::getSchemaBuilder()->hasTable('queue_jobs') ? DB::table('queue_jobs')->count() : 0,
            'failed' => DB::getSchemaBuilder()->hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0,
            'users' => User::query()->where('is_active', true)->count(),
            'recent_logins' => User::query()->where('last_login_at', '>=', now()->subDays(7))->count(),
            'sample_data' => File::exists(SampleActivitySeeder::manifestPath()),
        ];
    }
}
