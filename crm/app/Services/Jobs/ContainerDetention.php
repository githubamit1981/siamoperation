<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * The shipping line's charge for a container kept outside the port: free days, then a daily rate per container, counted from the day the
 * container left (day one) until it came back. Free days and rate come from the shipping line's rule unless typed on the job.
 */
class ContainerDetention
{
    public function __construct(private readonly ImportClearance $clearance)
    {
    }

    /** Free days and daily rate that apply to a job's containers, or null when neither the job nor a rule supplies them. */
    public function terms(Job $job): ?array
    {
        $rule = $this->clearance->ruleFor($job);
        $free = $job->equipment_free_days ?? $rule?->detention_free_days;
        $rate = $job->equipment_rate_per_day ?? $rule?->detention_rate_per_day;

        return $free === null ? null : ['free_days' => (int) $free, 'rate' => (float) ($rate ?? 0), 'from_rule' => $job->equipment_free_days === null];
    }

    /**
     * @return array{out: Carbon, free_days: int, rate: float, last_free_day: Carbon, days_left: int, held_days: int, chargeable_days: int, amount: float, running: bool, ended: bool}|null
     */
    public function status(JobVehicle $unit, ?array $terms = null, ?Carbon $today = null): ?array
    {
        $job = $unit->job;
        $terms ??= $this->terms($job);

        $outOn = $unit->equipmentOutDate();

        if (! $terms || ! $outOn || $job->operation_type !== 'sea') {
            return null;
        }

        $today = ($today ?? now())->copy()->startOfDay();
        $out = $outOn->copy()->startOfDay();
        $inOn = $unit->equipmentInDate();
        $ended = $inOn !== null;
        $end = $ended ? $inOn->copy()->startOfDay() : $today;
        $held = (int) $out->diffInDays($end) + 1;
        $chargeable = max(0, $held - $terms['free_days']);
        $lastFree = $out->copy()->addDays(max(0, $terms['free_days'] - 1));

        return [
            'out' => $out, 'free_days' => $terms['free_days'], 'rate' => $terms['rate'], 'last_free_day' => $lastFree,
            'days_left' => (int) $today->diffInDays($lastFree, false), 'held_days' => $held, 'chargeable_days' => $chargeable,
            'amount' => round($chargeable * $terms['rate'], 2), 'running' => ! $ended && $chargeable > 0, 'ended' => $ended,
        ];
    }

    /** @return array{terms: ?array, units: array<int, array{unit: JobVehicle, status: ?array}>, amount: float} */
    public function forJob(Job $job): array
    {
        $terms = $this->terms($job);
        $units = $job->vehicles()->where('status', '!=', 'cancelled')->get()->each(fn ($u) => $u->setRelation('job', $job))
            ->map(fn (JobVehicle $u) => ['unit' => $u, 'status' => $this->status($u, $terms)])->all();

        return ['terms' => $terms, 'units' => $units, 'amount' => round(array_sum(array_map(fn ($r) => $r['status']['amount'] ?? 0, $units)), 2)];
    }

    /** @return array{ending: int, running: int} containers still out that are over free time, or will be within the warning days */
    public function alerts(?User $user = null, int $warnDays = 2): array
    {
        $ending = $running = 0;

        $jobs = Job::query()->visibleTo($user)->where('operation_type', 'sea')->whereIn('status', Job::OPEN_STATUSES)
            ->whereHas('vehicles', fn ($q) => $q->where('status', '!=', 'cancelled'))->limit(500)->get();

        foreach ($jobs as $job) {
            $terms = $this->terms($job);

            if (! $terms) {
                continue;
            }

            foreach ($job->vehicles()->where('status', '!=', 'cancelled')->get() as $unit) {
                $unit->setRelation('job', $job);
                $status = $this->status($unit, $terms);

                if (! $status || $status['ended']) {
                    continue;
                }

                if ($status['running']) {
                    $running++;
                } elseif ($status['days_left'] <= $warnDays) {
                    $ending++;
                }
            }
        }

        return ['ending' => $ending, 'running' => $running];
    }
}
