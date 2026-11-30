<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Portal\Concerns\ScopesToCustomer;
use App\Models\Job;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * Shipment tracking for customers: find a shipment by any number they know (job, LR, truck or container, their order,
 * SB/BE), follow it on a tracking page, and share a read-only, time-limited tracking link with their own buyer.
 * The shared page shows the movement only: no invoices, references or anything else of the account.
 */
class CustomerTrackingController extends Controller
{
    use ScopesToCustomer;

    /** How long a shared tracking link works. */
    public const SHARE_DAYS = 14;

    public function index(Request $request): View|RedirectResponse
    {
        $term = trim((string) $request->input('q'));
        $results = collect();

        if ($term !== '') {
            $results = $this->jobs($this->customerId($request))
                ->where(fn ($w) => $w
                    ->where('job_no', 'like', "%{$term}%")
                    ->orWhere('customer_order_no', 'like', "%{$term}%")
                    ->orWhere('sb_no', 'like', "%{$term}%")
                    ->orWhere('be_no', 'like', "%{$term}%")
                    ->orWhereHas('vehicles', fn ($v) => $v->where('vehicle_no', 'like', "%{$term}%")->orWhere('lr_no', 'like', "%{$term}%")))
                ->with(['vehicles.milestones', 'invoices', 'loadingPoint', 'deliveryPoint'])
                ->latest('job_date')->limit(20)->get();

            // One match: straight to its tracking page.
            if ($results->count() === 1) {
                return redirect()->route('portal.track.show', $results->first()->id);
            }
        }

        return view('portal.customer.track', [
            'term' => $term,
            'results' => $results,
            'moving' => $term === '' ? $this->jobs($this->customerId($request))->open()
                ->with(['vehicles.milestones', 'invoices', 'loadingPoint', 'deliveryPoint'])->latest('job_date')->limit(12)->get() : collect(),
        ]);
    }

    public function show(Request $request, int $job): View
    {
        $found = $this->jobs($this->customerId($request))
            ->with(['vehicles.milestones.location', 'vehicles.vehicleType', 'invoices', 'loadingPoint', 'deliveryPoint', 'transhipmentPoint', 'consignee'])
            ->findOrFail($job);

        return view('portal.customer.tracking', ['job' => $found, 'public' => false]);
    }

    /** A read-only link the customer can send to their buyer or consignee. */
    public function share(Request $request, int $job): JsonResponse
    {
        $found = $this->ownJob($request, $job);
        $until = now()->addDays(self::SHARE_DAYS);

        return response()->json([
            'url' => URL::temporarySignedRoute('tracking.public', $until, ['job' => $found->id]),
            'expires' => $until->format('d M Y'),
        ]);
    }

    /** What the shared link opens: the movement only, for whoever holds the link, until it expires. */
    public function publicShow(int $job): View
    {
        $found = Job::with(['vehicles.milestones.location', 'vehicles.vehicleType', 'invoices', 'loadingPoint', 'deliveryPoint', 'transhipmentPoint'])
            ->findOrFail($job);

        return view('portal.public-tracking', ['job' => $found, 'public' => true]);
    }
}
