<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\BillingEntity;
use App\Models\Cargo;
use App\Models\Consignee;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\Incoterm;
use App\Models\Job;
use App\Models\JobStatusHistory;
use App\Models\Location;
use App\Models\NumberSequence;
use App\Models\Port;
use App\Models\SavedFilter;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\TradeLane;
use App\Models\Vendor;
use App\Services\Compliance\ComplianceScreener;
use App\Services\Jobs\JobClosure;
use App\Services\Jobs\JobNumbering;
use App\Services\Jobs\MilestoneService;
use App\Services\Quotations\QuotationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class JobController extends Controller
{
    public function __construct(
        private MilestoneService $milestones,
        private ComplianceScreener $compliance,
        private JobClosure $closure,
        private QuotationService $quotations
    ) {
    }

    public function index(Request $request): View|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $user = $request->user();

        $filtered = Job::query()
            ->visibleTo($user)
            ->with(['customer', 'tradeLane', 'vehicles', 'billingEntity'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = trim($request->input('q'));

                // Job, SB, BE and vehicle numbers from the start; the customer's name anywhere (see Search).
                $jobIds = \App\Support\Search::jobIds($term);
                $customerIds = \App\Support\Search::customerIds($term);
                $query->where(fn ($q) => $q->whereIn('jobs.id', $jobIds)->orWhereIn('jobs.customer_id', $customerIds));
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                $request->input('status') === 'open'
                    ? $query->open()
                    : $query->where('status', $request->input('status'));
            })
            // Jobs still on their way whose expected arrival date has gone by.
            ->when($request->boolean('late'), fn ($q) => $q->whereIn('status', ['confirmed', 'in_transit', 'under_clearance'])->whereNotNull('eta')->whereDate('eta', '<', now()->toDateString()))
            // "My work today": one of the work queues (JobWorkQueues).
            ->when($request->filled('work'), fn ($q) => \App\Support\JobWorkQueues::apply($q, $request->input('work'), $user))
            ->when($request->filled('mode'), fn ($q) => $q->where('operation_type', $request->input('mode')))
            ->when($request->filled('shipment_type'), fn ($q) => $q->where('shipment_type', $request->input('shipment_type')))
            ->when($request->filled('customer_id'), fn ($q) => $q->where('customer_id', $request->input('customer_id')))
            ->when($request->filled('trade_lane_id'), fn ($q) => $q->where('trade_lane_id', $request->input('trade_lane_id')))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('job_date', '>=', $request->input('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('job_date', '<=', $request->input('to')))
            ->latest('job_date')
            ->latest('id');

        // The whole filtered list, not just this page.
        if (\App\Support\Spreadsheet::wanted($request)) {
            $this->authorize('jobs.export');

            return \App\Support\Spreadsheet::download('jobs-' . now()->format('Y-m-d'), [
                'Job no', 'Date', 'Mode', 'Shipment', 'Customer', 'Trade lane', 'Billing entity', 'Customer order no',
                'PO no', 'Work order no', 'Vehicles', 'ETD', 'ETA', 'Status',
            ], $filtered->lazy(500), fn (Job $j) => [
                $j->job_no, $j->job_date, ucfirst((string) $j->operation_type), ucfirst((string) $j->shipment_type), $j->customer?->name,
                $j->tradeLane?->name, $j->billingEntity?->name, $j->customer_order_no, $j->po_number, $j->work_order_no,
                $j->vehicles->count(), $j->etd, $j->eta, $j->statusLabel(),
            ]);
        }

        $jobs = $filtered->paginate(\App\Support\Pager::size(25))->withQueryString();

        return view('jobs.index', [
            'jobs' => $jobs,
            'workQueues' => \App\Support\JobWorkQueues::for($user),
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'lanes' => TradeLane::orderBy('name')->get(['id', 'name']),
            'modes' => $this->availableModes($user),
            'savedFilters' => SavedFilter::where('user_id', $user->id)->where('area', 'jobs')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $this->authorize('jobs.create');

        // Starting from a customer's booking request carries what they asked for into the form.
        $booking = $request->filled('booking_request')
            ? \App\Models\BookingRequest::query()->visibleTo($request->user())->where('status', 'new')->find($request->input('booking_request'))
            : null;

        // Every job is booked against an approved customer quotation; one picked in advance fills the form.
        $quotations = $this->convertibleQuotations();
        $quotation = $request->filled('quotation') ? $quotations->firstWhere('id', $request->integer('quotation')) : null;

        // Cloning a job opens this form with its parties, lane and cargo, still waiting for a quotation.
        $source = $request->filled('clone_of') ? Job::find($request->integer('clone_of')) : null;
        if ($source) {
            $this->authorizeVisibility($request, $source);
        }

        return view('jobs.create', $this->formData($request) + [
            'quotations' => $quotations,
            'job' => new Job(
                ($quotation ? ['quotation_id' => $quotation->id] + $quotation->jobFields() : [])
                + ($source ? $source->only(self::CLONED) + ['remarks' => "Cloned from {$source->job_no}."] : [])
                + [
                'job_date' => now()->toDateString(),
                'shipment_type' => 'export',
                'billing_entity_id' => BillingEntity::where('is_active', true)->orderBy('id')->value('id'),
                'operation_type' => $this->availableModes($request->user())->keys()->first() ?? 'road',
                'weight_type' => 'MTS',
                'exchange_rate' => 1,
                'status' => 'draft',
            ] + ($booking ? [
                'customer_id' => $booking->customer_id, 'operation_type' => $booking->operation_type, 'shipment_type' => $booking->shipment_type,
                'item_details' => $booking->cargo_description, 'gross_weight' => $booking->weight, 'weight_type' => $booking->weight_type,
                'no_of_vehicles' => $booking->vehicles_needed,
                'remarks' => 'Customer request: ' . $booking->loading_point . ' to ' . $booking->delivery_point
                    . ($booking->ready_on ? ', ready ' . $booking->ready_on->format('d M Y') : '') . ($booking->notes ? '. ' . $booking->notes : ''),
            ] : [])),
            'bookingRequest' => $booking,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('jobs.create');

        $data = $this->validated($request);

        $request->validate(
            ['quotation_id' => ['required', 'integer']],
            ['quotation_id.required' => 'Choose the approved quotation this job is booked against. A job cannot be created without one.']
        );

        $quotation = Quotation::find($request->integer('quotation_id'));
        if ($problem = $this->quotationProblem($quotation, (int) $data['customer_id'])) {
            return back()->withInput()->withErrors(['quotation_id' => $problem]);
        }

        // What the quotation settles is locked on the form; it is taken from the quotation, never from what was posted.
        $data = $quotation->jobFields() + $data;
        $this->guardOperationType($request, $data['operation_type']);

        if (filled($data['sb_no'] ?? null) || filled($data['be_no'] ?? null)) {
            if (app(\App\Services\Compliance\ComplianceSignOff::class)->required()) {
                return back()->withInput()->with('error', 'A new job cannot carry a Shipping Bill / Bill of Entry number yet: compliance signs off after the job exists. Save the job first.');
            }
        }

        $job = DB::transaction(function () use ($data, $request) {
            $entity = BillingEntity::find($data['billing_entity_id']);
            $fy = FinancialYear::find($data['financial_year_id']);

            $data['job_no'] = JobNumbering::next($entity, $fy, $data['shipment_type'], $data['operation_type']);

            $data['created_by'] = $request->user()->id;

            // Re-read under a lock so the same quotation cannot be booked twice at once.
            $quotation = Quotation::lockForUpdate()->findOrFail($request->integer('quotation_id'));
            if ($problem = $this->quotationProblem($quotation, (int) $data['customer_id'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['quotation_id' => $problem]);
            }
            $data['quotation_id'] = $quotation->id;

            // The lane supplies the milestone chain, which is what makes a new
            // country a configuration change rather than a code change.
            if (! empty($data['trade_lane_id'])) {
                $lane = TradeLane::find($data['trade_lane_id']);
                $data['milestone_template_id'] ??= $lane?->milestone_template_id;
                $data['incoterm_id'] ??= $lane?->default_incoterm_id;

                // What the destination country demands is carried onto the job, so nobody has to remember it.
                if ($profile = $lane?->destinationCountry?->ruleProfile) {
                    $data['fumigation_required'] = (bool) ($data['fumigation_required'] ?? false) || $profile->requires_fumigation;
                    $data['phyto_required'] = (bool) ($data['phyto_required'] ?? false) || $profile->requires_phyto;
                    $data['coo_required'] = (bool) ($data['coo_required'] ?? false) || $profile->requires_certificate_of_origin;
                }
            }

            $job = Job::create($data);

            // A job started from a customer's request closes that request and tells the customer which job it became.
            if ($request->filled('booking_request_id')) {
                \App\Models\BookingRequest::query()->visibleTo($request->user())->where('status', 'new')->whereKey($request->integer('booking_request_id'))
                    ->first()?->update(['status' => 'converted', 'job_id' => $job->id, 'handled_by' => $request->user()->id, 'handled_at' => now()]);
            }

            JobStatusHistory::create([
                'job_id' => $job->id,
                'to_status' => $job->status,
                'reason' => "Job created from quotation {$quotation->quotation_no}",
                'changed_by' => $request->user()->id,
            ]);

            $this->quotations->transition($quotation, 'converted', "Converted to job {$job->job_no}", $request->user()->id);

            return $job;
        });

        return redirect()->route('jobs.show', $job)
            ->with('success', "Job {$job->job_no} created. Add " . \App\Support\UnitLabels::for($job->operation_type)['plural'] . ' to start milestone tracking.');
    }

    public function show(Request $request, Job $job): View
    {
        $this->authorizeVisibility($request, $job);

        $job->load([
            'customer', 'consignee', 'billingEntity', 'tradeLane', 'project', 'cargo',
            'currency', 'transporter', 'loadingPoint', 'deliveryPoint', 'agent', 'coloader',
            'vehicles.milestones.templateItem', 'vehicles.vehicleType', 'vehicles.transporter',
            'vehicles.detention', 'jobInvoices', 'notes.author', 'statusHistory.changedBy',
        ]);

        return view('jobs.show', [
            'backUrl' => $this->backUrl($request, $job),
            'job' => $job,
            'closure' => $this->closure->check($job),
            'creditHolds' => $job->status === 'confirmed' ? [] : $this->creditHolds($job),
            'importClearance' => $job->shipment_type === 'import' && ! $job->isLeg() ? (function () use ($job) {
                $service = app(\App\Services\Jobs\ImportClearance::class);

                return [
                    'stages' => $service->stages($job), 'demurrage' => $service->demurrage($job),
                    'lines' => \App\Models\Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name']),
                    'dutyBooked' => $job->expenses()->whereHas('chargeHead', fn ($q) => $q->where('code', 'DUTY'))->exists(),
                ];
            })() : null,
            'insurances' => $job->operation_type !== 'road' ? $job->insurances()->with('currency')->get() : null,
            // A road job's consignment notes, for its LRs tab (and to link each truck's LR number).
            'lrs' => $job->operation_type === 'road' && $request->user()->can('lr.view')
                ? \App\Models\LrRegister::where('job_id', $job->id)->with(['transporter:id,name', 'jobVehicle:id,status,vehicle_type_id', 'freightExpense'])->orderBy('lr_date')->orderBy('serial_no')->orderBy('id')->get()
                : collect(),
            'licenceOptions' => in_array($job->shipment_type, ['import', 'export'], true) && ! $job->isLeg()
                ? \App\Models\Licence::where('customer_id', $job->customer_id)->where(fn ($q) => $q->where('is_closed', false)->orWhere('id', $job->licence_id))->orderBy('licence_no')->get()
                : null,
            'legs' => (function () use ($job, $request) {
                $user = $request->user();
                $visible = fn () => Job::query()->visibleTo($user);
                $all = ['road' => 'Road', 'sea' => 'Sea', 'air' => 'Air', 'rail' => 'Rail'];

                return [
                    'parent' => $job->parent_job_id ? $visible()->find($job->parent_job_id) : null,
                    'siblings' => $job->parent_job_id ? $visible()->where('parent_job_id', $job->parent_job_id)->whereKeyNot($job->id)->get() : collect(),
                    'children' => $visible()->where('parent_job_id', $job->id)->orderBy('id')->get(),
                    'modes' => $user->isOperationScoped() ? array_intersect_key($all, array_flip($user->allowedOperationTypes())) : $all,
                ];
            })(),
            'containerDetention' => $job->operation_type === 'sea' ? app(\App\Services\Jobs\ContainerDetention::class)->forJob($job) + ['lines' => \App\Models\Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name'])] : null,
            'seaBooking' => $job->operation_type === 'sea' ? ['cutOffs' => app(\App\Services\Jobs\SeaBooking::class)->cutOffs($job)] : null,
            'exportStages' => (function () use ($job) {
                $service = app(\App\Services\Jobs\ExportStages::class);

                return $service->applies($job) ? ['stages' => $service->stages($job), 'cutOffDays' => $service->cutOffDays($job)] : null;
            })(),
            'bl' => (function () use ($job, $request) {
                $service = app(\App\Services\Jobs\BlRelease::class);

                return $service->applies($job) ? [
                    'next' => $service->nextStep($job),
                    'held' => $service->holdsUntilPaid() && $job->bl_status !== 'released' && $job->bl_status !== 'surrendered' ? $service->unpaid($job) : 0.0,
                    'canOverride' => $request->user()->hasPermission('invoices.finalise'),
                ] : null;
            })(),
            'realisation' => $job->shipment_type === 'export' && ! $job->isLeg() && $request->user()->hasPermission('export_realisation.view') ? $job->realisation()->with(['receipts', 'currency'])->first() : null,
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(['id', 'code']),
        ]);
    }

    /**
     * The printable job file cover sheet, matching EXPORT FILE.doc and
     * IMPORT FILE.doc so the physical folder and the system stay in step.
     */
    public function coverSheet(Request $request, Job $job): View
    {
        $this->authorizeVisibility($request, $job);

        $job->load([
            'customer', 'billingEntity', 'financialYear', 'transporter', 'jobInvoices',
            'vehicles.vehicleType', 'vehicles.milestones',
        ]);

        return view('jobs.cover-sheet', [
            'job' => $job,
            // The columns the client's own movement record keeps, in order.
            'milestoneCodes' => [
                'reporting' => 'Report',
                'loading' => 'Load',
                'release' => 'Release',
                'kt_entry' => 'KT',
                'cwc_entry' => 'CWC',
                'customs_clearance' => 'LEO',
                'export' => 'Export',
                'bnd_entry' => 'BND',
                'unloading' => 'Unload',
            ],
        ]);
    }

    public function edit(Request $request, Job $job): View
    {
        $this->authorize('jobs.edit');
        $this->authorizeVisibility($request, $job);

        abort_if($job->isClosed(), 403, 'A closed job cannot be edited.');

        return view('jobs.edit', $this->formData($request) + compact('job'));
    }

    public function update(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.edit');
        $this->authorizeVisibility($request, $job);

        abort_if($job->isClosed(), 403, 'A closed job cannot be edited.');

        $data = $this->validated($request, $job);
        $this->guardOperationType($request, $data['operation_type']);

        // A Shipping Bill or Bill of Entry number is the customs filing: compliance signs off first.
        $filing = collect(['sb_no', 'be_no'])->contains(fn ($f) => filled($data[$f] ?? null) && ($data[$f] ?? null) !== $job->{$f});

        if ($filing && ($block = app(\App\Services\Compliance\ComplianceSignOff::class)->filingBlock($job))) {
            return back()->withInput()->with('error', $block);
        }

        $job->update($data);

        return redirect()->route('jobs.show', $job)->with('success', 'Job updated.');
    }

    /** Status changes are recorded with a reason so the history explains itself. */
    public function updateStatus(Request $request, Job $job): RedirectResponse
    {
        $this->authorizeVisibility($request, $job);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(Job::STATUSES))],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['status'] === 'closed') {
            $this->authorize('jobs.close');
        } elseif ($data['status'] === 'cancelled') {
            $this->authorize('jobs.finalise');
        } else {
            $this->authorize('jobs.edit');
        }

        $from = $job->status;

        // Confirming a job puts it into execution, so the compliance gate is
        // applied here rather than on a draft that may never be worked.
        if ($data['status'] === 'confirmed') {
            if ($blocked = $this->complianceBlocker($job)) {
                return back()->with('error', $blocked);
            }
        }

        // A customer who is over their limit, overdue or not KYC-verified: with credit control on, the job is held for a person
        // who can finalise billing, who must say why it is right to go ahead. That reason stays on the job.
        $creditNote = null;

        if ($data['status'] === 'confirmed' && $from !== 'confirmed' && $holds = $this->creditHolds($job)) {
            if (! $request->user()->hasPermission('invoices.finalise')) {
                return back()->with('error', 'This job is held for approval: ' . implode('; ', $holds) . ' Ask Finance or Admin to confirm it.');
            }

            $reason = trim((string) $request->input('credit_override_reason'));

            if (mb_strlen($reason) < 10) {
                return back()->with('error', 'This job is held for approval: ' . implode('; ', $holds) . ' Give a credit override reason of at least 10 characters to confirm it.');
            }

            $job->forceFill(['credit_override_reason' => $reason, 'credit_override_by' => $request->user()->id, 'credit_override_at' => now()])->save();
            $creditNote = 'Credit override by ' . $request->user()->name . ': ' . $reason;
        }

        // Closing is final, so the job must clear its checklist, or the closer must say why not.
        $closingNote = null;

        if ($data['status'] === 'closed' && $from !== 'closed') {
            $closure = $this->closure->check($job);

            if (! $closure['ok']) {
                // Closing past open items is Admin's call: it needs finalise as well as close.
                if (! $request->user()->hasPermission('jobs.finalise')) {
                    return back()->with('error', 'This job cannot be closed yet: ' . implode('; ', $closure['open']) . '. Clear them, or ask Admin to close it with an override.');
                }

                $override = trim((string) $request->input('override_reason'));

                if (mb_strlen($override) < 10) {
                    return back()->with('error', 'This job cannot be closed yet: ' . implode('; ', $closure['open'])
                        . '. Clear them, or give an override reason of at least 10 characters.');
                }

                $closingNote = 'Closed with open items (' . implode('; ', $closure['open']) . '). Override: ' . $override;
            }
        }

        DB::transaction(function () use ($job, $data, $from, $request, $closingNote, $creditNote) {
            $job->update([
                'status' => $data['status'],
                'closed_at' => $data['status'] === 'closed' ? now() : null,
                'closed_by' => $data['status'] === 'closed' ? $request->user()->id : null,
            ]);

            JobStatusHistory::create([
                'job_id' => $job->id,
                'from_status' => $from,
                'to_status' => $data['status'],
                'reason' => trim(collect([$data['reason'] ?? null, $closingNote, $creditNote])->filter()->join(' | ')) ?: null,
                'changed_by' => $request->user()->id,
            ]);
        });

        $response = back()->with('success', 'Job status updated.');

        // Credit problems never block the job; Finance is warned instead.
        if ($data['status'] === 'confirmed') {
            $warnings = array_filter([$this->creditWarning($job), $this->overdueWarning($job)]);

            if ($warnings) {
                $response->with('warning', implode(' ', $warnings));
            }
        }

        return $response;
    }

    public function destroy(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.delete');
        $this->authorizeVisibility($request, $job);

        if ($blockers = $job->deletionBlockers()) {
            return back()->with('error', "Job {$job->job_no} cannot be deleted: has "
                . implode('; ', $blockers) . '. Cancel the job instead.');
        }

        $job->delete();

        return redirect()->route('jobs.index')->with('success', "Job {$job->job_no} deleted.");
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Where the Back button on a job page goes: the page the job was opened from (the jobs list with its filters, the
     * dashboard, an invoice...). Saving something on the job reloads the job page, so the first page is remembered
     * per job and kept until the job is opened from somewhere else. Falls back to the jobs list.
     */
    private function backUrl(Request $request, Job $job): string
    {
        $key = 'job-back.' . $job->id;
        $previous = url()->previous();
        $jobPath = '/jobs/' . $job->id;
        $path = parse_url($previous, PHP_URL_PATH) ?? '';
        $sameSite = str_starts_with($previous, url('/'));

        // Anything that is not this job (its tabs, edit form, LRs and documents all live under its address) is a new origin.
        parse_str((string) parse_url($previous, PHP_URL_QUERY), $query);
        $isThisJob = str_contains($path, $jobPath . '/') || str_ends_with($path, $jobPath) || (int) ($query['job_id'] ?? 0) === $job->id;
        // A form (new LR, edit expense...) is never a place to go back to: after saving it, it would open empty again.
        $isForm = (bool) preg_match('#/(create|edit|login)$#', $path);

        // With no page before it, Laravel reports the site's home: that is no origin either.
        $isHome = rtrim($previous, '/') === rtrim(url('/'), '/');

        if ($sameSite && ! $isHome && $previous !== $request->fullUrl() && ! $isThisJob && ! $isForm) {
            $request->session()->put($key, $previous);
        }

        return $request->session()->get($key, route('jobs.index'));
    }

    private function validated(Request $request, ?Job $job = null): array
    {
        $data = $request->validate([
            'job_date' => ['required', 'date'],
            'financial_year_id' => ['required', 'exists:financial_years,id'],
            'billing_entity_id' => ['required', 'exists:billing_entities,id'],
            'shipment_type' => ['required', 'in:export,import,domestic'],
            'operation_type' => ['required', 'in:road,rail,sea,air'],
            'customer_id' => ['required', 'exists:customers,id'],
            'consignee_id' => ['nullable', 'exists:consignees,id'],
            'billing_to_customer_id' => ['nullable', 'exists:customers,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'customer_order_no' => ['nullable', 'string', 'max:60'],
            'work_order_no' => ['nullable', 'string', 'max:60'],
            'work_order_date' => ['nullable', 'date'],
            'supplier_name' => ['nullable', 'string', 'max:191'],
            'trade_lane_id' => ['nullable', 'exists:trade_lanes,id'],
            'incoterm_id' => ['nullable', 'exists:incoterms,id'],
            'cargo_id' => ['nullable', 'exists:cargoes,id'],
            'item_details' => ['nullable', 'string', 'max:191'],
            'gross_weight' => ['nullable', 'numeric', 'min:0'],
            'net_weight' => ['nullable', 'numeric', 'min:0'],
            'weight_type' => ['required_unless:operation_type,road', 'nullable', 'in:KGS,MTS'],
            'no_of_packages' => ['nullable', 'integer', 'min:0'],
            'packing_type' => ['nullable', 'string', 'max:60'],
            'volume' => ['nullable', 'numeric', 'min:0'],
            'invoice_value' => ['nullable', 'numeric', 'min:0'],
            'fob_value' => ['nullable', 'numeric', 'min:0'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'exchange_rate' => ['required', 'numeric', 'min:0.000001'],
            'lc_number' => ['nullable', 'string', 'max:60'],
            'lc_date' => ['nullable', 'date'],
            'po_number' => ['nullable', 'string', 'max:60'],
            'loading_point_id' => ['nullable', 'exists:locations,id'],
            'delivery_point_id' => ['nullable', 'exists:locations,id'],
            'transhipment_point_id' => ['nullable', 'exists:locations,id'],
            'port_of_loading_id' => ['nullable', 'exists:ports,id'],
            'port_of_discharge_id' => ['nullable', 'exists:ports,id'],
            'has_transhipment' => ['nullable', 'boolean'],
            'transporter_id' => ['nullable', 'exists:vendors,id'],
            'no_of_vehicles' => ['nullable', 'integer', 'min:0', 'max:999'],
            'carrier_name' => ['nullable', 'string', 'max:191'],
            'vessel_name' => ['nullable', 'string', 'max:191'],
            'voyage_no' => ['nullable', 'string', 'max:60'],
            // A house B/L number belongs to one sea shipment only.
            'hbl_awb_cn_no' => ['nullable', 'string', 'max:60', function (string $attribute, $value, \Closure $fail) use ($request, $job) {
                if ($request->input('operation_type') === 'sea' && $request->input('shipment_type') === 'export' && filled($value) && app(\App\Services\Jobs\SeaBooking::class)->hblTaken((string) $value, $job?->id)) {
                    $fail("House B/L no {$value} is already on another sea export.");
                }
            }],
            'hbl_awb_cn_date' => ['nullable', 'date'],
            'mawb_no' => ['nullable', 'string', 'max:60'],
            'load_type' => ['nullable', 'in:' . implode(',', array_keys(Job::LOAD_TYPES))],
            'freight_terms' => ['nullable', 'in:' . implode(',', array_keys(Job::FREIGHT_TERMS))],
            'coloader_id' => ['nullable', 'exists:agents,id'],
            'agent_id' => ['nullable', 'exists:agents,id'],
            'rake_no' => ['nullable', 'string', 'max:60'],
            'wagon_no' => ['nullable', 'string', 'max:60'],
            'container_no' => ['nullable', 'string', 'max:60'],
            'container_type' => ['nullable', 'string', 'max:40'],
            'sb_no' => ['nullable', 'string', 'max:60'],
            'sb_date' => ['nullable', 'date'],
            'be_no' => ['nullable', 'string', 'max:60'],
            'be_date' => ['nullable', 'date'],
            'leo_date' => ['nullable', 'date'],
            'leo_time' => ['nullable', 'date_format:H:i'],
            'export_date' => ['nullable', 'date'],
            'etd' => ['nullable', 'date'],
            'eta' => ['nullable', 'date', 'after_or_equal:etd'],
            'cut_off_on' => ['nullable', 'date'],
            'is_dangerous' => ['nullable', 'boolean'],
            'imo_class' => ['nullable', 'required_if:is_dangerous,1', 'regex:/^[1-9](\.[1-6])?$/'],
            'un_number' => ['nullable', 'required_if:is_dangerous,1', 'regex:/^(UN)?\s?\d{4}$/i'],
            'is_reefer' => ['nullable', 'boolean'],
            'reefer_temp_c' => ['nullable', 'required_if:is_reefer,1', 'numeric', 'between:-60,40'],
            'fumigation_required' => ['nullable', 'boolean'],
            'phyto_required' => ['nullable', 'boolean'],
            'coo_required' => ['nullable', 'boolean'],
            'status' => ['required', 'in:' . implode(',', array_keys(Job::STATUSES))],
            'remarks' => ['nullable', 'string', 'max:2000'],
        ], [
            'imo_class.required_if' => 'Enter the IMO class of the dangerous goods (for example 3 or 4.1).',
            'imo_class.regex' => 'The IMO class is a number from 1 to 9, with a division where there is one (for example 4.1).',
            'un_number.required_if' => 'Enter the UN number of the dangerous goods (for example UN1263).',
            'un_number.regex' => 'The UN number is four digits, for example UN1263.',
            'reefer_temp_c.required_if' => 'Enter the temperature the refrigerated cargo must be carried at.',
        ]);

        // An unticked box is simply absent from the form, so each one is read as a yes or no; otherwise a box could never be cleared.
        foreach (['fumigation_required', 'phyto_required', 'coo_required', 'has_transhipment', 'is_dangerous', 'is_reefer'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        $data['imo_class'] = $data['is_dangerous'] ? ($data['imo_class'] ?? null) : null;
        $data['un_number'] = $data['is_dangerous'] && filled($data['un_number'] ?? null) ? 'UN' . substr(preg_replace('/\D/', '', $data['un_number']), 0, 4) : null;
        $data['reefer_temp_c'] = $data['is_reefer'] ? ($data['reefer_temp_c'] ?? null) : null;

        // A road job's cargo, route, transporter and customs are entered per truck on the LR, which
        // fills the job's empty fields; the job form neither sets nor clears them.
        if ($data['operation_type'] === 'road') {
            $data = array_diff_key($data, array_flip(self::ROAD_FIELDS_ON_LR));
        }

        return $data;
    }

    private function formData(Request $request): array
    {
        return [
            'customers' => Customer::where('is_active', true)->orderBy('name')->get(['id', 'name', 'sanction_status']),
            'consignees' => Consignee::where('is_active', true)->orderBy('name')->get(),
            'vendors' => Vendor::where('is_active', true)->transporters()->orderBy('name')->get(),
            'agents' => Agent::where('is_active', true)->orderBy('name')->get(),
            'projects' => Project::where('is_active', true)->orderBy('name')->get(),
            'cargoes' => Cargo::where('is_active', true)->orderBy('name')->get(),
            'currencies' => Currency::where('is_active', true)->orderBy('code')->get(),
            'locations' => Location::where('is_active', true)->orderBy('name')->get(),
            'ports' => Port::where('is_active', true)->orderBy('name')->get(),
            'incoterms' => Incoterm::where('is_active', true)->orderBy('code')->get(),
            'entities' => BillingEntity::where('is_active', true)->orderBy('name')->get(),
            'financialYears' => FinancialYear::orderByDesc('starts_on')->get(),
            'tradeLanes' => TradeLane::where('is_active', true)->orderBy('name')->get(),
            'modes' => $this->availableModes($request->user()),
        ] + \App\Support\QuickAdd::lists($request->user());
    }

    /** A scoped user only ever sees the modes they are allowed to work in. */
    private function availableModes($user)
    {
        $modes = collect(Job::OPERATION_TYPES);

        if ($user?->isOperationScoped()) {
            $modes = $modes->only($user->allowedOperationTypes());
        }

        return $modes;
    }

    /**
     * Runs the compliance screen and records every hit. Returns a message when
     * a hard block stops the job, or null when it may proceed (a restricted
     * finding is recorded as a warning and left for Admin to override).
     */
    private function complianceBlocker(Job $job): ?string
    {
        $findings = $this->compliance->screen($job);

        if ($findings->isEmpty()) {
            return null;
        }

        $this->compliance->record($job, $findings);

        $blocks = $findings->where('severity', ComplianceScreener::SEVERITY_BLOCK);

        if ($blocks->isEmpty()) {
            return null;
        }

        return 'Blocked by compliance: ' . $blocks->pluck('message')->join(' ');
    }

    /** Warns when confirming a job would take the customer past its credit limit. */
    /**
     * Why a job for this customer would be held for approval, when credit control is switched on. Empty when it is not on,
     * or when there is nothing to hold it for.
     *
     * @return array<int, string>
     */
    private function creditHolds(Job $job): array
    {
        if (! \App\Models\Setting::get('credit.enforce', false)) {
            return [];
        }

        $holds = array_filter([$this->creditWarning($job), $this->overdueWarning($job)]);

        if (\App\Models\Setting::get('credit.require_kyc', false) && $job->customer && ! $job->customer->isKycVerified()) {
            $holds[] = $job->customer->name . ' has not been KYC-verified yet (missing or unchecked: ' . implode(', ', $job->customer->kycGaps()) . ').';
        }

        return array_values($holds);
    }

    private function creditWarning(Job $job): ?string
    {
        $customer = $job->customer;
        $headroom = $customer?->creditHeadroom();

        if ($headroom === null || $headroom > 0) {
            return null;
        }

        return sprintf(
            '%s is over its credit limit of %s by %s. Finance should review before this job is worked.',
            $customer->name,
            number_format((float) $customer->credit_limit, 2),
            number_format(abs($headroom), 2)
        );
    }
    /**
     * Repeat business: opens the new-job form filled with this job's parties, lane, cargo and route.
     * The copy still needs its own approved quotation, so nothing is saved until one is chosen.
     */
    public function clone(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('jobs.create');
        $this->authorizeVisibility($request, $job);
        $this->guardOperationType($request, $job->operation_type);

        return redirect()->route('jobs.create', ['clone_of' => $job->id])
            ->with('info', "Copying {$job->job_no}. Choose the approved quotation for the new job, check the details, then save.");
    }

    /** The job form's Cargo, Route, Road and Customs & compliance fields, which road jobs keep on the LR instead. */
    public const ROAD_FIELDS_ON_LR = [
        // Cargo
        'cargo_id', 'item_details', 'gross_weight', 'net_weight', 'weight_type', 'no_of_packages', 'volume', 'packing_type',
        // Route
        'loading_point_id', 'delivery_point_id', 'transhipment_point_id', 'etd', 'eta', 'cut_off_on', 'port_of_loading_id', 'port_of_discharge_id',
        // Road
        'transporter_id', 'no_of_vehicles', 'export_date',
        // Customs & compliance
        'sb_no', 'sb_date', 'be_no', 'be_date', 'leo_date', 'leo_time', 'incoterm_id', 'is_dangerous', 'imo_class', 'un_number',
        'is_reefer', 'reefer_temp_c', 'fumigation_required', 'phyto_required', 'coo_required', 'has_transhipment',
    ];

    /** What a cloned job takes from the original: none of the shipment-specific references (bills, LR, dates, invoices, vehicles). */
    private const CLONED = [
        'billing_entity_id', 'shipment_type', 'operation_type', 'customer_id', 'consignee_id',
        'billing_to_customer_id', 'project_id', 'supplier_name', 'trade_lane_id',
        'incoterm_id', 'cargo_id', 'item_details', 'gross_weight', 'net_weight', 'weight_type',
        'no_of_packages', 'packing_type', 'volume', 'currency_id', 'exchange_rate',
        'loading_point_id', 'delivery_point_id', 'transhipment_point_id', 'port_of_loading_id',
        'port_of_discharge_id', 'has_transhipment', 'transporter_id', 'no_of_vehicles', 'carrier_name',
        'agent_id', 'coloader_id', 'fumigation_required', 'phyto_required', 'coo_required',
    ];

    /** Approved customer quotations not yet turned into a job: the only ones a new job can be booked against. */
    private function convertibleQuotations()
    {
        return Quotation::with('customer')
            ->where('status', 'approved')->where('direction', 'sale')
            ->orderByDesc('quotation_date')->orderByDesc('id')
            ->get();
    }

    /** Why a job cannot be booked against this quotation, or null when it can. */
    private function quotationProblem(?Quotation $quotation, int $customerId): ?string
    {
        return match (true) {
            $quotation === null => 'Choose the approved quotation this job is booked against.',
            $quotation->status === 'converted' => "Quotation {$quotation->quotation_no} has already been turned into a job. Revise it for a new shipment.",
            ! $quotation->canConvertToJob() => "Quotation {$quotation->quotation_no} is {$quotation->statusLabel()}. Only an approved customer quotation can be booked as a job.",
            (int) $quotation->customer_id !== $customerId => "Quotation {$quotation->quotation_no} was given to {$quotation->customer?->name}, not to this customer.",
            default => null,
        };
    }

    /** Warns when the customer already has invoices past their credit days. */
    private function overdueWarning(Job $job): ?string
    {
        $customer = $job->customer;
        $overdue = $customer?->overdueInvoices();

        if (! $overdue || $overdue->isEmpty()) {
            return null;
        }

        return sprintf(
            '%s has %d overdue invoice(s) totalling %s, the oldest %d day(s) past its due date (credit terms: %s days). Finance should review before more work is done.',
            $customer->name,
            $overdue->count(),
            number_format($overdue->sum(fn ($i) => $i->balanceDue()), 2),
            $overdue->max(fn ($i) => $i->ageingDays()),
            $customer->credit_days ?? 'not set'
        );
    }

    private function guardOperationType(Request $request, string $operationType): void
    {
        $user = $request->user();

        abort_if(
            $user->isOperationScoped() && ! in_array($operationType, $user->allowedOperationTypes(), true),
            403,
            'You are not permitted to work on this operation type.'
        );
    }

    private function authorizeVisibility(Request $request, Job $job): void
    {
        $user = $request->user();

        abort_if(
            $user->isOperationScoped() && ! in_array($job->operation_type, $user->allowedOperationTypes(), true),
            404
        );
    }
}
