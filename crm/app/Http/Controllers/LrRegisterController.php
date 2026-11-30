<?php

namespace App\Http\Controllers;

use App\Models\BillingEntity;
use App\Models\Job;
use App\Models\JobVehicle;
use App\Models\LrRegister;
use App\Services\Jobs\LrVehicleLink;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * The Lorry Receipt: both the stationery control register (which serials exist
 * and who holds them) and the consignment note itself, printed to match the
 * client's own form.
 */
class LrRegisterController extends Controller
{
    public function __construct(private LrVehicleLink $vehicleLink)
    {
    }

    public function index(Request $request): View
    {
        $this->authorize('lr.view');

        $entries = LrRegister::query()
            ->with(['issuedTo', 'jobVehicle.job.customer', 'billingEntity'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = trim($request->input('q'));

                // LR and vehicle numbers and party names from the start: each has an index (see Search).
                $like = \App\Support\Search::prefix($term);
                $query->where(fn ($q) => $q->where('lr_no', 'like', $like)
                    ->orWhere('vehicle_no', 'like', $like)
                    ->orWhere('consignor_name', 'like', $like)
                    ->orWhere('consignee_name', 'like', $like));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            // Opened from a job page: only that job's LRs.
            ->when($request->filled('job_id'), fn ($q) => $q->where('job_id', $request->integer('job_id')))
            ->orderByDesc('lr_date')
            ->orderByDesc('serial_no')
            ->orderByDesc('id')
            ->paginate(\App\Support\Pager::size(30))
            ->withQueryString();

        return view('lr.index', [
            'forJob' => $request->filled('job_id') ? \App\Models\Job::query()->visibleTo($request->user())->find($request->integer('job_id'), ['id', 'job_no', 'status']) : null,
            'entries' => $entries,
            'counts' => LrRegister::select('status', DB::raw('COUNT(*) AS total'))
                ->groupBy('status')
                ->pluck('total', 'status'),
        ]);
    }

    /**
     * The consignment-note form. A vehicle can be passed in, in which case the
     * job, route and cargo details are pre-filled so nothing is re-keyed.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $this->authorize('lr.create');

        $vehicle = $request->filled('job_vehicle_id')
            ? JobVehicle::with(['job.customer', 'job.consignee', 'job.loadingPoint', 'job.deliveryPoint', 'job.cargo'])
                ->find($request->input('job_vehicle_id'))
            : null;

        // A truck that already has an LR number continues on that LR rather than taking a second number.
        if ($vehicle && ($existing = LrRegister::where('job_vehicle_id', $vehicle->id)->where('status', '!=', 'cancelled')->first())) {
            return redirect()->route('lr.edit', $existing)
                ->with('info', "Vehicle {$vehicle->vehicle_no} already has LR {$existing->lr_no}. Complete that one.");
        }

        // "Add LR" on a road job's page: the LR starts from that job, and a new truck is added to it on save.
        $job = ! $vehicle && $request->filled('job_id') ? $this->roadJobFor($request, $request->integer('job_id')) : null;

        $lr = new LrRegister($this->prefillFrom($vehicle, $job));

        return view('lr.form', $this->formData($job) + [
            'lr' => $lr,
            'vehicle' => $vehicle,
            'forJob' => $job,
            'nextLrNo' => LrRegister::previewNumber(old('lr_date', $lr->lr_date)),
        ]);
    }

    /**
     * The job details for a vehicle picked on the new-LR form. When the truck already has an
     * LR, that LR is named instead, since one truck carries one LR.
     */
    public function vehicleDetails(JobVehicle $vehicle): \Illuminate\Http\JsonResponse
    {
        $this->authorize('lr.create');

        $existing = LrRegister::where('job_vehicle_id', $vehicle->id)->where('status', '!=', 'cancelled')->first();

        return response()->json([
            'fields' => array_filter($this->fromVehicle($vehicle), fn ($v) => $v !== null && $v !== ''),
            'existing' => $existing ? ['lr_no' => $existing->lr_no, 'edit_url' => route('lr.edit', $existing)] : null,
        ]);
    }

    /** The number a new LR on this date would get, for the form to show as the date changes. */
    public function nextNumber(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorize('lr.create');

        $date = $request->validate(['date' => ['required', 'date']])['date'];

        return response()->json(['lr_no' => LrRegister::previewNumber($date)]);
    }

    /** While an admin types a corrected LR number: is it free? (The save checks again; this only warns early.) */
    public function checkNumber(Request $request): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $number = preg_replace('/\s+/', '', (string) $request->input('lr_no'));
        $taken = $number !== '' ? LrRegister::where('lr_no', $number)->whereKeyNot($request->integer('except'))->first(['id', 'lr_no', 'status']) : null;

        return response()->json([
            'available' => $number !== '' && ! $taken,
            'message' => $number === '' ? 'Enter an LR number.'
                : ($taken ? "LR {$number} is already used" . ($taken->status === 'cancelled' ? ' (by a cancelled LR)' : '') . '. Choose a different number.' : "LR {$number} is free."),
        ]);
    }

    public function store2(Request $request): RedirectResponse
    {
        $this->authorize('lr.create');

        return $this->saveDocument($request, new LrRegister());
    }

    public function edit(LrRegister $lr): View
    {
        $this->authorize('lr.edit');

        abort_if($lr->status === 'cancelled', 403, 'A cancelled LR cannot be edited.');

        return view('lr.form', $this->formData(null, $lr->jobVehicle) + ['lr' => $lr, 'vehicle' => $lr->jobVehicle]);
    }

    public function update(Request $request, LrRegister $lr): RedirectResponse
    {
        $this->authorize('lr.edit');

        abort_if($lr->status === 'cancelled', 403);

        return $this->saveDocument($request, $lr);
    }

    public function show(LrRegister $lr): View
    {
        $this->authorize('lr.view');

        $lr->load(['billingEntity', 'jobVehicle.job.customer', 'jobVehicle.vehicleType', 'issuedTo', 'transporter', 'indentedVehicleType', 'cargo', 'incoterm']);

        return view('lr.show', compact('lr'));
    }

    /** On-screen preview of the printed form. */
    public function print(Request $request, LrRegister $lr): View
    {
        $this->authorize('lr.view');

        return view('lr.print', $this->printData($lr, $request->input('copy', 'consignor')));
    }

    /** The same form rendered to a downloadable PDF. */
    public function pdf(Request $request, LrRegister $lr): Response
    {
        $this->authorize('lr.view');

        $pdf = Pdf::loadView('lr.print', $this->printData($lr, $request->input('copy', 'consignor')))
            ->setPaper('a4', 'landscape');

        $filename = 'LR ' . str_replace(['/', '\\'], '-', $lr->lr_no) . '.pdf';

        // `stream` shows it in the viewer; `download` saves it straight away.
        return $request->boolean('inline')
            ? $pdf->stream($filename)
            : $pdf->download($filename);
    }

    public function cancel(Request $request, LrRegister $lr): RedirectResponse
    {
        // Cancelling voids the number for good, so it needs Finalise, not just Edit.
        $this->authorize('lr.finalise');

        $data = $request->validate(['remarks' => ['required', 'string', 'max:500']]);
        $inUse = $lr->status === 'used';

        // An LR in use (say, raised on the wrong truck) is Admin's call alone, and needs a proper reason.
        if ($inUse && ! $request->user()->isAdmin()) {
            return back()->with('error', 'An LR already used on a vehicle can only be cancelled by the Admin.');
        }

        if ($inUse && mb_strlen(trim($data['remarks'])) < 10) {
            return back()->with('error', 'Give the reason for cancelling an LR in use in at least 10 characters.');
        }

        // Costs booked against the LR (its trip freight, loading, ...) would be left pointing at a void number.
        $expenses = \App\Models\ExpenseEntry::where('lr_register_id', $lr->id)->count();
        if ($expenses) {
            return back()->with('error', "LR {$lr->lr_no} has {$expenses} " . \Illuminate\Support\Str::plural('expense', $expenses)
                . ' booked against it. Delete those expenses, or move them off this LR, before cancelling it.');
        }

        // Releasing the LR clears its job and vehicle, so both are noted first: the job is retotalled, and the remarks
        // keep where an LR in use was, since the link itself is gone afterwards.
        $jobId = $lr->job_id;
        $remarks = strip_tags(trim($data['remarks']));
        if ($inUse) {
            $lr->loadMissing(['job', 'jobVehicle']);
            $vehicleNo = $lr->jobVehicle?->vehicle_no ?? $lr->vehicle_no;
            $where = array_filter([
                $vehicleNo ? 'vehicle ' . $vehicleNo : null,
                $lr->job?->job_no ? 'job ' . $lr->job->job_no : null,
            ]);
            $remarks .= ' [Cancelled while in use by ' . $request->user()->name . ($where ? ', on ' . implode(', ', $where) : '') . ']';
        }

        $lr->update(['status' => 'cancelled', 'remarks' => mb_substr($remarks, 0, 1000)]);

        // A cancelled number must not stay on a truck.
        $this->vehicleLink->release($lr);
        app(\App\Services\Jobs\LrJobFill::class)->retotal($jobId);

        return back()->with('success', "LR {$lr->lr_no} cancelled." . ($inUse ? ' It has been taken off its vehicle; issue a new LR for that truck if it still needs one.' : ''));
    }

    // ------------------------------------------------------------------ helpers

    private function saveDocument(Request $request, LrRegister $lr): RedirectResponse
    {
        // The LR number is issued automatically on first save. Afterwards only an admin may correct it, to a number no
        // other LR has (cancelled ones included); from anyone else, or on a new LR, a posted number is ignored.
        $newLrNo = null;
        if ($lr->exists && $request->user()->isAdmin() && $request->filled('lr_no')) {
            $request->merge(['lr_no' => preg_replace('/\s+/', '', (string) $request->input('lr_no'))]);
            $request->validate([
                'lr_no' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\/\-]+$/',
                    \Illuminate\Validation\Rule::unique('lr_register', 'lr_no')->ignore($lr->id)],
            ], [
                'lr_no.unique' => 'LR number :input is already used by another LR. Choose a different number.',
                'lr_no.regex' => 'The LR number can only have letters, digits, / and -.',
            ]);
            $newLrNo = $request->input('lr_no') !== $lr->lr_no ? $request->input('lr_no') : null;
        }

