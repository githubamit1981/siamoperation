<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobMilestone;
use App\Models\JobVehicle;
use App\Services\Detention\DetentionCalculator;
use App\Services\Jobs\MilestoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Single-purpose milestone entry. Field and border staff work on a phone, so
 * this stays a short list of vehicles and one large form per vehicle rather
 * than the full job screen.
 */
class MilestoneController extends Controller
{
    public function __construct(
        private MilestoneService $service,
        private DetentionCalculator $detention
    ) {
    }

    /** Milestone Updates is now part of Vehicle Movement Status: old links and bookmarks open it as cards, oldest update first. */
    public function index(Request $request): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('vehicles.board', array_filter([
            'view' => 'cards', 'sort' => 'stale', 'q' => $request->input('q'),
        ]));
    }

    public function vehicle(Request $request, JobVehicle $vehicle): View
    {
        $this->authorizeVisibility($request, $vehicle);

        $vehicle->load(['job.customer', 'job.tradeLane', 'milestones.templateItem', 'vehicleType', 'detention']);

        // A vehicle added before its lane had a template gets one now.
        if ($vehicle->milestones->isEmpty()) {
            $this->service->applyToVehicle($vehicle);
            $vehicle->load('milestones.templateItem');
        }

        return view('milestones.vehicle', compact('vehicle'));
    }

    /**
     * One click on the job page: records the unit's next step as done now (today, this minute). Only the next step, only
     * one not recorded yet, and only one that does not ask for a reference number (that one opens the full form).
     */
    public function done(Request $request, JobMilestone $milestone): RedirectResponse
    {
        $this->authorize('milestones.edit');

        $vehicle = $milestone->jobVehicle;
        $this->authorizeVisibility($request, $vehicle);
        $vehicle->loadMissing('milestones.templateItem');

        if ($milestone->is_completed || $vehicle->nextMilestone()?->id !== $milestone->id) {
            return back()->with('error', "{$milestone->name} is not the next step of {$vehicle->displayVehicleNo()} any more. The page has been refreshed.");
        }
        if ($milestone->templateItem?->captures_reference) {
            return redirect()->route('milestones.vehicle', $vehicle)
                ->with('info', "{$milestone->name} needs its " . ($milestone->templateItem->reference_label ?: 'reference number') . ': enter it here.');
        }

        $this->service->complete($milestone, now()->toDateString(), now()->format('H:i'), null, null, $request->user()->id, null);
        $this->detention->calculateForVehicle($vehicle->fresh(['milestones.templateItem', 'job', 'vehicleType']));

        return redirect()->to(route('jobs.show', $vehicle->job_id) . '#unit-' . $vehicle->id)
            ->with('success', "{$vehicle->displayVehicleNo()}: {$milestone->name} recorded at " . now()->format('H:i') . '.');
    }

    public function update(Request $request, JobMilestone $milestone): RedirectResponse
    {
        $this->authorize('milestones.edit');

        $vehicle = $milestone->jobVehicle;
        $this->authorizeVisibility($request, $vehicle);

        $data = $request->validate([
            'actual_date' => ['nullable', 'date', 'before_or_equal:today'],
            'actual_time' => ['nullable', 'date_format:H:i'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'remarks' => ['nullable', 'string', 'max:500'],
            // Required only when overwriting a date that was already recorded.
            'change_reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($milestone->actual_date && blank($data['change_reason'] ?? null)
            && $milestone->actual_date->toDateString() !== ($data['actual_date'] ?? '')) {
            return back()
                ->withInput()
                ->with('error', 'This milestone already has a date. Give a reason for changing it.');
        }

        $this->service->complete(
            $milestone,
            $data['actual_date'] ?? null,
            $data['actual_time'] ?? null,
            $data['reference_no'] ?? null,
            $data['remarks'] ?? null,
            $request->user()->id,
            $data['change_reason'] ?? null
        );

        // Detention depends on these dates, so it is recomputed straight away.
        $this->detention->calculateForVehicle(
            $vehicle->fresh(['milestones.templateItem', 'job', 'vehicleType'])
        );

        return back()->with('success', "{$milestone->name} recorded.");
    }

    /**
     * One milestone for several units of a job at once: a rake departing carries every wagon on it, a vessel
     * sailing every container. Each unit is recorded exactly as if done one by one (vehicle and job status,
     * detention), but a unit that already has that milestone dated is left as it is and reported.
     */
    public function bulk(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('milestones.edit');
        $user = $request->user();
        abort_if($user->isOperationScoped() && ! in_array($job->operation_type, $user->allowedOperationTypes(), true), 404);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'actual_date' => ['required', 'date', 'before_or_equal:today'],
            'actual_time' => ['nullable', 'date_format:H:i'],
            'reference_no' => ['nullable', 'string', 'max:60'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['integer'],
        ], ['unit_ids.required' => 'Tick at least one unit.']);

        $units = $job->vehicles()->whereIn('id', $data['unit_ids'])->where('status', '!=', 'cancelled')
            ->with('milestones')->get();

        $recorded = [];
        $skipped = [];
        $missing = [];
        $name = null;

        foreach ($units as $unit) {
            $milestone = $unit->milestones->firstWhere('code', $data['code']);

            if (! $milestone) {
                $missing[] = $unit->vehicle_no;
                continue;
            }

            $name ??= $milestone->name;

            if ($milestone->actual_date) {
                $skipped[] = $unit->vehicle_no;
                continue;
            }

            $this->service->complete($milestone, $data['actual_date'], $data['actual_time'] ?? null, $data['reference_no'] ?? null,
                $data['remarks'] ?? null, $request->user()->id);
            $this->detention->calculateForVehicle($unit->fresh(['milestones.templateItem', 'job', 'vehicleType']));
            $recorded[] = $unit->vehicle_no;
        }

        $noun = \App\Support\UnitLabels::for($job->operation_type)['plural'];
        $message = ($name ?? 'Milestone') . ' recorded for ' . count($recorded) . " {$noun}.";
        if ($skipped) {
            $message .= ' Already recorded, left as they were: ' . implode(', ', array_slice($skipped, 0, 10)) . (count($skipped) > 10 ? '…' : '') . '.';
        }
        if ($missing) {
            $message .= ' Not on their chain: ' . implode(', ', array_slice($missing, 0, 10)) . '.';
        }

        return back()->with($recorded ? 'success' : 'warning', $message);
    }

    private function authorizeVisibility(Request $request, ?JobVehicle $vehicle): void
    {
        $user = $request->user();

        abort_if(! $vehicle, 404);
        abort_if(
            $user->isOperationScoped()
                && ! in_array($vehicle->job?->operation_type, $user->allowedOperationTypes(), true),
            404
        );
    }
}
