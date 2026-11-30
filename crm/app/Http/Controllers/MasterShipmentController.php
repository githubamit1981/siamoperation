<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\MasterShipment;
use App\Models\Port;
use App\Models\Vendor;
use App\Services\Jobs\MasterShipments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** Master bills (MBL / MAWB) and the house jobs travelling under each. */
class MasterShipmentController extends Controller
{
    public function __construct(private readonly MasterShipments $masters)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('jobs.view');

        $rows = MasterShipment::query()->visibleTo($request->user())->withCount('jobs')->with(['portOfLoading', 'portOfDischarge'])
            ->when($request->filled('mode'), fn ($q) => $q->where('mode', $request->input('mode')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('master_no', 'like', '%' . $request->input('q') . '%')->orWhere('vessel_name', 'like', '%' . $request->input('q') . '%')))
            ->latest('id')->paginate(25)->withQueryString();

        return view('master-shipments.index', ['rows' => $rows]);
    }

    public function create(Request $request): View
    {
        $this->authorize('jobs.create');

        return view('master-shipments.form', $this->formData($request, new MasterShipment(['mode' => $this->modes($request)[0] ?? 'sea', 'status' => 'open'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('jobs.create');

        $master = MasterShipment::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return redirect()->route('master-shipments.show', $master)->with('success', "Master {$master->master_no} created. Add the house shipments below.");
    }

    public function show(Request $request, MasterShipment $master): View
    {
        $this->authorize('jobs.view');
        $this->guard($request, $master);

        $master->load(['jobs.customer', 'carrier', 'portOfLoading', 'portOfDischarge']);

        return view('master-shipments.show', [
            'master' => $master, 'totals' => $this->masters->totals($master),
            'eligible' => Job::query()->visibleTo($request->user())->where('operation_type', $master->mode)->whereNull('master_shipment_id')
                ->whereNotIn('status', ['cancelled', 'closed'])->with('customer')->latest('id')->limit(200)->get(),
        ]);
    }

    public function edit(Request $request, MasterShipment $master): View
    {
        $this->authorize('jobs.edit');
        $this->guard($request, $master);

        return view('master-shipments.form', $this->formData($request, $master));
    }

    public function update(Request $request, MasterShipment $master): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->guard($request, $master);

        $data = $this->validated($request, $master);
        abort_if($data['mode'] !== $master->mode && $master->jobs()->exists(), 422, 'The mode cannot change while house shipments are attached.');

        $master->update($data);
        $count = $this->masters->syncJobs($master->fresh());

        return redirect()->route('master-shipments.show', $master)->with('success', 'Master saved' . ($count ? " and passed to {$count} house " . ($count === 1 ? 'shipment' : 'shipments') : '') . '.');
    }

    public function destroy(Request $request, MasterShipment $master): RedirectResponse
    {
        $this->authorize('jobs.delete');
        $this->guard($request, $master);

        if ($master->jobs()->exists()) {
            return back()->with('error', 'Take the house shipments off this master before deleting it.');
        }

        $master->delete();

        return redirect()->route('master-shipments.index')->with('success', 'Master deleted.');
    }

    public function attach(Request $request, MasterShipment $master): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->guard($request, $master);

        $data = $request->validate(['job_id' => ['required', 'exists:jobs,id']]);
        $job = Job::query()->visibleTo($request->user())->findOrFail($data['job_id']);

        try {
            $this->masters->attach($master, $job);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$job->job_no} added under {$master->master_no}.");
    }

    public function detach(Request $request, MasterShipment $master, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->guard($request, $master);
        abort_unless($job->master_shipment_id === $master->id, 404);

        $this->masters->detach($job);

        return back()->with('success', "{$job->job_no} taken off {$master->master_no}.");
    }

    private function guard(Request $request, MasterShipment $master): void
    {
        abort_unless(MasterShipment::query()->visibleTo($request->user())->whereKey($master->id)->exists(), 404);
    }

    /** @return array<int, string> */
    private function modes(Request $request): array
    {
        $user = $request->user();
        $all = array_keys(MasterShipment::MODES);

        return $user->isOperationScoped() ? array_values(array_intersect($all, $user->allowedOperationTypes())) : $all;
    }

    private function formData(Request $request, MasterShipment $master): array
    {
        return [
            'master' => $master, 'modes' => $this->modes($request),
            'carriers' => Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'ports' => Port::where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']),
        ];
    }

    private function validated(Request $request, ?MasterShipment $master = null): array
    {
        $data = $request->validate([
            'master_no' => ['required', 'string', 'max:60', Rule::unique('master_shipments', 'master_no')->where('mode', $request->input('mode'))->ignore($master?->id)],
            'mode' => ['required', Rule::in($this->modes($request))],
            'carrier_id' => ['nullable', 'exists:vendors,id'],
            'carrier_name' => ['nullable', 'string', 'max:191'],
            'vessel_name' => ['nullable', 'string', 'max:191'],
            'voyage_no' => ['nullable', 'string', 'max:60'],
            'port_of_loading_id' => ['nullable', 'exists:ports,id'],
            'port_of_discharge_id' => ['nullable', 'exists:ports,id'],
            'etd' => ['nullable', 'date'],
            'eta' => ['nullable', 'date', 'after_or_equal:etd'],
            'cut_off_on' => ['nullable', 'date'],
            'status' => ['required', Rule::in(array_keys(MasterShipment::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ]);

        // The carrier chosen from the list also names it on the jobs and the documents.
        if (! empty($data['carrier_id']) && blank($data['carrier_name'] ?? null)) {
            $data['carrier_name'] = Vendor::whereKey($data['carrier_id'])->value('name');
        }

        $data['remarks'] = isset($data['remarks']) ? strip_tags($data['remarks']) : null;

        return $data;
    }
}