        $data = $request->validate([
            'billing_entity_id' => ['required', 'exists:billing_entities,id'],
            'lr_date' => ['required', 'date'],
            'job_vehicle_id' => ['nullable', 'exists:job_vehicles,id'],
            'consignor_name' => ['required', 'string', 'max:191'],
            'consignor_address' => ['nullable', 'string', 'max:500'],
            'consignor_gstin' => ['nullable', 'string', 'max:20'],
            'consignee_name' => ['required', 'string', 'max:191'],
            'consignee_address' => ['nullable', 'string', 'max:500'],
            'consignee_gstin' => ['nullable', 'string', 'max:20'],
            'delivery_at_name' => ['nullable', 'string', 'max:191'],
            'delivery_at_address' => ['nullable', 'string', 'max:500'],
            'delivery_at_state' => ['nullable', 'string', 'max:60'],
            'from_place' => ['required', 'string', 'max:120'],
            'to_place' => ['required', 'string', 'max:120'],
            'vehicle_no' => ['required', 'string', 'max:40'],
            'eway_bill_no' => ['nullable', 'string', 'max:60'],
            'eway_bill_date' => ['nullable', 'date', 'before_or_equal:today'],
            // An e-way bill that ran out before the LR date cannot cover the trip.
            'eway_bill_valid_until' => ['nullable', 'date', 'after_or_equal:lr_date', ...($request->filled('eway_bill_date') ? ['after_or_equal:eway_bill_date'] : [])],
            'packages_count' => ['nullable', 'string', 'max:60'],
            'goods_description' => ['nullable', 'string', 'max:500'],
            'actual_weight' => ['nullable', 'numeric', 'min:0'],
            'charged_weight' => ['nullable', 'numeric', 'min:0'],
            'weight_unit' => ['required', 'in:KGS,MTS'],
            'weight_is_fixed' => ['nullable', 'boolean'],
            'order_no' => ['nullable', 'string', 'max:60'],
            'order_date' => ['nullable', 'date'],
            'risk_type' => ['required', 'in:owner,carrier'],
            'demurrage_after_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'demurrage_rate_per_qtl' => ['nullable', 'numeric', 'min:0'],
            'freight' => ['nullable', 'numeric', 'min:0'],
            'hamali_charge' => ['nullable', 'numeric', 'min:0'],
            'surcharge' => ['nullable', 'numeric', 'min:0'],
            'statistical_charge' => ['nullable', 'numeric', 'min:0'],
            'risk_charge' => ['nullable', 'numeric', 'min:0'],
            'gst_charge' => ['nullable', 'numeric', 'min:0'],
            'freight_terms' => ['required', 'in:paid,to_pay,tbb'],
            'declared_value' => ['nullable', 'numeric', 'min:0'],
            'declared_value_currency' => ['nullable', 'string', 'size:3'],
            'remarks' => ['nullable', 'string', 'max:500'],
            // Customer references
            'lr_type' => ['nullable', 'in:' . implode(',', array_keys(LrRegister::LR_TYPES))],
            'bid_lot' => ['nullable', 'string', 'max:30'],
            'trip_no' => ['nullable', 'string', 'max:60'],
            'so_sto_no' => ['nullable', 'string', 'max:120'],
            'billing_document_no' => ['nullable', 'string', 'max:60'],
            'delivery_number' => ['nullable', 'string', 'max:60'],
            'shipment_no' => ['nullable', 'string', 'max:60'],
            'customer_invoice_no' => ['nullable', 'string', 'max:60'],
            'customer_invoice_date' => ['nullable', 'date'],
            'indent_date' => ['nullable', 'date', 'before_or_equal:lr_date'],
            'indented_vehicle_type_id' => ['nullable', 'exists:vehicle_types,id'],
            // The list in Settings, plus the point already saved on this LR (it may have left the list since).
            'drop_point' => ['nullable', 'string', 'max:60', \Illuminate\Validation\Rule::in(array_filter(array_merge(array_keys(LrRegister::dropPoints()), [$lr->drop_point])))],
            'contact_details' => ['nullable', 'string', 'max:191'],
            // Who carries it. The transporter payment and the customer rate are saved from the job's Cost and Sell tab
            // (LrPaymentController), so this form never touches them.
            'transporter_id' => ['nullable', 'exists:vendors,id'],
            // Cargo, route and customs for this truck
            'cargo_id' => ['nullable', 'exists:cargoes,id'],
            'volume' => ['nullable', 'numeric', 'min:0'],
            'transhipment_place' => ['nullable', 'string', 'max:120'],
            'export_date' => ['nullable', 'date'],
            'sb_no' => ['nullable', 'string', 'max:60'],
            'sb_date' => ['nullable', 'date'],
            'be_no' => ['nullable', 'string', 'max:60'],
            'be_date' => ['nullable', 'date'],
            'leo_date' => ['nullable', 'date'],
            'leo_time' => ['nullable', 'date_format:H:i'],
            'incoterm_id' => ['nullable', 'exists:incoterms,id'],
            'is_dangerous' => ['nullable', 'boolean'],
            'imo_class' => ['nullable', 'required_if:is_dangerous,1', 'regex:/^[1-9](\.[1-6])?$/'],
            'un_number' => ['nullable', 'required_if:is_dangerous,1', 'regex:/^(UN)?\s?\d{4}$/i'],
            'is_reefer' => ['nullable', 'boolean'],
            'reefer_temp_c' => ['nullable', 'required_if:is_reefer,1', 'numeric', 'between:-60,40'],
            'fumigation_required' => ['nullable', 'boolean'],
            'phyto_required' => ['nullable', 'boolean'],
            'coo_required' => ['nullable', 'boolean'],
            'has_transhipment' => ['nullable', 'boolean'],
        ], [
            'indent_date.before_or_equal' => 'The indent date cannot be after the LR date.',
            'eway_bill_valid_until.after_or_equal' => 'The e-way bill must be valid on the LR date or later, and cannot run out before the day it was made. Check the dates, or generate a fresh e-way bill.',
            'eway_bill_date.before_or_equal' => 'The e-way bill date cannot be in the future.',
            'imo_class.required_if' => 'Enter the IMO class of the dangerous goods (for example 3 or 4.1).',
            'imo_class.regex' => 'The IMO class is a number from 1 to 9, with a division where there is one (for example 4.1).',
            'un_number.required_if' => 'Enter the UN number of the dangerous goods (for example UN1263).',
            'un_number.regex' => 'The UN number is four digits, for example UN1263.',
            'reefer_temp_c.required_if' => 'Enter the temperature the refrigerated cargo must be carried at.',
        ]);

