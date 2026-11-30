<?php

namespace App\Http\Controllers;

use App\Models\DetentionEntry;
use App\Models\Job;
use App\Services\Detention\DetentionCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DetentionController extends Controller
{
    public function __construct(private DetentionCalculator $calculator)
    {
    }

    public function index(Request $request): View
    {

        $base = \App\Support\JobScope::apply(DetentionEntry::query(), $request->user());

        $entries = (clone $base)
            ->with(['job.customer', 'jobVehicle.vehicleType', 'jobVehicle.transporter', 'payableRule', 'billableRule'])
            ->when($request->filled('q'), fn ($q) => $q->whereHas(
                'jobVehicle',
                fn ($v) => $v->where('vehicle_no', 'like', \App\Support\Search::prefix($request->input('q')))
            ))
            ->when($request->input('only') === 'margin_negative', fn ($q) => $q->where('detention_margin', '<', 0))
            ->when($request->input('only') === 'overridden', fn ($q) => $q->where('is_overridden', true))
            ->latest('clock_end_date')
            ->paginate(\App\Support\Pager::size(25))
            ->withQueryString();

        return view('detention.index', [
            'entries' => $entries,
            'totalBillable' => (clone $base)->sum('billable_total'),
            'totalPayable' => (clone $base)->sum('payable_total'),
            'totalMargin' => (clone $base)->sum('detention_margin'),
            'vehicleCount' => (clone $base)->count(),
        ]);
    }

    public function show(Request $request, DetentionEntry $detention): View
    {
        $detention->load(['job.customer', 'jobVehicle.milestones', 'jobVehicle.vehicleType', 'payableRule', 'billableRule', 'approver']);

        return view('detention.show', compact('detention'));
    }

    /** Recomputing is always available; it never overwrites an approved override. */
    public function recalculate(Request $request, DetentionEntry $detention): RedirectResponse
    {
        $this->authorize('detention.edit');

        if ($detention->is_overridden) {
            return back()->with('warning', 'This entry is manually overridden. Clear the override before recalculating.');
        }

        $this->calculator->calculateForVehicle(
            $detention->jobVehicle->fresh(['milestones.templateItem', 'job', 'vehicleType'])
        );

        return back()->with('success', 'Detention recalculated from the recorded milestone dates.');
    }

    /** A manual figure needs a reason and a Finance or Admin approver. */
    public function override(Request $request, DetentionEntry $detention): RedirectResponse
    {
        $this->authorize('detention.approve');

        $data = $request->validate([
            'payable_total' => ['required', 'numeric', 'min:0'],
            'billable_total' => ['required', 'numeric', 'min:0'],
            'override_reason' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $margin = $data['billable_total'] - $data['payable_total'];

        $detention->update([
            'payable_total' => $data['payable_total'],
            'billable_total' => $data['billable_total'],
            'detention_margin' => $margin,
            'detention_margin_percent' => $data['billable_total'] > 0
                ? round($margin / $data['billable_total'] * 100, 4)
                : 0,
            'is_overridden' => true,
            'override_reason' => $data['override_reason'],
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Detention override recorded.');
    }

    public function clearOverride(Request $request, DetentionEntry $detention): RedirectResponse
    {
        $this->authorize('detention.approve');

        $detention->update([
            'is_overridden' => false,
            'override_reason' => null,
            'approved_by' => null,
            'approved_at' => null,
        ]);

        $this->calculator->calculateForVehicle(
            $detention->jobVehicle->fresh(['milestones.templateItem', 'job', 'vehicleType'])
        );

        return back()->with('success', 'Override cleared and detention recalculated.');
    }
}
