<?php

namespace App\Services\Jobs;

use App\Models\ChargeHead;
use App\Models\ExpenseEntry;
use App\Models\Job;
use App\Models\PortFreeTimeRule;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * An import's clearance stages, the demurrage clock at the port, and booking the duty paid as a pass-through cost.
 *
 * Demurrage: the port lets a container sit for a number of free days counted from discharge (the discharge day is day one).
 * After that the shipping line charges a daily rate per container until the container leaves the port or CFS.
 */
class ImportClearance
{
    /** @return array<int, array{key: string, label: string, done: bool, on: ?Carbon, ref: ?string}> */
    public function stages(Job $job): array
    {
        return [
            ['key' => 'igm', 'label' => 'IGM filed', 'done' => (bool) ($job->igm_date || $job->igm_no), 'on' => $job->igm_date, 'ref' => $job->igm_no],
            ['key' => 'boe', 'label' => 'Bill of Entry filed', 'done' => (bool) $job->be_no, 'on' => $job->be_date, 'ref' => $job->be_no],
            ['key' => 'duty', 'label' => 'Duty paid', 'done' => (bool) $job->duty_paid_on, 'on' => $job->duty_paid_on, 'ref' => $job->duty_amount ? number_format((float) $job->duty_amount, 2) : null],
            ['key' => 'exam', 'label' => 'Examination', 'done' => (bool) $job->examination_on, 'on' => $job->examination_on, 'ref' => null],
            ['key' => 'ooc', 'label' => 'Out of charge', 'done' => (bool) $job->out_of_charge_on, 'on' => $job->out_of_charge_on, 'ref' => null],
            ['key' => 'do', 'label' => 'Delivery order issued', 'done' => (bool) ($job->do_date || $job->do_no), 'on' => $job->do_date, 'ref' => $job->do_no],
            ['key' => 'cfs_in', 'label' => 'Into CFS / ICD', 'done' => (bool) $job->cfs_in_on, 'on' => $job->cfs_in_on, 'ref' => $job->cfs_name],
            ['key' => 'gate_out', 'label' => 'Out of port / CFS', 'done' => (bool) $this->gateOutOn($job), 'on' => $this->gateOutOn($job), 'ref' => null],
        ];
    }

    /**
     * The day the cargo left the port or CFS. It is the gate-out recorded on the job; failing that, the day the last container left
     * once every container has (the same fact recorded on the containers), so it is only ever entered once.
     */
    public function gateOutOn(Job $job): ?Carbon
    {
        if ($job->cfs_out_on !== null) {
            return $job->cfs_out_on;
        }

        if ($job->operation_type !== 'sea' || $job->shipment_type !== 'import') {
            return null;
        }

        $units = $job->vehicles()->where('status', '!=', 'cancelled')->get();

        if ($units->isEmpty() || $units->contains(fn ($u) => $u->equipment_out_on === null)) {
            return null;
        }

        $last = $units->max('equipment_out_on');

        return $job->discharge_on === null || $last->gte($job->discharge_on) ? $last : null;
    }

    /** The free-time rule that applies to this job's shipping line, port and container type, most specific first. */
    public function ruleFor(Job $job): ?PortFreeTimeRule
    {
        if (! $job->shipping_line_id) {
            return null;
        }

        $on = ($job->discharge_on ?? now())->toDateString();
        $types = $job->vehicles()->pluck('vehicle_size')->filter()->unique()->all();

        return PortFreeTimeRule::query()->where('vendor_id', $job->shipping_line_id)->where('is_active', true)
            ->whereDate('effective_from', '<=', $on)->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on))
            ->where(fn ($q) => $q->whereNull('port_id')->orWhere('port_id', $job->port_of_discharge_id))
            ->where(fn ($q) => $q->whereNull('unit_type')->orWhereIn('unit_type', $types ?: ['-']))
            ->get()
            ->sortByDesc(fn ($r) => ($r->port_id ? 2 : 0) + ($r->unit_type ? 1 : 0))
            ->first();
    }

    /**
     * Where the demurrage clock stands. Null until the container has been discharged and a free-days figure is known.
     *
     * @return array{free_days: int, rate: float, units: int, last_free_day: Carbon, days_left: int, chargeable_days: int, amount: float, running: bool, ended: bool}|null
     */
    public function demurrage(Job $job, ?Carbon $today = null): ?array
    {
        if ($job->isLeg() || ! $job->discharge_on || $job->port_free_days === null) {
            return null;
        }

        $today = ($today ?? now())->copy()->startOfDay();
        $start = $job->discharge_on->copy()->startOfDay();
        $gateOut = $this->gateOutOn($job);
        $ended = $gateOut !== null;
        $end = $ended ? $gateOut->copy()->startOfDay() : $today;
        $units = max(1, $job->vehicles()->where('status', '!=', 'cancelled')->count());
        $lastFree = $start->copy()->addDays(max(0, $job->port_free_days - 1));

        // Day one is the discharge day, so the days held run inclusive.
        $held = (int) $start->diffInDays($end) + 1;
        $chargeable = max(0, $held - (int) $job->port_free_days);

        return [
            'free_days' => (int) $job->port_free_days,
            'rate' => (float) $job->demurrage_per_day,
            'units' => $units,
            'last_free_day' => $lastFree,
            'days_left' => (int) $today->diffInDays($lastFree, false),
            'chargeable_days' => $chargeable,
            'amount' => round($chargeable * (float) $job->demurrage_per_day * $units, 2),
            'running' => ! $ended && $chargeable > 0,
            'ended' => $ended,
        ];
    }

    /**
     * Import jobs whose free time is about to run out or already has, for the bell and the digest.
     *
     * @return array{ending: int, running: int}
     */
    public function alerts(?User $user = null, int $warnDays = 2): array
    {
        $ending = $running = 0;

        Job::query()->visibleTo($user)->whereNull('parent_job_id')->where('shipment_type', 'import')->whereIn('status', Job::OPEN_STATUSES)
            ->whereNotNull('discharge_on')->whereNotNull('port_free_days')->whereNull('cfs_out_on')->limit(500)->get()
            ->each(function (Job $job) use (&$ending, &$running, $warnDays) {
                $clock = $this->demurrage($job);

                if (! $clock || $clock['ended']) {
                    return;
                }

                if ($clock['running']) {
                    $running++;
                } elseif ($clock['days_left'] <= $warnDays) {
                    $ending++;
                }
            });

        return ['ending' => $ending, 'running' => $running];
    }

    /** The expense that records the duty paid, billed on to the customer at cost. Null if there is nothing to book or it is booked already. */
    public function bookDuty(Job $job, User $by): ?ExpenseEntry
    {
        $head = ChargeHead::where('code', 'DUTY')->first();

        if (! $head || (float) $job->duty_amount <= 0 || $job->expenses()->where('charge_head_id', $head->id)->exists()) {
            return null;
        }

        $expense = new ExpenseEntry([
            'job_id' => $job->id, 'charge_head_id' => $head->id, 'narration_text' => 'Customs duty paid on Bill of Entry ' . ($job->be_no ?: '(number not entered)'),
            'basis' => 'lumpsum', 'quantity' => 1, 'rate' => $job->duty_amount, 'currency_id' => $job->currency_id, 'exchange_rate' => 1,
            'status' => 'submitted', 'created_by' => $by->id,
        ]);
        $expense->recalculate();
        $expense->save();

        return $expense;
    }
}