        $data['weight_is_fixed'] = $request->boolean('weight_is_fixed');
        foreach (LrRegister::FLAGS as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['imo_class'] = $data['is_dangerous'] ? ($data['imo_class'] ?? null) : null;
        $data['un_number'] = $data['is_dangerous'] && filled($data['un_number'] ?? null)
            ? 'UN' . substr(preg_replace('/\D/', '', $data['un_number']), 0, 4) : null;
        $data['reefer_temp_c'] = $data['is_reefer'] ? ($data['reefer_temp_c'] ?? null) : null;

        $vehicle = ! empty($data['job_vehicle_id']) ? JobVehicle::find($data['job_vehicle_id']) : null;
        $data['job_id'] = $vehicle?->job_id;
        $data['transporter_id'] ??= $vehicle?->transporter_id;

        // One truck, one live LR. An unused number on the vehicle is simply
        // replaced; a filled-in consignment note is never displaced silently.
        if ($vehicle) {
            $held = LrRegister::where('job_vehicle_id', $vehicle->id)
                ->where('id', '!=', $lr->id ?? 0)
                ->where('status', 'used')
                ->first();

            if ($held) {
                return back()->withInput()->withErrors([
                    'job_vehicle_id' => "Vehicle {$vehicle->vehicle_no} already carries LR {$held->lr_no}. "
                        . 'Clear the LR number on the vehicle first if it was entered by mistake.',
                ]);
            }
        }

        // "Add LR" from a road job: the LR belongs to that job, on one of its trucks or on a new one added on save.
        $forJob = ! $lr->exists && $request->filled('for_job_id') ? $this->roadJobFor($request, $request->integer('for_job_id')) : null;

        // Every LR travels on a truck of a job: a new LR from the register must name the job vehicle (from a job's page
        // a new truck is added to the job on save), and a linked LR cannot be unlinked. Old unlinked LRs can still be edited.
        if (! $vehicle && ! $forJob && (! $lr->exists || $lr->job_vehicle_id)) {
            return back()->withInput()->withErrors(['job_vehicle_id' => $lr->exists
                ? 'This LR is linked to a job vehicle and cannot be unlinked. Pick the vehicle it travels on.'
                : 'Link the LR to a job vehicle. An LR cannot be created without one: pick the truck, or add the LR from the job\'s page.']);
        }

        if ($forJob && $vehicle && $vehicle->job_id !== $forJob->id) {
            return back()->withInput()->withErrors(['job_vehicle_id' => "Vehicle {$vehicle->vehicle_no} is not on job {$forJob->job_no}."]);
        }

        if ($forJob && ! $vehicle && ! $request->user()->can('vehicles.create')) {
            return back()->withInput()->withErrors(['job_vehicle_id' => 'Pick one of the job\'s trucks: you cannot add a new one to the job.']);
        }

        // A Shipping Bill or Bill of Entry number is the customs filing: the job's compliance
        // gate applies here exactly as it does on the job form.
        $gateJob = $vehicle?->job ?? $forJob;
        $filing = collect(['sb_no', 'be_no'])->contains(fn ($f) => filled($data[$f] ?? null) && ($data[$f] ?? null) !== $lr->getOriginal($f));
        if ($filing && $gateJob && ($block = app(\App\Services\Compliance\ComplianceSignOff::class)->filingBlock($gateJob))) {
            return back()->withInput()->with('error', $block);
        }

        $previousVehicleId = $lr->job_vehicle_id;
        $previousJobId = $lr->getOriginal('job_id');
        $previousLrNo = $lr->getOriginal('lr_no');

        // Filling in the note is what consumes the number.
        $data['status'] = 'used';
        $data['used_on'] = $data['lr_date'];
        DB::transaction(function () use ($lr, &$data, &$vehicle, $forJob, $newLrNo) {
            if ($forJob && ! $vehicle) {
                $vehicle = $this->addTruck($forJob, $data);
                $data['job_vehicle_id'] = $vehicle->id;
                $data['job_id'] = $forJob->id;
            }

            if (! $lr->exists) {
                $lr->lr_no = LrRegister::nextNumber($data['lr_date']);
            } elseif ($newLrNo !== null) {
                // An admin's correction (checked above as unused); the running number follows it.
                $lr->lr_no = $newLrNo;
                $lr->serial_no = (int) preg_replace('/\D/', '', $newLrNo) ?: null;
            }
            $lr->serial_no ??= (int) preg_replace('/\D/', '', $lr->lr_no) ?: null;

            $lr->fill($data);
            $lr->recalculateTotal();
            $lr->recalculateTripMoney();
            $lr->save();
        });

        // A truck with no recorded type takes the one its LR knows, so the cost sheet can charge each kind of truck at
        // its quoted rate (and the indent check has something to compare).
        if ($vehicle && ! $vehicle->vehicle_type_id && ($type = $this->placedVehicleType($vehicle->vehicle_no, $lr->indented_vehicle_type_id))) {
            $vehicle->update(['vehicle_type_id' => $type]);
        }

        // The LR number is stamped back onto the vehicle so the job shows it,
        // and cleared from the vehicle it used to be on.
        $this->vehicleLink->syncFromLr($lr, $vehicle, $previousVehicleId, $previousLrNo);

        // LR free days are part of the vehicle's billable detention terms. Refresh both sides if this LR moved.
        $detention = app(\App\Services\Detention\DetentionCalculator::class);
        if ($previousVehicleId && (int) $previousVehicleId !== (int) $lr->job_vehicle_id) {
            $previousVehicle = JobVehicle::find($previousVehicleId);
            if ($previousVehicle) {
                $detention->calculateForVehicle($previousVehicle);
            }
        }
        if ($vehicle) {
            $detention->calculateForVehicle($vehicle->fresh());
        }

        // Road jobs keep cargo, route and customs on the LR; the job's empty fields are filled from it.
        app(\App\Services\Jobs\LrJobFill::class)->fill($lr);

        // A truck whose trip freight is already booked: its expense follows a change of truck, job or transporter.
        // Its LR charges paid to the transporter (hamali, surcharge, risk, statistical) are booked the same way.
        $costNote = null;
        if ($lr->job_id) {
            $costNote = app(\App\Services\Jobs\TransportCost::class)->sync($lr, $request->user());
        }

        // Moved to another job's truck: the job it left is re-totalled without it.
        if ($previousJobId && (int) $previousJobId !== (int) $lr->job_id) {
            app(\App\Services\Jobs\LrJobFill::class)->retotal((int) $previousJobId);
        }

        $redirect = redirect()->route('lr.show', $lr)
            ->with('success', "LR {$lr->lr_no} saved" . ($newLrNo !== null && $previousLrNo ? " (number changed from {$previousLrNo})" : '') . '. The PDF is ready to download.'
                . ($lr->job_id && $lr->transporterCharges() > 0 ? ' Its charges paid to the transporter are on the job as expenses waiting for approval.' : ''));

        $warnings = array_filter([$lr->fresh(['jobVehicle.vehicleType', 'indentedVehicleType'])->vehicleTypeMismatch(), $costNote]);

        return $warnings ? $redirect->with('warning', implode(' ', $warnings)) : $redirect;
    }

