<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\Location;
use App\Models\Port;
use App\Models\Vehicle;
use App\Models\VehicleType;
use App\Models\Vendor;
use App\Services\Detention\DetentionCalculator;
use App\Services\Jobs\LrVehicleLink;
use App\Services\Jobs\MilestoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class JobVehicleController extends Controller
{
    public function __construct(
        private MilestoneService $milestones,
        private DetentionCalculator $detention,
        private LrVehicleLink $lrLink
    ) {
    }

    /** Live board of everything on the move, with the last milestone reached. */
    /**
     * Vehicle Movement Status: every vehicle on the move, to follow (a table) or to update (cards, easy on a phone),
     * newest first or longest without an update first. It replaced the separate Milestone Updates page, so it opens for
     * anyone who may see vehicles or record milestones.
     */
    public function board(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('vehicles.view') || $user->can('milestones.view'), 403);

        $view = in_array($request->input('view'), ['table', 'cards'], true) ? $request->input('view') : null; // null: by screen size
        $sort = $request->input('sort') === 'stale' ? 'stale' : 'newest';

        $vehicles = JobVehicle::query()
            ->tap(fn ($scoped) => \App\Support\JobScope::apply($scoped, $user, 'job_id'))
            ->with(['job.customer', 'job.tradeLane', 'vehicleType', 'transporter', 'milestones.templateItem', 'detention'])
            // Any part of the vehicle number (or its transhipment vehicle) or of the job number, the same way for both:
            // spaces are ignored, and in a job number the "/" too. So "512", "WB 23" and "BOXN22114" find their vehicle,
            // and "SLRE2627/0001", "SLRE 2627", "SLRE26270001", "2627 0001" or "0001" find the job's.
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->input('q'));
                $vehicle = \App\Support\Search::contains(strtoupper(preg_replace('/\s+/', '', $term)));
                $jobNo = \App\Support\Search::contains(strtoupper(preg_replace('/[\s\/]+/', '', $term)));
                $q->where(fn ($w) => $w->whereRaw("UPPER(REPLACE(vehicle_no, ' ', '')) LIKE ?", [$vehicle])
                    ->orWhereRaw("UPPER(REPLACE(COALESCE(transhipment_vehicle_no, ''), ' ', '')) LIKE ?", [$vehicle])
                    ->orWhereHas('job', fn ($j) => $j->whereRaw("UPPER(REPLACE(REPLACE(job_no, '/', ''), ' ', '')) LIKE ?", [$jobNo])));
            })
            ->when(
                $request->filled('status'),
                fn ($q) => $q->where('status', $request->input('status')),
                fn ($q) => $q->whereIn('status', \App\Models\JobVehicle::MOVING_STATUSES)
            )
            ->when($sort === 'stale', fn ($q) => $q->orderBy('updated_at'), fn ($q) => $q->latest('id'))
            ->paginate(\App\Support\Pager::size(30))
            ->withQueryString();

        return view('vehicles.board', compact('vehicles', 'view', 'sort'));
    }

    public function create(Request $request, Job $job): View
    {
        $this->authorize('vehicles.create');

        return view('vehicles.create', [
            'job' => $job,
            'jobVehicle' => new JobVehicle(['weight_type' => 'MTS', 'status' => 'planned']),
            'vehicleTypes' => VehicleType::where('is_active', true)->orderBy('name')->get(),
            'transporters' => Vendor::transporters()->where('is_active', true)->orderBy('name')->get(),
            'drivers' => Driver::where('is_active', true)->orderBy('name')->get(),
            'fleet' => Vehicle::where('is_active', true)->orderBy('vehicle_no')->get(),
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('vehicles.create');

        $data = $this->validated($request, null, $job);

        DB::transaction(function () use ($job, $data) {
            $vehicle = $job->vehicles()->create($data);

            // Stamping the chain immediately is what makes the vehicle
            // trackable from the moment it is added.
            $this->milestones->applyToVehicle($vehicle);

            $this->lrLink->syncFromVehicle($vehicle);

            $job->update(['no_of_vehicles' => $job->vehicles()->count()]);
        });

        return redirect()->route('jobs.show', $job)->with('success', \App\Support\UnitLabels::title($job->operation_type) . ' added and milestone chain applied.');
    }

    /**
     * Several wagons, containers or consignments at once, one number per line: a rake can carry forty wagons.
     * Each gets its milestone chain straight away, like a unit added one by one. Numbers already on the job are
     * skipped. Road trucks are not added here: they come in through their LR.
     */
    public function bulkStore(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('vehicles.create');
        abort_if($job->isClosed(), 403, 'A closed job cannot take more units.');

        if ($job->operation_type === 'road') {
            return back()->with('error', 'Road trucks are added through their LR: use Add LR.');
        }

        $data = $request->validate([
            'numbers' => ['required', 'string', 'max:10000'],
            'vehicle_type_id' => ['nullable', 'exists:vehicle_types,id'],
            'vehicle_size' => ['nullable', 'string', 'max:40'],
            'unit_ref' => ['nullable', 'string', 'max:60'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'weight_type' => ['required', 'in:KGS,MTS'],
        ], ['numbers.required' => 'Enter at least one number, one per line.']);

        // One per line (commas and semicolons work too); spaces inside a number are dropped, case is unified.
        $numbers = collect(preg_split('/[\r\n,;]+/', $data['numbers']))
            ->map(fn ($n) => strtoupper(preg_replace('/\s+/', '', $n)))
            ->filter()
            ->unique()
            ->values();

        if ($numbers->count() > 200) {
            return back()->withInput()->withErrors(['numbers' => 'Add at most 200 at a time.']);
        }

        $existing = $job->vehicles()->pluck('vehicle_no')->map(fn ($n) => strtoupper($n))->all();
        $new = $numbers->reject(fn ($n) => in_array($n, $existing, true));

        DB::transaction(function () use ($job, $new, $data) {
            foreach ($new as $number) {
                $unit = $job->vehicles()->create([
                    'vehicle_no' => $number,
                    'vehicle_type_id' => $data['vehicle_type_id'] ?? null,
                    'vehicle_size' => $data['vehicle_size'] ?? null,
                    'unit_ref' => $data['unit_ref'] ?? null,
                    'weight' => $data['weight'] ?? null,
                    'weight_type' => $data['weight_type'],
                    'status' => 'planned',
                ]);
                $this->milestones->applyToVehicle($unit);
            }

            $job->update(['no_of_vehicles' => $job->vehicles()->count()]);
        });

        $labels = \App\Support\UnitLabels::for($job->operation_type);
        $skipped = $numbers->count() - $new->count();

        return redirect()->route('jobs.show', $job)->with('success', $new->count() . " {$labels['plural']} added, each with its milestone chain."
            . ($skipped ? " {$skipped} already on the job, skipped." : ''));
    }

    public function edit(Request $request, JobVehicle $vehicle): View
    {
        $this->authorize('vehicles.edit');

        $vehicle->load(['parkingEntries.port', 'parkingEntries.vendor']);

        return view('vehicles.edit', [
            'job' => $vehicle->job,
            'jobVehicle' => $vehicle,
            'vehicleTypes' => VehicleType::where('is_active', true)->orderBy('name')->get(),
            'transporters' => Vendor::transporters()->where('is_active', true)->orderBy('name')->get(),
            'drivers' => Driver::where('is_active', true)->orderBy('name')->get(),
            'fleet' => Vehicle::where('is_active', true)->orderBy('vehicle_no')->get(),
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            // Kalitala, CWC and the border posts double as parking yards.
            'parkingYards' => Port::whereIn('type', ['parking_yard', 'land_border'])
                ->where('is_active', true)->orderBy('name')->get(),
            'parkingVendors' => Vendor::where('is_parking_vendor', true)
                ->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, JobVehicle $vehicle): RedirectResponse
    {
        $this->authorize('vehicles.edit');

        $vehicle->update($this->validated($request, $vehicle));
        $this->lrLink->syncFromVehicle($vehicle->fresh());

        // Vehicle type feeds rule resolution, so detention is refreshed.
        $this->detention->calculateForVehicle($vehicle->fresh(['milestones.templateItem', 'job', 'vehicleType']));

        return redirect()->route('jobs.show', $vehicle->job_id)->with('success', 'Vehicle updated.');
    }

    public function destroy(Request $request, JobVehicle $vehicle): RedirectResponse
    {
        $this->authorize('vehicles.delete');

        $jobId = $vehicle->job_id;
        $vehicle->delete();

        Job::find($jobId)?->update(['no_of_vehicles' => JobVehicle::where('job_id', $jobId)->count()]);

        return redirect()->route('jobs.show', $jobId)->with('success', \App\Support\UnitLabels::title(Job::find($jobId)?->operation_type) . ' removed.');
    }

    private function validated(Request $request, ?JobVehicle $vehicle = null, ?Job $job = null): array
    {
        $mode = ($vehicle?->job ?? $job)?->operation_type;

        $data = $request->validate([
            'vehicle_id' => ['nullable', 'exists:vehicles,id'],
            // A sea container number must pass the ISO 6346 check digit: a mistyped one is a costly amendment later.
            'vehicle_no' => ['required', 'string', 'max:40', function ($attribute, $value, $fail) use ($mode) {
                if ($mode === 'sea' && ! \App\Support\Iso6346::valid((string) $value)) {
                    $fail('That is not a valid container number. It should be four letters (the last being U, J or Z), six digits and a check digit, for example MSKU0000000. Check it against the container.');
                }
            }],
            'seal_no' => ['nullable', 'string', 'max:40'],
            'unit_ref' => ['nullable', 'string', 'max:60'],
            'equipment_out_on' => ['nullable', 'date'],
            'equipment_in_on' => ['nullable', 'date', 'after_or_equal:equipment_out_on'],
            'depot_name' => ['nullable', 'string', 'max:191'],
            'transhipment_vehicle_no' => ['nullable', 'string', 'max:40'],
            'vehicle_type_id' => ['nullable', 'exists:vehicle_types,id'],
            'vehicle_size' => ['nullable', 'string', 'max:30'],
            'transporter_id' => ['nullable', 'exists:vendors,id'],
            'driver_id' => ['nullable', 'exists:drivers,id'],
            'driver_name' => ['nullable', 'string', 'max:191'],
            'driver_mobile' => ['nullable', 'string', 'max:30'],
            'driver_licence_no' => ['nullable', 'string', 'max:40'],
            'rc_book_no' => ['nullable', 'string', 'max:40'],
            'owner_pan' => ['nullable', 'string', 'max:20'],
            'weight' => ['nullable', 'numeric', 'min:0'],
            'weight_type' => ['required', 'in:KGS,MTS'],
            'no_of_packages' => ['nullable', 'integer', 'min:0'],
            // lr_no / lr_date are not taken from this form: an LR number is only ever issued
            // automatically by the LR form, which stamps it onto the vehicle.
            'cn_no' => ['nullable', 'string', 'max:60'],
            'cn_date' => ['nullable', 'date'],
            'way_bill_no' => ['nullable', 'string', 'max:60'],
            'way_bill_valid_until' => ['nullable', 'date'],
            'kt_entry_serial_no' => ['nullable', 'string', 'max:60'],
            'loading_point_id' => ['nullable', 'exists:locations,id'],
            'delivery_point_id' => ['nullable', 'exists:locations,id'],
            'status' => ['required', 'in:planned,placed,loaded,in_transit,at_border,delivered,cancelled'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        // Equipment detention is a sea-container matter only.
        return $mode === 'sea' ? $data : array_diff_key($data, array_flip(['equipment_out_on', 'equipment_in_on', 'depot_name']));
    }
}
