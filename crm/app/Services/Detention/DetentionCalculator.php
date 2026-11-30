<?php

namespace App\Services\Detention;

use App\Models\DetentionEntry;
use App\Models\DetentionRule;
use App\Models\Job;
use App\Models\JobVehicle;
use Illuminate\Support\Carbon;

/**
 * Detention engine.
 *
 * The clock runs between the two milestones the template marks as
 * detention start and detention end. On the India -> Bangladesh road lane that
 * is Kalitala (KT) entry -> unloading at Benapole, and the client's own records
 * count BOTH end days, so:
 *
 *     total days = (end date - start date) + 1
 *
 * Verified against the client's transport record: KT 44019 -> unload 44035 = 17
 * days; KT 44018 -> unload 44035 = 18; KT 44039 -> unload 44086 = 48.
 *
 * Note this is NOT release-to-unloading. Using the release date would overstate
 * every chargeable day, because a vehicle typically sits several days between
 * leaving the factory and reaching Kalitala.
 *
 * Two independent rate cards are resolved for every vehicle: one payable to the
 * transporter (cost) and one billable to the customer (revenue). The difference
 * between them is the detention margin the client tracks as "Profit on DTN".
 */
class DetentionCalculator
{
    /**
     * Where a vehicle stands on a clock that has started but not finished: the days
     * counted so far against the billable free time, and what that is worth today.
     * Null when the clock has not started, or has already ended (the entry then holds the answer).
     *
     * @return array{start: Carbon, days: int, free_days: int, days_left: int, has_rule: bool, billable_so_far: float, payable_so_far: float}|null
     */
    public function runningStatus(JobVehicle $vehicle, ?Carbon $today = null): ?array
    {
        $vehicle->loadMissing(['milestones.templateItem', 'job', 'vehicleType', 'lrRegister']);

        [$start] = $this->resolveClockPoint($vehicle, 'start');
        [$end] = $this->resolveClockPoint($vehicle, 'end');

        if (! $start || $end) {
            return null;
        }

        $days = max(1, $this->inclusiveDays($start, $today ?? now()));
        $billable = $this->resolveRule($vehicle, DetentionRule::SIDE_BILLABLE, $start);
        $payable = $this->resolveRule($vehicle, DetentionRule::SIDE_PAYABLE, $start);
        $free = $this->billableFreeDays($vehicle, $billable);

        return [
            'start' => $start,
            'days' => $days,
            'free_days' => $free,
            'days_left' => $free - $days,
            'has_rule' => $billable !== null,
            'billable_so_far' => $this->applySlabs($days, $billable, $free)['total'],
            'payable_so_far' => $this->applySlabs($days, $payable)['total'],
        ];
    }

    /** Recalculate and persist detention for one vehicle. */
    public function calculateForVehicle(JobVehicle $vehicle): ?DetentionEntry
    {
        $vehicle->loadMissing(['milestones.templateItem', 'job', 'vehicleType', 'lrRegister']);

        [$startDate, $startCode] = $this->resolveClockPoint($vehicle, 'start');
        [$endDate, $endCode] = $this->resolveClockPoint($vehicle, 'end');

        if (! $startDate || ! $endDate) {
            return null;
        }

        $entry = DetentionEntry::firstOrNew(['job_vehicle_id' => $vehicle->id]);

        // An approved manual override is never recomputed over the top of.
        if ($entry->exists && $entry->is_overridden) {
            return $entry;
        }

        $totalDays = $this->inclusiveDays($startDate, $endDate);

        $payable = $this->resolveRule($vehicle, DetentionRule::SIDE_PAYABLE, $startDate);
        $billable = $this->resolveRule($vehicle, DetentionRule::SIDE_BILLABLE, $startDate);

        $payableResult = $this->applySlabs($totalDays, $payable);
        $billableFreeDays = $this->billableFreeDays($vehicle, $billable);
        $billableResult = $this->applySlabs($totalDays, $billable, $billableFreeDays);

        $margin = $billableResult['total'] - $payableResult['total'];

        $entry->fill([
            'job_id' => $vehicle->job_id,
            'clock_start_date' => $startDate,
            'clock_end_date' => $endDate,
            'clock_start_code' => $startCode,
            'clock_end_code' => $endCode,
            'total_days' => $totalDays,

            'payable_rule_id' => $payable?->id,
            'payable_free_days' => $payableResult['free_days'],
            'payable_chargeable_days' => $payableResult['chargeable_days'],
            'payable_slab1_days' => $payableResult['slab1_days'],
            'payable_slab1_rate' => $payableResult['slab1_rate'],
            'payable_slab1_amount' => $payableResult['slab1_amount'],
            'payable_slab2_days' => $payableResult['slab2_days'],
            'payable_slab2_rate' => $payableResult['slab2_rate'],
            'payable_slab2_amount' => $payableResult['slab2_amount'],
            'payable_total' => $payableResult['total'],

            'billable_rule_id' => $billable?->id,
            'billable_free_days' => $billableResult['free_days'],
            'billable_chargeable_days' => $billableResult['chargeable_days'],
            'billable_slab1_days' => $billableResult['slab1_days'],
            'billable_slab1_rate' => $billableResult['slab1_rate'],
            'billable_slab1_amount' => $billableResult['slab1_amount'],
            'billable_slab2_days' => $billableResult['slab2_days'],
            'billable_slab2_rate' => $billableResult['slab2_rate'],
            'billable_slab2_amount' => $billableResult['slab2_amount'],
            'billable_total' => $billableResult['total'],

            'detention_margin' => $margin,
            'detention_margin_percent' => $billableResult['total'] > 0
                ? round($margin / $billableResult['total'] * 100, 4)
                : 0,
            'calculated_at' => now(),
        ]);

        $entry->save();

        return $entry;
    }