    /**
     * Adds the LR's truck to the job, as "Add truck" on the job page does: the milestone chain is
     * applied at once so the truck is tracked, and the job's truck count follows.
     */
    private function addTruck(Job $job, array $data): JobVehicle
    {
        $weight = ($data['actual_weight'] ?? null) ?: ($data['charged_weight'] ?? null);

        $vehicleNo = strtoupper(preg_replace('/\s+/', '', $data['vehicle_no']));

        $vehicle = $job->vehicles()->create([
            'vehicle_no' => $vehicleNo,
            'vehicle_type_id' => $this->placedVehicleType($vehicleNo, $data['indented_vehicle_type_id'] ?? null),
            'transporter_id' => $data['transporter_id'] ?? null,
            'weight' => $weight,
            'weight_type' => $data['weight_unit'] ?? 'MTS',
            'no_of_packages' => preg_match('/^\s*(\d+)/', (string) ($data['packages_count'] ?? ''), $m) ? (int) $m[1] : null,
            'way_bill_no' => $data['eway_bill_no'] ?? null,
            'way_bill_valid_until' => $data['eway_bill_valid_until'] ?? null,
            'status' => 'planned',
        ]);

        app(\App\Services\Jobs\MilestoneService::class)->applyToVehicle($vehicle);
        $job->update(['no_of_vehicles' => $job->vehicles()->count()]);

        return $vehicle;
    }

