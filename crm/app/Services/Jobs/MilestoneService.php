<?php

namespace App\Services\Jobs;

use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobMilestoneHistory;
use App\Models\JobVehicle;
use App\Models\MilestoneTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the milestone chain for a job and stamps it onto each vehicle.
 *
 * The chain comes from the job's trade lane where one is set, otherwise from
 * the default template for the mode. That indirection is what lets staff open a
 * new country by creating a lane rather than asking for a code change.
 */
class MilestoneService
{
    public function resolveTemplate(Job $job): ?MilestoneTemplate
    {
        $template = $job->tradeLane?->milestoneTemplate
            ?? $job->milestoneTemplate
            ?? MilestoneTemplate::defaultFor($job->operation_type, $job->shipment_type);

        return $template?->loadMissing('items');
    }

    /** Creates any missing milestone rows for a vehicle. Existing rows are left alone. */
    public function applyToVehicle(JobVehicle $vehicle, ?MilestoneTemplate $template = null): int
    {
        $job = $vehicle->job ?? $vehicle->job()->firstOrFail();
        $template ??= $this->resolveTemplate($job);

        if (! $template) {
            return 0;
        }

        $existing = $vehicle->milestones()->pluck('code')->all();
        $created = 0;

        foreach ($template->items as $item) {
            if (in_array($item->code, $existing, true)) {
                continue;
            }

            JobMilestone::create([
                'job_id' => $job->id,
                'job_vehicle_id' => $vehicle->id,
                'milestone_template_item_id' => $item->id,
                'sequence' => $item->sequence,
                'code' => $item->code,
                'name' => $item->name,
                'planned_date' => $item->planned_offset_days !== null
                    ? $job->job_date?->copy()->addDays($item->planned_offset_days)
                    : null,
            ]);

            $created++;
        }

        return $created;
    }

    public function applyToJob(Job $job): int
    {
        $template = $this->resolveTemplate($job);

        if (! $template) {
            return 0;
        }

        $total = 0;

        foreach ($job->vehicles as $vehicle) {
            $total += $this->applyToVehicle($vehicle, $template);
        }

        return $total;
    }

    /**
     * Records an actual date against a milestone, keeping an amendment trail
     * whenever a date that was already set is changed.
     */
    public function complete(
        JobMilestone $milestone,
        ?string $actualDate,
        ?string $actualTime = null,
        ?string $referenceNo = null,
        ?string $remarks = null,
        ?int $userId = null,
        ?string $changeReason = null
    ): JobMilestone {
        return DB::transaction(function () use (
            $milestone, $actualDate, $actualTime, $referenceNo, $remarks, $userId, $changeReason
        ) {
            $previous = $milestone->actual_date;

            $milestone->fill([
                'actual_date' => $actualDate,
                'actual_time' => $actualTime,
                'reference_no' => $referenceNo ?? $milestone->reference_no,
                'remarks' => $remarks ?? $milestone->remarks,
                'is_completed' => filled($actualDate),
                'completed_at' => filled($actualDate) ? now() : null,
                'updated_by' => $userId,
            ]);

            $milestone->save();

            if ($previous && $previous->toDateString() !== ($actualDate ?? '')) {
                JobMilestoneHistory::create([
                    'job_milestone_id' => $milestone->id,
                    'old_date' => $previous,
                    'new_date' => $actualDate,
                    'reason' => $changeReason,
                    'changed_by' => $userId,
                ]);
            }

            $this->syncVehicleStatus($milestone->jobVehicle);

            return $milestone;
        });
    }

    /** Keeps the vehicle's coarse status in step with how far down the chain it is. */
    protected function syncVehicleStatus(?JobVehicle $vehicle): void
    {
        if (! $vehicle) {
            return;
        }

        $vehicle->load('milestones');
        $completed = $vehicle->milestones->where('is_completed', true)->pluck('code');

        $status = match (true) {
            $completed->contains('unloading') => 'delivered',
            $completed->contains('bnd_entry'), $completed->contains('export') => 'at_border',
            // On its way: road release / border parking, or a rake, vessel or flight departing.
            $completed->contains('release'), $completed->contains('kt_entry'), $completed->contains('rake_departed'),
            $completed->contains('sailed'), $completed->contains('sob'), $completed->contains('departed'), $completed->contains('arrival') => 'in_transit',
            $completed->contains('loading') => 'loaded',
            $completed->contains('reporting') => 'placed',
            default => $vehicle->status,
        };

        if ($status !== $vehicle->status) {
            $vehicle->update(['status' => $status]);
        }

        $this->syncJobStatus($vehicle->job);
    }

    /**
     * Moves the job forward as its trucks do: on its way once any truck is moving, delivered once
     * every truck has arrived. It never touches a draft, closed or cancelled job, and it can be
     * switched off with the `jobs.auto_status` setting.
     */
    protected function syncJobStatus(?\App\Models\Job $job): void
    {
        if (! $job || ! \App\Models\Setting::get('jobs.auto_status', true)) {
            return;
        }

        $job->refresh();

        if (! in_array($job->status, ['confirmed', 'in_transit', 'under_clearance'], true)) {
            return;
        }

        $vehicles = $job->vehicles()->with('milestones')->where('status', '!=', 'cancelled')->get();

        if ($vehicles->isEmpty()) {
            return;
        }

        // Under clearance while a vehicle is at the customs yard (CWC) and has not yet been cleared.
        $clearing = $vehicles->contains(function ($v) {
            $done = $v->milestones->where('is_completed', true)->pluck('code');

            return $v->status !== 'delivered' && $done->contains('cwc_entry') && ! $done->contains('customs_clearance');
        });

        $target = match (true) {
            $vehicles->every(fn ($v) => $v->status === 'delivered') => 'delivered',
            $clearing && $job->status !== 'under_clearance' => 'under_clearance',
            ! $clearing && $job->status === 'under_clearance' => 'in_transit',
            $job->status === 'confirmed' && $vehicles->contains(fn ($v) => in_array($v->status, ['in_transit', 'at_border', 'delivered'], true)) => 'in_transit',
            default => null,
        };

        if ($target === null || $target === $job->status) {
            return;
        }

        $from = $job->status;
        $job->update(['status' => $target]);

        \App\Models\JobStatusHistory::create([
            'job_id' => $job->id,
            'from_status' => $from,
            'to_status' => $target,
            'reason' => match ($target) {
                'delivered' => 'Automatic: every vehicle has been delivered.',
                'under_clearance' => 'Automatic: a vehicle is at the customs yard awaiting clearance.',
                default => 'Automatic: a vehicle is on its way.',
            },
            'changed_by' => auth()->id(),
        ]);
    }
}