    /** Recalculate every vehicle on a job. Returns the number of entries written. */
    public function calculateForJob(Job $job): int
    {
        $count = 0;

        foreach ($job->vehicles as $vehicle) {
            if ($this->calculateForVehicle($vehicle)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Free time first, then slab 1 for a fixed number of days, then slab 2 runs
     * to unloading. Days beyond free time are chargeable; a vehicle that clears
     * within free time produces a zero entry rather than a negative one.
     *
     * @return array{free_days:int, chargeable_days:int, slab1_days:int, slab1_rate:float, slab1_amount:float, slab2_days:int, slab2_rate:float, slab2_amount:float, total:float}
     */
    public function applySlabs(int $totalDays, ?DetentionRule $rule, ?int $freeDaysOverride = null): array
    {
        $freeDays = $freeDaysOverride ?? (int) ($rule?->free_days ?? 0);
        $slab1Span = (int) ($rule?->slab1_days ?? 0);
        $slab1Rate = (float) ($rule?->slab1_rate_per_day ?? 0);
        $slab2Rate = (float) ($rule?->slab2_rate_per_day ?? 0);

        $chargeable = max(0, $totalDays - $freeDays);
        $slab1Days = min($chargeable, $slab1Span);
        $slab2Days = max(0, $chargeable - $slab1Days);

        $slab1Amount = round($slab1Days * $slab1Rate, 4);
        $slab2Amount = round($slab2Days * $slab2Rate, 4);

        return [
            'free_days' => $freeDays,
            'chargeable_days' => $chargeable,
            'slab1_days' => $slab1Days,
            'slab1_rate' => $slab1Rate,
            'slab1_amount' => $slab1Amount,
            'slab2_days' => $slab2Days,
            'slab2_rate' => $slab2Rate,
            'slab2_amount' => $slab2Amount,
            'total' => round($slab1Amount + $slab2Amount, 4),
        ];
    }

    /**
     * An LR's variable demurrage allowance is the customer-facing free time for
     * this vehicle. If the LR leaves it blank, keep using the billable rate rule.
     */
    private function billableFreeDays(JobVehicle $vehicle, ?DetentionRule $rule): int
    {
        $lrFreeDays = $vehicle->lrRegister?->demurrage_after_days;

        return $lrFreeDays !== null
            ? (int) $lrFreeDays
            : (int) ($rule?->free_days ?? 0);
    }

    /** Both end days count, so a same-day entry and exit is one day, not zero. */
    public function inclusiveDays(Carbon $start, Carbon $end): int
    {
        if ($end->lt($start)) {
            return 0;
        }

        return (int) $start->startOfDay()->diffInDays($end->startOfDay()) + 1;
    }

    /**
     * Finds the milestone flagged as the detention start or end on the job's
     * template. Falls back to the codes used on the Petrapole road lane so a
     * job created before its template was flagged still calculates.
     *
     * @return array{0: ?Carbon, 1: ?string}
     */
    protected function resolveClockPoint(JobVehicle $vehicle, string $which): array
    {
        $flag = $which === 'start' ? 'is_detention_start' : 'is_detention_end';
        $fallback = $which === 'start' ? 'kt_entry' : 'unloading';

        $milestone = $vehicle->milestones
            ->first(fn ($m) => $m->templateItem?->{$flag} === true && $m->actual_date !== null);

        $milestone ??= $vehicle->milestones
            ->first(fn ($m) => $m->code === $fallback && $m->actual_date !== null);

        return [$milestone?->actual_date, $milestone?->code];
    }

    /**
     * Most specific rule wins: customer/vendor + vehicle type + lane beats a
     * blanket rule. Only rules in force on the clock start date are considered.
     */
    public function resolveRule(JobVehicle $vehicle, string $side, ?Carbon $on = null): ?DetentionRule
    {
        $job = $vehicle->job;
        // Effective-dated: use the day the detention clock started, so re-calculating an old job
        // later applies the rate card that was in force then, not whatever is current now.
        $on = ($on ?? now())->toDateString();

        $query = DetentionRule::query()
            ->where('side', $side)
            ->where('is_active', true)
            ->where('effective_from', '<=', $on)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $on));

        if ($side === DetentionRule::SIDE_PAYABLE) {
            $partyId = $vehicle->transporter_id ?? $job?->transporter_id;
            $query->where(fn ($q) => $q->where('vendor_id', $partyId)->orWhereNull('vendor_id'));
        } else {
            $query->where(fn ($q) => $q->where('customer_id', $job?->customer_id)->orWhereNull('customer_id'));
        }

        $query->where(fn ($q) => $q->where('vehicle_type_id', $vehicle->vehicle_type_id)->orWhereNull('vehicle_type_id'))
            ->where(fn ($q) => $q->where('trade_lane_id', $job?->trade_lane_id)->orWhereNull('trade_lane_id'));

        // Most specific rule wins, and the dimensions are not equal: a contract
        // with this customer or transporter outranks a vehicle-type rate card,
        // which outranks a lane default. Counting qualifiers alone let a lane
        // default tie with, and beat, a transporter's own contract.
        return $query->get()
            ->sortByDesc(function (DetentionRule $rule) {
                return 100 * (int) ($rule->customer_id !== null || $rule->vendor_id !== null)
                    + 10 * (int) ($rule->vehicle_type_id !== null)
                    + (int) ($rule->trade_lane_id !== null);
            })
            ->first();
    }
}