    /** The type of the truck placed: as registered in the Vehicles master, or else the type the indent asked for. */
    private function placedVehicleType(?string $vehicleNo, mixed $indentedTypeId): ?int
    {
        $registered = $vehicleNo
            ? \App\Models\Vehicle::where('vehicle_no', strtoupper(preg_replace('/\s+/', '', $vehicleNo)))->value('vehicle_type_id')
            : null;

        return $registered ?: ($indentedTypeId ? (int) $indentedTypeId : null);
    }

    /** @return array<string, mixed> */
    private function prefillFrom(?JobVehicle $vehicle, ?Job $job = null): array
    {
        $entity = BillingEntity::where('is_active', true)->first();

        $defaults = [
            'lr_date' => now()->toDateString(),
            'billing_entity_id' => $entity?->id,
            'weight_unit' => 'KGS',
            'weight_is_fixed' => true,
            'risk_type' => 'owner',
            'freight_terms' => 'to_pay',
            'declared_value_currency' => 'USD',
            'delivery_at_name' => $entity?->name,
        ];

        // What the vehicle and its job know wins over the plain defaults.
        return match (true) {
            $vehicle !== null => $this->fromVehicle($vehicle),
            $job !== null => $this->fromJob($job),
            default => [],
        } + $defaults;
    }

