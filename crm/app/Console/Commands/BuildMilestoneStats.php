<?php

namespace App\Console\Commands;

use App\Models\JobMilestone;
use App\Support\Sql;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Builds the monthly totals behind the milestone turnaround report (table milestone_stats), one month at a time: legs
 * between consecutive completed milestones of a unit, and how often each milestone ran late. Run nightly for last month
 * and this month; the first run (or --all) builds every month there is.
 */
class BuildMilestoneStats extends Command
{
    protected $signature = 'siam:build-milestone-stats {--all : Rebuild every month} {--month=* : Particular months (YYYY-MM)}';

    protected $description = 'Build the monthly milestone turnaround and delay totals';

    public function handle(): int
    {
        $months = $this->months();

        foreach ($months as $month) {
            $started = microtime(true);
            $rows = $this->build($month);
            $this->line(sprintf('%s: %d rows in %.1fs', $month, $rows, microtime(true) - $started));
        }

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function months(): array
    {
        if ($this->option('month')) {
            return array_values(array_filter($this->option('month'), fn ($m) => preg_match('/^\d{4}-\d{2}$/', $m)));
        }

        if ($this->option('all') || ! DB::table('milestone_stats')->exists()) {
            $first = JobMilestone::query()->where('is_completed', true)->whereNotNull('actual_date')->min('actual_date');
            if (! $first) {
                return [];
            }
            $months = [];
            for ($m = Carbon::parse($first)->startOfMonth(); $m->lte(now()); $m->addMonth()) {
                $months[] = $m->format('Y-m');
            }

            return $months;
        }

        return [now()->subMonthNoOverflow()->format('Y-m'), now()->format('Y-m')];
    }

    /** Rebuilds one month: completed milestones whose date falls in it, of jobs that are not deleted, by mode. */
    public function build(string $month): int
    {
        $from = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfMonth();
        $to = $from->copy()->endOfMonth();

        $completed = DB::table('job_milestones as m')
            ->join('jobs as j', 'j.id', '=', 'm.job_id')
            ->whereNull('j.deleted_at')
            ->where('m.is_completed', true)
            ->whereBetween('m.actual_date', [$from->toDateString(), $to->toDateString()]);

        // Legs: each completed milestone paired with the next completed one of the same unit, then totalled. Read in
        // chain order, a thousand jobs at a time, and paired here: this works on MySQL 5.7, which has no LEAD() OVER.
        $totals = [];
        $jobIds = (clone $completed)->distinct()->orderBy('m.job_id')->pluck('m.job_id');

        foreach ($jobIds->chunk(1000) as $chunk) {
            $chain = (clone $completed)->whereIn('m.job_id', $chunk->all())
                ->orderBy('m.job_id')->orderBy('m.job_vehicle_id')->orderBy('m.sequence')
                ->get(['j.operation_type AS mode', 'm.job_id', 'm.job_vehicle_id', 'm.name', 'm.actual_date']);

            $previous = null;
            foreach ($chain as $step) {
                $sameUnit = $previous && $previous->job_id == $step->job_id && $previous->job_vehicle_id == $step->job_vehicle_id;

                if ($sameUnit && $previous->actual_date !== null && $step->actual_date !== null) {
                    $days = (int) Carbon::parse($previous->actual_date)->startOfDay()->diffInDays(Carbon::parse($step->actual_date)->startOfDay(), false);
                    $key = $step->mode . "\0" . $previous->name . "\0" . $step->name;
                    $leg = $totals[$key] ?? ['mode' => $step->mode, 'from_name' => $previous->name, 'name' => $step->name, 'samples' => 0, 'total_days' => 0, 'min_days' => $days, 'max_days' => $days];
                    $leg['samples']++;
                    $leg['total_days'] += $days;
                    $leg['min_days'] = min($leg['min_days'], $days);
                    $leg['max_days'] = max($leg['max_days'], $days);
                    $totals[$key] = $leg;
                }

                $previous = $step;
            }
        }

        $legs = collect($totals)->map(fn (array $leg) => (object) $leg)->values();

        // Steps: completed against the planned date.
        $late = 'm.actual_date > m.planned_date';
        $steps = (clone $completed)->whereNotNull('m.planned_date')
            ->groupBy('j.operation_type', 'm.name')
            ->selectRaw("j.operation_type AS mode, m.name, COUNT(*) AS samples, SUM(CASE WHEN {$late} THEN 1 ELSE 0 END) AS late,
                SUM(CASE WHEN {$late} THEN " . Sql::daysBetween('m.planned_date', 'm.actual_date') . ' ELSE 0 END) AS late_days')
            ->get();

        $now = now();
        $rows = $legs->map(fn ($r) => ['ym' => $month, 'operation_type' => $r->mode, 'kind' => 'leg', 'from_name' => (string) $r->from_name, 'name' => (string) $r->name,
            'samples' => (int) $r->samples, 'total_days' => (int) $r->total_days, 'min_days' => (int) $r->min_days, 'max_days' => (int) $r->max_days, 'late' => 0, 'late_days' => 0, 'built_at' => $now])
            ->concat($steps->map(fn ($r) => ['ym' => $month, 'operation_type' => $r->mode, 'kind' => 'step', 'from_name' => '', 'name' => (string) $r->name,
                'samples' => (int) $r->samples, 'total_days' => 0, 'min_days' => null, 'max_days' => null, 'late' => (int) $r->late, 'late_days' => (int) $r->late_days, 'built_at' => $now]))
            ->all();

        DB::transaction(function () use ($month, $rows) {
            DB::table('milestone_stats')->where('ym', $month)->delete();
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('milestone_stats')->insert($chunk);
            }
        });

        return count($rows);
    }
}
