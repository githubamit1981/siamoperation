<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\JobVehicle;
use App\Models\Role;
use App\Models\VendorBill;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A transporter's own view: the trips assigned to them and what has been billed and paid. Read only. */
class TransporterPortalController extends Controller
{
    public function home(Request $request): View
    {
        $vendorId = $this->vendorId($request);

        return view('portal.transporter.home', [
            'activeTrips' => $this->trips($vendorId)->whereNotIn('status', ['delivered', 'cancelled'])->count(),
            'completed' => $this->trips($vendorId)->where('status', 'delivered')->count(),
            'unpaid' => $this->bills($vendorId)->whereIn('status', ['approved', 'part_paid'])->get()->sum(fn (VendorBill $b) => $b->balanceDue()),
            'recent' => $this->trips($vendorId)->with(['job', 'milestones'])->latest('id')->limit(6)->get(),
        ]);
    }

    public function trips_index(Request $request): View
    {
        $trips = $this->trips($this->vendorId($request))
            ->with(['job.loadingPoint', 'job.deliveryPoint', 'milestones'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w
                ->where('vehicle_no', 'like', '%' . $request->input('q') . '%')
                ->orWhere('lr_no', 'like', '%' . $request->input('q') . '%')))
            ->when($request->input('show') === 'active', fn ($q) => $q->whereNotIn('status', ['delivered', 'cancelled']))
            ->latest('id')
            ->paginate(\App\Support\Pager::size(20))
            ->withQueryString();

        return view('portal.transporter.trips', compact('trips'));
    }

    public function bills_index(Request $request): View
    {
        $bills = $this->bills($this->vendorId($request))->with('job')->latest('bill_date')->latest('id')
            ->paginate(\App\Support\Pager::size(20))->withQueryString();

        return view('portal.transporter.bills', compact('bills'));
    }

    private function vendorId(Request $request): int
    {
        $id = $request->user()->vendor_id;

        abort_if($id === null || $request->user()->role?->slug !== Role::TRANSPORTER, 403, 'This login is not linked to a transporter.');

        return (int) $id;
    }

    private function trips(int $vendorId)
    {
        return JobVehicle::query()->where('transporter_id', $vendorId);
    }

    /** Only bills that have been submitted for approval or later; a draft is internal. */
    private function bills(int $vendorId)
    {
        return VendorBill::query()->where('vendor_id', $vendorId)->whereNotIn('status', ['draft']);
    }
}