    /**
     * Everything an LR can take from the job vehicle and its job, so nothing is keyed twice.
     * Used when the form opens for a vehicle, and when a vehicle is picked on the form.
     *
     * @return array<string, mixed>
     */
    private function fromVehicle(JobVehicle $vehicle): array
    {
        $vehicle->loadMissing(['job', 'loadingPoint', 'deliveryPoint']);
        $job = $vehicle->job;

        // What the truck itself records wins; everything else comes from its job.
        $own = array_filter([
            'job_vehicle_id' => $vehicle->id,
            'transporter_id' => $vehicle->transporter_id,
            'vehicle_no' => $vehicle->vehicle_no,
            // A truck can have its own loading and delivery points; otherwise the job's.
            'from_place' => $vehicle->loadingPoint?->name,
            'to_place' => $vehicle->deliveryPoint?->name,
            'packages_count' => $vehicle->no_of_packages
                ? $vehicle->no_of_packages . ' ' . strtoupper($job?->packing_type ?? 'PKGS')
                : null,
            'actual_weight' => $vehicle->weight,
            'charged_weight' => $vehicle->weight,
            'weight_unit' => $vehicle->weight ? ($vehicle->weight_type ?? 'KGS') : null,
            'eway_bill_no' => $vehicle->way_bill_no,
            'eway_bill_valid_until' => $vehicle->way_bill_valid_until?->toDateString(),
        ], fn ($v) => $v !== null && $v !== '');

        $fromJob = $job ? $this->fromJob($job) : [];

        return $own + $fromJob;
    }

