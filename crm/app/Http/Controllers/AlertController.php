<?php

namespace App\Http\Controllers;

use App\Models\Driver;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\Vehicle;
use App\Services\Detention\DetentionCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Two "act before it costs money" lists: vehicles whose free detention time is
 * about to run out, and fleet paperwork (vehicle and driver documents) that is
 * expired or about to expire.
 */
class AlertController extends Controller
{
    /** Vehicle documents and the label shown for each. */
    public const VEHICLE_DOCUMENTS = [
        'rc_expiry' => 'Registration (RC)',
        'insurance_expiry' => 'Insurance',
        'fitness_expiry' => 'Fitness certificate',
        'permit_expiry' => 'Permit',
        'puc_expiry' => 'Pollution (PUC)',
    ];

    public function __construct(private DetentionCalculator $calculator)
    {
    }

    /**
     * Vehicles whose detention clock is running. "Due" means the free days are used up
     * within the warning window; "over" means detention is already accruing.
     */
    public function detention(Request $request): View
    {
        $this->authorize('detention.view');

        $window = max(0, min(10, (int) $request->input('window', 1)));
        $visibleJobIds = $request->user()->isOperationScoped() ? Job::query()->visibleTo($request->user())->select('id') : null;

        $rows = JobVehicle::query()
            ->when($visibleJobIds, fn ($q) => $q->whereIn('job_id', $visibleJobIds))
            ->detentionRunning()
            ->with(['job.customer', 'transporter', 'milestones.templateItem', 'vehicleType'])
            ->get()
            ->map(function (JobVehicle $vehicle) {
                $status = $this->calculator->runningStatus($vehicle);

                return $status ? ['vehicle' => $vehicle] + $status : null;
            })
            ->filter()
            ->map(function (array $row) use ($window) {
                $row['state'] = match (true) {
                    ! $row['has_rule'] => 'no_rule',
                    $row['days_left'] < 0 => 'over',
                    $row['days_left'] <= $window => 'due',
                    default => 'ok',
                };

                return $row;
            });

        $counts = $rows->countBy('state');

        if ($request->input('show') !== 'all') {
            $rows = $rows->whereIn('state', ['over', 'due', 'no_rule']);
        }

        return view('alerts.detention', [
            'rows' => $rows->sortBy('days_left')->values(),
            'counts' => $counts,
            'window' => $window,
            'exposure' => $rows->where('state', 'over')->sum('billable_so_far'),
        ]);
    }

    /** Vehicle and driver documents expired or expiring within the chosen number of days. */
    public function fleet(Request $request): View
    {
        $this->authorize('vehicles.view');

        $days = in_array((int) $request->input('days'), [15, 30, 60, 90], true) ? (int) $request->input('days') : 30;
        $today = Carbon::today();
        $cutoff = $today->copy()->addDays($days);

        $items = collect();

        foreach (Vehicle::where('is_active', true)->get() as $vehicle) {
            foreach (self::VEHICLE_DOCUMENTS as $column => $label) {
                if ($vehicle->{$column} && $vehicle->{$column}->lte($cutoff)) {
                    $items->push($this->item('Vehicle', $vehicle->vehicle_no, $label, $vehicle->{$column}, $today, route('masters.edit', ['vehicles', $vehicle->id])));
                }
            }
        }

        foreach (Driver::where('is_active', true)->get() as $driver) {
            if ($driver->licence_expiry && $driver->licence_expiry->lte($cutoff)) {
                $items->push($this->item('Driver', $driver->name, 'Driving licence', $driver->licence_expiry, $today, route('masters.edit', ['drivers', $driver->id])));
            }
        }

        $items = $items->sortBy('days_left')->values();

        return view('alerts.fleet', [
            'items' => $items,
            'days' => $days,
            'expired' => $items->where('days_left', '<', 0)->count(),
        ]);
    }

    private function item(string $kind, string $subject, string $document, Carbon $expires, Carbon $today, string $url): array
    {
        return [
            'kind' => $kind,
            'subject' => $subject,
            'document' => $document,
            'expires' => $expires,
            'days_left' => (int) $today->diffInDays($expires, false),
            'url' => $url,
        ];
    }
}
