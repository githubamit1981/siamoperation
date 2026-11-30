<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\ParkingEntry;
use App\Models\ParkingRate;
use App\Models\Port;
use App\Models\Vendor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kalitala and CWC parking: entry and exit per vehicle, the slip number, and
 * what the parking vendor charged (scope F-VEH-07).
 *
 * The client's own sheet records the charge against a named parking vendor
 * rather than deriving it from a slab, so the amount is entered and the rate
 * card is only used to suggest a figure.
 */
class ParkingController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('parking.view');

        $entries = ParkingEntry::query()
            ->whereHas('jobVehicle', fn ($q) => \App\Support\JobScope::apply($q, $request->user(), 'job_id'))
            ->with(['jobVehicle.job.customer', 'port', 'vendor'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('slip_no', 'like', \App\Support\Search::prefix($request->input('q')))
                ->orWhereHas('jobVehicle', fn ($v) => $v->where('vehicle_no', 'like', \App\Support\Search::prefix($request->input('q'))))))
            ->when($request->filled('port_id'), fn ($q) => $q->where('port_id', $request->input('port_id')))
            ->latest('entry_date')
            ->latest('id')
            ->paginate(\App\Support\Pager::size(30))
            ->withQueryString();

        $yards = Port::whereIn('type', ['parking_yard', 'land_border'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('parking.index', [
            'entries' => $entries,
            'yards' => $yards,
            'vendors' => Vendor::where('is_parking_vendor', true)->where('is_active', true)->orderBy('name')->get(),
            'totalAmount' => ParkingEntry::whereHas(
                'jobVehicle',
                fn ($q) => \App\Support\JobScope::apply($q, $request->user(), 'job_id')
            )->sum('amount'),
        ]);
    }

    public function store(Request $request, JobVehicle $vehicle): RedirectResponse
    {
        $this->authorize('parking.create');

        $data = $request->validate([
            'port_id' => ['required', 'exists:ports,id'],
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'slip_no' => ['nullable', 'string', 'max:60'],
            'entry_date' => ['required', 'date'],
            'exit_date' => ['nullable', 'date', 'after_or_equal:entry_date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'is_billable' => ['nullable', 'boolean'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $data['is_billable'] = $request->boolean('is_billable');

        $vehicle->parkingEntries()->create($data);

        return back()->with('success', 'Parking entry recorded.');
    }

    public function update(Request $request, ParkingEntry $parking): RedirectResponse
    {
        $this->authorize('parking.edit');

        $data = $request->validate([
            'exit_date' => ['nullable', 'date', 'after_or_equal:entry_date'],
            'amount' => ['required', 'numeric', 'min:0'],
            'slip_no' => ['nullable', 'string', 'max:60'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        $parking->update($data);

        return back()->with('success', 'Parking entry updated.');
    }

    public function destroy(ParkingEntry $parking): RedirectResponse
    {
        $this->authorize('parking.delete');

        $parking->delete();

        return back()->with('success', 'Parking entry removed.');
    }

    /** Suggests a charge from the rate card for the yard and vehicle type. */
    public function suggestRate(Request $request): array
    {
        $rate = ParkingRate::where('port_id', $request->input('port_id'))
            ->where(fn ($q) => $q->where('vehicle_type_id', $request->input('vehicle_type_id'))->orWhereNull('vehicle_type_id'))
            ->where('is_active', true)
            ->orderByDesc('vehicle_type_id')
            ->first();

        $days = max(1, (int) $request->input('days', 1));

        return [
            'rate_per_day' => (float) ($rate?->rate_per_day ?? 0),
            'suggested' => round((float) ($rate?->rate_per_day ?? 0) * $days, 2),
        ];
    }
}