    /**
     * Everything an LR can take from its job: parties, route, cargo and customs.
     * Used for an LR started from the job page, and underneath a picked vehicle.
     *
     * @return array<string, mixed>
     */
    private function fromJob(Job $job): array
    {
        $job->loadMissing(['customer', 'consignee', 'loadingPoint', 'deliveryPoint', 'transhipmentPoint', 'cargo', 'quotation']);

        return [
            'job_id' => $job->id,
            'transporter_id' => $job->transporter_id,
            'consignor_name' => $job?->customer?->name,
            'consignor_address' => $job?->customer?->address,
            'consignor_gstin' => $job?->customer?->gstin,
            'consignee_name' => $job?->consignee?->name,
            'consignee_address' => $job?->consignee?->address,
            'consignee_gstin' => $job?->consignee?->gstin,
            'from_place' => $job?->loadingPoint?->name,
            'to_place' => $job?->deliveryPoint?->name,
            'goods_description' => $job?->item_details ?? $job?->cargo?->name,
            'packages_count' => $job?->no_of_packages
                ? $job->no_of_packages . ' ' . strtoupper($job->packing_type ?? 'PKGS')
                : null,
            'actual_weight' => $job?->net_weight,
            'charged_weight' => $job?->gross_weight,
            'weight_unit' => $job?->weight_type ?? 'KGS',
            'order_no' => $job?->customer_order_no,
            // Whatever the job already holds for cargo and customs starts the truck's LR.
            'cargo_id' => $job?->cargo_id,
            // A job quoted for one kind of truck asks for that kind (several kinds: left for the user to pick per truck).
            'indented_vehicle_type_id' => $job?->quotation?->vehicle_type_id,
            'volume' => $job?->volume,
            'transhipment_place' => $job?->transhipmentPoint?->name,
            'export_date' => $job?->export_date?->toDateString(),
            'sb_no' => $job?->sb_no,
            'sb_date' => $job?->sb_date?->toDateString(),
            'be_no' => $job?->be_no,
            'be_date' => $job?->be_date?->toDateString(),
            'leo_date' => $job?->leo_date?->toDateString(),
            'leo_time' => $job?->leo_time ? substr((string) $job->leo_time, 0, 5) : null,
            'incoterm_id' => $job?->incoterm_id,
            'is_dangerous' => (bool) $job?->is_dangerous,
            'imo_class' => $job?->imo_class,
            'un_number' => $job?->un_number,
            'is_reefer' => (bool) $job?->is_reefer,
            'reefer_temp_c' => $job?->reefer_temp_c,
            'fumigation_required' => (bool) $job?->fumigation_required,
            'phyto_required' => (bool) $job?->phyto_required,
            'coo_required' => (bool) $job?->coo_required,
            'has_transhipment' => (bool) $job?->has_transhipment,
        ];
    }

    /** @return array<string, mixed> */
    private function printData(LrRegister $lr, string $copy): array
    {
        return $lr->printData($copy);
    }

    /**
     * The open road job an LR is being started from. Only road jobs carry LRs; a closed job takes no new truck.
     */
    private function roadJobFor(Request $request, int $jobId): Job
    {
        $job = Job::query()->visibleTo($request->user())->find($jobId);

        abort_unless($job, 404);
        abort_if($job->operation_type !== 'road', 422, 'Only road jobs carry a lorry receipt.');
        abort_if($job->isClosed(), 403, 'A closed job cannot take another truck.');

        return $job;
    }

    private function formData(?Job $job = null, ?JobVehicle $current = null): array
    {
        // Started from a job: only that job's trucks are offered; otherwise the trucks on open jobs.
        $vehicles = JobVehicle::with('job')
            ->when($job, fn ($q) => $q->where('job_id', $job->id), fn ($q) => $q->whereHas('job', fn ($j) => $j->open()))
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        // The truck an LR is already linked to is always offered, even once its job is billed or closed (so no longer
        // open): without it the required picker shows blank and a save would move the LR onto another job's truck.
        if ($current && ! $vehicles->contains('id', $current->id)) {
            $vehicles->prepend($current->loadMissing('job'));
        }

        return [
            'entities' => BillingEntity::where('is_active', true)->orderBy('name')->get(),
            'vehicles' => $vehicles,
            'partyOptions' => TradePartyController::options(),
            'vehicleTypes' => \App\Models\VehicleType::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'cargoes' => \App\Models\Cargo::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'incoterms' => \App\Models\Incoterm::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'transporters' => \App\Models\Vendor::transporters()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'pan', 'tds_percent']),
        ];
    }
}
