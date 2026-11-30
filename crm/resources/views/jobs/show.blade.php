@extends('layouts.app')

@section('title', $job->job_no)

@section('content')
    <div class="page-head">
        <div>
            @php
                // Names the page the Back button returns to, from its address.
                $backPath = trim((string) parse_url($backUrl, PHP_URL_PATH), '/');
                $backLabel = match (true) {
                    str_ends_with($backPath, 'dashboard') => 'Dashboard',
                    (bool) preg_match('#(^|/)jobs$#', $backPath) => 'Jobs',
                    str_contains($backPath, 'invoices') => 'Invoice',
                    str_contains($backPath, 'quotations') => 'Quotation',
                    str_contains($backPath, 'master-shipments') => 'Master shipment',
                    str_contains($backPath, 'vehicles') => 'Vehicles',
                    str_contains($backPath, 'lr') => 'LRs',
                    str_contains($backPath, 'reports') => 'Report',
                    default => 'Back',
                };
            @endphp
            <a href="{{ $backUrl }}" class="btn btn-sm btn-outline-secondary mb-2" title="Back to where you opened this job"><i class="bi bi-arrow-left me-1"></i> {{ $backLabel === 'Back' ? 'Back' : 'Back to ' . $backLabel }}</a>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <h1 class="mb-0 num">{{ $job->job_no }}</h1>
                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($job->status) }}">{{ $job->statusLabel() }}</span>
                <button type="button" class="btn btn-sm btn-link px-1 py-0 no-print" data-bs-toggle="modal" data-bs-target="#status-modal" title="See what is open before closing{{ auth()->user()->can('jobs.edit') ? ', or change the status' : '' }}">
                    <i class="bi bi-sliders me-1" aria-hidden="true"></i>{{ auth()->user()->can('jobs.edit') ? 'Change status' : 'Closure checklist' }}
                </button>
                @include('partials.mode-tag', ['class' => 'mode-tag--lg'])
                @if ($job->is_dangerous)<span class="badge-soft badge-red">DG {{ $job->imo_class }} &middot; {{ $job->un_number }}</span>@endif
                @if ($job->is_reefer)<span class="badge-soft badge-blue">Reefer {{ $job->reefer_temp_c !== null ? ($job->reefer_temp_c > 0 ? '+' : '') . rtrim(rtrim(number_format((float) $job->reefer_temp_c, 1), '0'), '.') . ' °C' : '' }}</span>@endif
            </div>
            <p>
                {{ $job->customer?->name }}
                @if ($job->tradeLane) &middot; {{ $job->tradeLane->name }} @endif
                &middot; booked @shortdate($job->job_date)
            </p>
        </div>
        @php
            // The main button follows the job's stage: add units while it moves, invoice once delivered, collect once billed.
            // A road job's trucks come in through their LR, which adds the truck to the job on save.
            $unitLabel = \App\Support\UnitLabels::for($job->operation_type);
            $addUnit = $job->isClosed() ? null : ($job->operation_type === 'road'
                ? (auth()->user()->can('lr.create') ? ['url' => route('lr.create', ['job_id' => $job->id]), 'icon' => 'receipt', 'label' => 'Add LR'] : null)
                : (auth()->user()->can('vehicles.create') ? ['url' => route('vehicles.create', $job), 'icon' => $unitLabel['icon'], 'label' => 'Add ' . $unitLabel['noun']] : null));
            $toCollect = auth()->user()->can('receipts.create') ? (\App\Services\Jobs\JobStatement::snapshot([$job->id])[$job->id]['to_collect'] ?? 0) : 0;
            $mainAction = match (true) {
                in_array($job->status, ['draft', 'confirmed', 'in_transit', 'under_clearance'], true) => $addUnit,
                in_array($job->status, ['delivered', 'docs_pending', 'billing_pending'], true) && auth()->user()->can('invoices.create')
                    => ['url' => route('invoices.create', $job), 'icon' => 'file-earmark-plus', 'label' => 'Raise invoice'],
                $job->status === 'billed' && $toCollect > 0
                    => ['url' => route('receipts.create', ['customer_id' => ($job->billingToCustomer ?? $job->customer)?->id]), 'icon' => 'cash-coin', 'label' => 'Record payment'],
                default => null,
            };
        @endphp
        <div class="d-flex gap-2 flex-wrap no-print">
            @if ($mainAction)
                <a href="{{ $mainAction['url'] }}" class="btn btn-accent"><i class="bi bi-{{ $mainAction['icon'] }} me-1" aria-hidden="true"></i> {{ $mainAction['label'] }}</a>
            @endif
            {{-- Closing a billed job: one click once its checklist is clear; otherwise the button says what is open. --}}
            @if ($job->status === 'billed' && auth()->user()->can('jobs.close'))
                @if ($closure['ok'])
                    <form method="POST" action="{{ route('jobs.status', $job) }}" id="close-job" data-confirm="Close job {{ $job->job_no }}? A closed job can no longer be edited.">
                        @csrf @method('PATCH')
                        <input type="hidden" name="status" value="closed">
                        <input type="hidden" name="reason" value="Closed from the job page.">
                        <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Close job</button>
                    </form>
                @else
                    <button type="button" id="close-job" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#status-modal" title="Still open: {{ implode('; ', $closure['open']) }}">
                        <i class="bi bi-lock me-1" aria-hidden="true"></i> Close job · {{ count($closure['open']) }} open
                    </button>
                @endif
            @endif
            @include('partials.email-menu', ['context' => 'job', 'model' => $job])
            <div class="dropdown">
                <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-three-dots me-1"></i> Actions
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    {{-- Grouped: add to the job, print its papers, go to its other screens, then edit. --}}
                    <h6 class="dropdown-header">Add</h6>
                    @if ($addUnit && $addUnit !== $mainAction)
                        <a class="dropdown-item" href="{{ $addUnit['url'] }}"><i class="bi bi-{{ $addUnit['icon'] }} me-2"></i> {{ $addUnit['label'] }}</a>
                    @endif
                    {{-- Costs are added on the Costs tab, invoices and the cost sheet on Sell & Invoices: not repeated here. --}}
                    @can('jobs.create')
                        @if (! $job->parent_job_id && ! $job->isClosed())
                            <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#leg-modal">
                                <i class="bi bi-signpost-2 me-2"></i> Add a leg (another mode)
                            </button>
                        @endif
                        <form method="POST" action="{{ route('jobs.clone', $job) }}">
                            @csrf
                            <button type="submit" class="dropdown-item">
                                <i class="bi bi-copy me-2"></i> Clone as a new job
                            </button>
                        </form>
                    @endcan

                    <hr class="dropdown-divider">
                    <h6 class="dropdown-header">Print</h6>
                    <a class="dropdown-item" href="{{ route('jobs.cover-sheet', $job) }}" target="_blank">
                        <i class="bi bi-printer me-2"></i> Job file cover sheet
                    </a>
                    @foreach (app(\App\Services\Documents\JobDocuments::class)->available($job) as $docKey => $docLabel)
                        <a class="dropdown-item" href="{{ route('jobs.print-document', [$job, $docKey]) }}" target="_blank">
                            <i class="bi bi-file-earmark-text me-2"></i> {{ $docLabel }}
                        </a>
                    @endforeach

                    @can('compliance.view')
                        <hr class="dropdown-divider">
                        <h6 class="dropdown-header">Go to</h6>
                        <a class="dropdown-item" href="{{ route('compliance.screen', $job) }}">
                            <i class="bi bi-shield-check me-2"></i> Compliance screen
                        </a>
                    @endcan
                    @can('jobs.edit')
                        @unless ($job->isClosed())
                            <hr class="dropdown-divider">
                            <a class="dropdown-item" href="{{ route('jobs.edit', $job) }}">
                                <i class="bi bi-pencil me-2"></i> Edit job
                            </a>
                        @endunless
                    @endcan
                </div>
            </div>
        </div>
    </div>

    {{-- Status and closing, from the header: what is still open before the job can close, and the status put right by
         hand. Opens by itself when a status change came back with an error. --}}
    @php $statusErrors = collect(['status', 'reason', 'override_reason', 'credit_override_reason'])->contains(fn ($k) => $errors->has($k)); @endphp
    <div class="modal fade" id="status-modal" tabindex="-1" aria-labelledby="status-modal-title" aria-hidden="true" @if ($statusErrors) data-open-on-load @endif>
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5" id="status-modal-title">Status · {{ $job->statusLabel() }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted-2" style="font-size: .84rem;">
                        The status changes by itself as {{ strtolower(\App\Support\UnitLabels::title($job->operation_type, true)) }} move, documents arrive and invoices are issued.
                        Change it here only to put it right.
                        @if ($job->status === 'billed' && auth()->user()->can('jobs.close')) Use <strong>Close job</strong> at the top when the checklist is clear. @endif
                    </p>
                    <div class="row g-3">
                        <div class="col-lg-6">
                            <div class="card h-100" id="closure-checklist">
                                <div class="card-header">
                                    <h3 class="h6 mb-0">Closure checklist</h3>
                                    @if ($closure['ok'])
                                        <span class="badge-soft badge-green">Ready to close</span>
                                    @else
                                        <span class="badge-soft badge-amber">{{ count($closure['open']) }} open</span>
                                    @endif
                                </div>
                        <ul class="list-group list-group-flush">
                            @foreach ($closure['checks'] as $check)
                                <li class="list-group-item d-flex gap-2 align-items-start" style="background: transparent;">
                                    <i class="bi bi-{{ $check['ok'] ? 'check-circle-fill text-success' : 'x-circle-fill text-danger' }} mt-1"></i>
                                    <div>
                                        <div class="fw-650" style="font-size: .86rem;">{{ $check['label'] }}</div>
                                        <div class="text-muted-2" style="font-size: .78rem;">{{ $check['detail'] }}</div>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                            </div>
                        </div>
                        @can('jobs.edit')
                            <div class="col-lg-6" id="status-override">
                                <form method="POST" action="{{ route('jobs.status', $job) }}">
                                    @csrf @method('PATCH')
                                    <div class="mb-3">
                                        <label class="form-label" for="new_status">New status</label>
                                        <select id="new_status" name="status" class="form-select" required>
                                            @foreach (\App\Models\Job::STATUSES as $value => $label)
                                                @continue($value === 'closed' && ! auth()->user()->hasPermission('jobs.close'))
                                                @continue($value === 'cancelled' && ! auth()->user()->hasPermission('jobs.finalise'))
                                                <option value="{{ $value }}" @selected($job->status === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @if (! empty($creditHolds))
                                        <div class="alert alert-warning">
                                            <strong>Held for approval before it can be confirmed:</strong>
                                            <ul class="mb-2">@foreach ($creditHolds as $hold)<li>{{ $hold }}</li>@endforeach</ul>
                                            @if (auth()->user()->hasPermission('invoices.finalise'))
                                                <label class="form-label" for="credit_override_reason">Credit override reason (needed to confirm)</label>
                                                <textarea id="credit_override_reason" name="credit_override_reason" rows="2" class="form-control" placeholder="Why is it right to go ahead? At least 10 characters."></textarea>
                                            @else
                                                Finance or Admin must confirm this job.
                                            @endif
                                        </div>
                                    @endif
                                    <div class="mb-3">
                                        <label class="form-label" for="status_reason">Reason</label>
                                        <textarea id="status_reason" name="reason" rows="3" class="form-control"
                                                  placeholder="Why is the status changing?"></textarea>
                                    </div>
                                    @unless ($closure['ok'])
                                        @if (auth()->user()->hasPermission('jobs.finalise'))
                                            <div class="mb-3">
                                                <label class="form-label" for="override_reason">Override reason <span class="text-muted-2">(only to close with open items)</span></label>
                                                <textarea id="override_reason" name="override_reason" rows="2" class="form-control"
                                                          placeholder="Why is it right to close this job with the items above still open?"></textarea>
                                            </div>
                                        @endif
                                    @endunless
                                    <button type="submit" class="btn btn-primary w-100">Update status</button>
                                    <div class="form-text mt-2" style="font-size: .74rem;">
                                        Closing needs Close rights and cancelling needs Finalise rights. Closing with checklist items still open needs both (Admin).
                                    </div>
                                </form>
                            </div>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
    @php $overview = app(\App\Services\Jobs\JobOverview::class)->for($job, auth()->user()); @endphp
    @include('jobs._overview')
    @if ($job->operation_type === 'air' && ($chargeable = \App\Support\ChargeableWeight::for($job)))
        <p class="text-muted-2 mb-3" style="font-size: .82rem;" title="Greater of gross and volumetric (166.67 kg per cbm), rounded up to 0.5 kg"><i class="bi bi-airplane me-1" aria-hidden="true"></i>Chargeable {{ rtrim(rtrim(number_format($chargeable['chargeable_kg'], 1), '0'), '.') }} kg ({{ $chargeable['basis'] }})</p>
    @endif

    {{-- Above the tabs only what concerns the whole job: a leg's link to its other legs, and a house under its master. --}}
    @include('jobs._legs')

    @if ($job->master)
        <div class="alert alert-info d-flex flex-wrap align-items-center gap-2 mb-3">
            <i class="bi bi-diagram-3"></i>
            <span>House shipment under master <strong class="num">{{ $job->master->master_no }}</strong> ({{ $job->master->jobs()->count() }} house shipments).</span>
            @can('jobs.view')<a href="{{ route('master-shipments.show', $job->master) }}" class="ms-auto">Open master</a>@endcan
        </div>
    @endif

    @php
        // The Shipment tab: the panels the mode and direction need (booking, stages, clearance, B/L, detention, cover).
        $shipment = [
            'clearance' => ! empty($importClearance),
            'insurance' => $insurances !== null,
            'licence' => $licenceOptions !== null && ($licenceOptions->isNotEmpty() || $job->licence_id),
            'detention' => ! empty($containerDetention),
            'booking' => ! empty($seaBooking),
            'stages' => ! empty($exportStages),
            'bl' => ! empty($bl),
            'realisation' => $job->shipment_type === 'export' && ! $job->isLeg() && auth()->user()->can('export_realisation.view'),
        ];
        $hasShipment = in_array(true, $shipment, true);
    @endphp

    {{-- Tabs with what is in them, and a warning dot where something waits (from JobOverview). The bar stays at the top. --}}
    @php
        $tabs = $overview['tabs'];
        // The tab that opens first follows the job's stage: units while it moves, documents once delivered, then the money.
        // At the money stage the Operation role opens Costs and everyone else (Accounts, Admin) Sell & Invoices. A link to a tab wins.
        $openTab = match (true) {
            // Back from a cost plan row that needs correcting: the Costs tab, with that row's form open.
            old('_cost_plan_row') !== null => 'tab-costs',
            in_array($job->status, ['delivered', 'docs_pending'], true) && auth()->user()->can('documents.view') => 'tab-documents',
            in_array($job->status, ['billing_pending', 'billed', 'closed'], true) => auth()->user()->role?->slug === \App\Models\Role::OPERATION ? 'tab-costs' : 'tab-money',
            default => 'tab-vehicles',
        };
        $tabOn = fn (string $id) => $openTab === $id ? 'active' : '';
        $paneOn = fn (string $id) => $openTab === $id ? 'show active' : '';
    @endphp
    <ul class="nav nav-tabs mb-3 job-tabs" role="tablist" data-job-tabs="{{ $job->id }}">
        <li class="nav-item"><button class="nav-link {{ $tabOn('tab-vehicles') }}" data-bs-toggle="tab" data-bs-target="#tab-vehicles" type="button">
            {{ \App\Support\UnitLabels::title($job->operation_type, true) }}{{ $job->operation_type === 'road' && auth()->user()->can('lr.view') ? ' & LRs' : '' }}
            <span class="badge-soft badge-grey ms-1" title="Delivered of all">{{ $tabs['units'] }}</span>
            @if ($tabs['units_alert'])<span class="tab-alert" title="{{ $tabs['units_alert'] }} waiting">{{ $tabs['units_alert'] }}</span>@endif
        </button></li>
        @if ($hasShipment)
            <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-shipment" type="button">Shipment</button></li>
        @endif
        @can('documents.view')
            <li class="nav-item"><button class="nav-link {{ $tabOn('tab-documents') }}" data-bs-toggle="tab" data-bs-target="#tab-documents" type="button">
                Documents <span class="badge-soft badge-grey ms-1" title="Originals for billing in hand">{{ $tabs['documents'] }}</span>
                @if ($tabs['documents_alert'])<span class="tab-alert" title="{{ $tabs['documents_alert'] }} missing for billing">{{ $tabs['documents_alert'] }}</span>@endif
            </button></li>
        @endcan
        <li class="nav-item"><button class="nav-link {{ $tabOn('tab-costs') }}" data-bs-toggle="tab" data-bs-target="#tab-costs" type="button">
            Costs @if ($tabs['costs_alert'])<span class="tab-alert" title="{{ $tabs['costs_alert'] }} waiting">{{ $tabs['costs_alert'] }}</span>@endif
        </button></li>
        <li class="nav-item"><button class="nav-link {{ $tabOn('tab-money') }}" data-bs-toggle="tab" data-bs-target="#tab-money" type="button">
            Sell &amp; Invoices @if ($tabs['money_alert'])<span class="tab-alert" title="{{ $tabs['money_alert'] }} waiting">{{ $tabs['money_alert'] }}</span>@endif
        </button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-details" type="button">Job details</button></li>
        <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-notes" type="button">Notes &amp; history @if ($tabs['notes'])<span class="badge-soft badge-grey ms-1">{{ $tabs['notes'] }}</span>@endif</button></li>
    </ul>

    <div class="tab-content">
        {{-- Vehicles + milestone timeline --}}
        <div class="tab-pane fade {{ $paneOn('tab-vehicles') }}" id="tab-vehicles">
            @include('jobs._bulk-units')

            @include('jobs._units-tab')

            {{-- A road job's LRs (also cancelled ones and those not on a truck yet), each openable, printable and editable. --}}
            @if ($job->operation_type === 'road')
                @can('lr.view')
                <div class="mt-3" id="tab-lrs">
                    <div class="card">
                        <div class="card-header">
                            <h2>All LRs on this job <span class="badge-soft badge-grey ms-1">{{ $lrs->count() }}</span></h2>
                            <div class="d-flex gap-2 flex-wrap">
                                @can('lr.create')
                                    @unless ($job->isClosed())
                                        <a href="{{ route('lr.create', ['job_id' => $job->id]) }}" class="btn btn-sm btn-accent"><i class="bi bi-plus-lg me-1"></i> Add LR</a>
                                    @endunless
                                @endcan
                                <a href="{{ route('lr.index', ['job_id' => $job->id]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-box-arrow-up-right me-1"></i> Open in LR Management</a>
                            </div>
                        </div>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>LR no</th>
                                        <th>Date</th>
                                        <th>Vehicle</th>
                                        <th class="d-none d-lg-table-cell">Consignee &amp; destination</th>
                                        <th class="text-end d-none d-md-table-cell">Weight</th>
                                        <th class="d-none d-md-table-cell">Transporter</th>
                                        <th>Status</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($lrs as $lr)
                                        <tr>
                                            <td><a href="{{ route('lr.show', $lr) }}" class="table-link num fw-650">{{ $lr->lr_no }}</a>
                                                @if ($lr->lr_type)<div class="text-muted-2" style="font-size:.72rem;">{{ $lr->lr_type }}</div>@endif</td>
                                            <td class="num">@shortdate($lr->lr_date)</td>
                                            <td class="num">{{ $lr->vehicle_no ?? '—' }}
                                                @if ($lr->jobVehicle)<div style="font-size:.72rem;"><span class="badge-soft badge-{{ \App\Support\Format::statusTone($lr->jobVehicle->status) }}">{{ ucfirst(str_replace('_', ' ', $lr->jobVehicle->status)) }}</span></div>@endif</td>
                                            <td class="d-none d-lg-table-cell" style="font-size:.84rem;">{{ $lr->consignee_name ?? '—' }}<div class="text-muted-2" style="font-size:.74rem;">{{ trim(($lr->from_place ?? '') . ' → ' . ($lr->to_place ?? ''), ' →') ?: '—' }}</div></td>
                                            <td class="text-end num d-none d-md-table-cell">{{ $lr->charged_weight ?? $lr->actual_weight ? rtrim(rtrim(number_format((float) ($lr->charged_weight ?? $lr->actual_weight), 3), '0'), '.') . ' ' . ($lr->weight_unit ?? '') : '—' }}</td>
                                            <td class="d-none d-md-table-cell" style="font-size:.84rem;">{{ $lr->transporter?->name ?? '—' }}</td>
                                            <td><span class="badge-soft badge-{{ ['used' => 'green', 'cancelled' => 'red', 'issued' => 'blue'][$lr->status] ?? 'grey' }}">{{ ucfirst($lr->status) }}</span></td>
                                            <td class="text-end text-nowrap">
                                                <a href="{{ route('lr.show', $lr) }}" class="btn btn-sm btn-outline-secondary" title="View"><i class="bi bi-eye"></i></a>
                                                <a href="{{ route('lr.print', $lr) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Print"><i class="bi bi-printer"></i></a>
                                                <a data-download href="{{ route('lr.pdf', $lr) }}" class="btn btn-sm btn-outline-secondary" title="Download PDF"><i class="bi bi-file-earmark-pdf"></i></a>
                                                @can('lr.edit')
                                                    @if ($lr->status !== 'cancelled')<a href="{{ route('lr.edit', $lr) }}" class="btn btn-sm btn-outline-secondary" title="Edit"><i class="bi bi-pencil"></i></a>@endif
                                                @endcan
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8"><div class="empty-state"><i class="bi bi-receipt"></i><p>No LR on this job yet. Adding an LR also adds its truck to the job.</p></div></td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                @endcan
            @endif
        </div>

        {{-- Shipment: booking, stages, clearance, B/L, detention, insurance, licence, realisation, as the mode needs. --}}
        @if ($hasShipment)
            <div class="tab-pane fade" id="tab-shipment">
                @include('jobs._shipment-tab')
            </div>
        @endif


        {{-- The job's money in plain words: the partial makes two panes, Sell & Invoices (#tab-money) and Costs (#tab-costs). --}}
        @include('jobs._cost-and-sell')

        {{-- Job details --}}
        <div class="tab-pane fade" id="tab-details">
            <div class="row g-3">
                @php
                    $blocks = [
                        'Parties' => [
                            'Customer' => $job->customer?->name,
                            'Consignee' => $job->consignee?->name,
                            'Billing to' => $job->billingToCustomer?->name ?? $job->customer?->name,
                            'Booking account' => $job->billingEntity?->name,
                            'Project' => $job->project?->name,
                            'Customer order no' => $job->customer_order_no,
                            'Supplier' => $job->supplier_name,
                        ],
                        'Cargo' => [
                            'Cargo' => $job->cargo?->name,
                            'Item details' => $job->item_details,
                            'Gross weight' => $job->gross_weight ? $job->gross_weight . ' ' . $job->weight_type : null,
                            'Net weight' => $job->net_weight ? $job->net_weight . ' ' . $job->weight_type : null,
                            'Packages' => $job->no_of_packages,
                            'Packing type' => $job->packing_type,
                            'Volume' => $job->volume,
                        ],
                        'Route' => [
                            'Trade lane' => $job->tradeLane?->name,
                            'Loading point' => $job->loadingPoint?->name,
                            'Delivery point' => $job->deliveryPoint?->name,
                            'Transporter' => $job->transporter?->name,
                            'Agent' => $job->agent?->name,
                            'Co-loader' => $job->coloader?->name,
                            'Vessel / voyage' => $job->operation_type === 'sea' ? ($job->vessel_name ? $job->vessel_name . ' / ' . $job->voyage_no : null) : false,
                            'MAWB' => $job->operation_type === 'air' ? $job->mawb_no : false,
                            'House B/L' => $job->operation_type === 'sea' ? $job->hbl_awb_cn_no : false,
                            'Master B/L' => $job->operation_type === 'sea' ? $job->mawb_no : false,
                            'Load type' => $job->operation_type === 'sea' ? (\App\Models\Job::LOAD_TYPES[$job->load_type] ?? null) : false,
                            'Freight terms' => $job->operation_type === 'sea' ? (\App\Models\Job::FREIGHT_TERMS[$job->freight_terms] ?? null) : false,
                            'Carrier booking' => $job->operation_type === 'sea' ? $job->booking_no : false,
                            'Container' => in_array($job->operation_type, ['sea', 'rail'], true) ? $job->container_no : false,
                            'Due to leave (ETD)' => $job->etd ? \App\Support\Format::date($job->etd) : null,
                            'Due to arrive (ETA)' => $job->eta ? \App\Support\Format::date($job->eta) . ($job->eta->lt(now()->startOfDay()) && in_array($job->status, \App\Models\Job::OPEN_STATUSES, true) && ! in_array($job->status, ['delivered', 'docs_pending', 'billing_pending'], true) ? ' (running late)' : '') : null,
                            'Cut-off' => $job->cut_off_on ? \App\Support\Format::date($job->cut_off_on) : null,
                        ],
                        'Customs & value' => [
                            'Shipping Bill' => $job->shipment_type === 'export' ? ($job->sb_no ? $job->sb_no . ' — ' . \App\Support\Format::date($job->sb_date) : null) : false,
                            'Bill of Entry' => $job->shipment_type === 'import' ? ($job->be_no ? $job->be_no . ' — ' . \App\Support\Format::date($job->be_date) : null) : false,
                            'LEO' => $job->shipment_type === 'export' ? ($job->leo_date ? \App\Support\Format::date($job->leo_date) . ' ' . substr((string) $job->leo_time, 0, 5) : null) : false,
                            'Invoice value' => $job->invoice_value ? ($job->currency?->code . ' ' . \App\Support\Format::money($job->invoice_value)) : null,
                            'FOB value' => $job->fob_value ? ($job->currency?->code . ' ' . \App\Support\Format::money($job->fob_value)) : null,
                            'Exchange rate' => $job->exchange_rate,
                            'LC number' => $job->lc_number,
                            'PO number' => $job->po_number,
                        ],
                    ];
                @endphp

                {{-- A field that does not apply to this mode or direction (false) is left out; an empty one is hidden until asked for. --}}
                @php
                    $blocks = array_map(fn ($rows) => array_filter($rows, fn ($v) => $v !== false), $blocks);
                    $emptyCount = collect($blocks)->flatten()->reject(fn ($v) => filled($v))->count();
                @endphp
                @if ($emptyCount)
                    <div class="col-12 d-flex justify-content-end">
                        <button type="button" class="btn btn-sm btn-link px-0" data-show-empty aria-pressed="false">
                            <i class="bi bi-eye me-1" aria-hidden="true"></i> <span>Show {{ $emptyCount }} empty {{ \Illuminate\Support\Str::plural('field', $emptyCount) }}</span>
                        </button>
                    </div>
                @endif
                @foreach ($blocks as $heading => $rows)
                    <div class="col-lg-6">
                        <div class="card h-100">
                            <div class="card-header"><h2>{{ $heading }}</h2></div>
                            <div class="table-wrap">
                                <table class="table">
                                    <tbody>
                                        @foreach ($rows as $label => $value)
                                            <tr @unless (filled($value)) class="detail-empty d-none" @endunless>
                                                <td class="text-muted-2" style="width: 45%;">{{ $label }}</td>
                                                <td class="fw-650">{{ filled($value) ? $value : '—' }}</td>
                                            </tr>
                                        @endforeach
                                        @unless (collect($rows)->contains(fn ($v) => filled($v)))
                                            <tr class="detail-none"><td colspan="2" class="text-muted-2" style="font-size: .84rem;">Nothing recorded yet.</td></tr>
                                        @endunless
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endforeach

                @if ($job->fumigation_required || $job->phyto_required || $job->coo_required)
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header"><h2>Compliance requirements</h2></div>
                            <div class="card-body d-flex flex-wrap gap-2">
                                @if ($job->fumigation_required) <span class="badge-soft badge-amber"><i class="bi bi-check2"></i> Fumigation</span> @endif
                                @if ($job->phyto_required) <span class="badge-soft badge-amber"><i class="bi bi-check2"></i> Phytosanitary</span> @endif
                                @if ($job->coo_required) <span class="badge-soft badge-amber"><i class="bi bi-check2"></i> Certificate of Origin</span> @endif
                            </div>
                        </div>
                    </div>
                @endif

                @if ($job->remarks)
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header"><h2>Remarks</h2></div>
                            <div class="card-body" style="white-space: pre-wrap;">{{ $job->remarks }}</div>
                        </div>
                    </div>
                @endif

            </div>
        </div>

        {{-- Internal notes --}}
        <div class="tab-pane fade" id="tab-notes">
            <div class="row g-3">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header">
                            <h2>Notes</h2>
                            <span class="text-muted-2" style="font-size: .76rem;">Internal only: never shown to customers or transporters</span>
                        </div>
                        <div class="card-body">
                            @can('jobs.edit')
                                <form method="POST" action="{{ route('job-notes.store', $job) }}" class="mb-4">
                                    @csrf
                                    <label class="form-label" for="note_body">Add a note</label>
                                    <textarea id="note_body" name="body" rows="3" class="form-control" maxlength="2000" required
                                              placeholder="What should the next person know about this job?"></textarea>
                                    <div class="mt-2 text-end"><button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-chat-left-text me-1"></i> Add note</button></div>
                                </form>
                            @endcan

                            @forelse ($job->notes as $note)
                                <div class="d-flex gap-3 py-3 border-top">
                                    <span class="avatar-circle" style="flex: 0 0 34px;">{{ $note->author?->initials() ?? '?' }}</span>
                                    <div class="flex-fill">
                                        <div class="d-flex justify-content-between gap-2">
                                            <div>
                                                <span class="fw-650">{{ $note->author?->name ?? 'Unknown' }}</span>
                                                <span class="text-muted-2" style="font-size: .76rem;">&middot; {{ \App\Support\Format::dt($note->created_at, 'd M Y, H:i') }}</span>
                                            </div>
                                            @if ($note->created_by === auth()->id() || auth()->user()->hasPermission('jobs.finalise'))
                                                <form method="POST" action="{{ route('job-notes.destroy', $note) }}" data-confirm="Remove this note?">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-sm btn-link text-danger p-0" type="submit" aria-label="Remove note"><i class="bi bi-trash"></i></button>
                                                </form>
                                            @endif
                                        </div>
                                        <div class="wrap-any" style="white-space: pre-wrap;">{{ $note->body }}</div>
                                    </div>
                                </div>
                            @empty
                                <div class="text-center text-muted-2 py-4 border-top">No notes yet.</div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        {{-- Status history, in the same tab as the notes ("Notes & history"). Changing the status is in the header. --}}
        <div class="mt-3" id="tab-history">
            <div class="row g-3">
                <div class="col-lg-8">
                    <div class="card">
                        <div class="card-header"><h2>Status history</h2></div>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr><th>When</th><th>Change</th><th>Reason</th><th>By</th></tr>
                                </thead>
                                <tbody>
                                    @forelse ($job->statusHistory as $entry)
                                        <tr>
                                            <td class="text-muted-2" style="font-size: .8rem;">{{ \App\Support\Format::dt($entry->created_at, 'd M Y H:i') }}</td>
                                            <td>
                                                @if ($entry->from_status)
                                                    <span class="text-muted-2">{{ \App\Models\Job::STATUSES[$entry->from_status] ?? $entry->from_status }}</span>
                                                    <i class="bi bi-arrow-right mx-1" style="font-size: .7rem;"></i>
                                                @endif
                                                <span class="fw-650">{{ \App\Models\Job::STATUSES[$entry->to_status] ?? $entry->to_status }}</span>
                                            </td>
                                            <td class="text-muted-2" style="font-size: .82rem;">{{ $entry->reason ?? '—' }}</td>
                                            <td class="text-muted-2" style="font-size: .82rem;">{{ $entry->changedBy?->name ?? 'System' }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted-2 py-4">No status changes recorded.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            </div>
        </div>
        </div>{{-- #tab-notes --}}

        {{-- Documents: what the bill needs, what is in hand, and the way to the full documents page. --}}
        @can('documents.view')
            <div class="tab-pane fade {{ $paneOn('tab-documents') }}" id="tab-documents">
                @include('jobs._documents-tab')

                <div class="row g-3 mt-0">
                {{-- The shipper's own invoice numbers, printed on the job file cover sheet --}}
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h2>Shipper invoices</h2>
                            <span class="text-muted-2" style="font-size: .76rem;">The customer's commercial and tax invoice numbers, as printed on the job file</span>
                        </div>
                        <div class="table-wrap">
                            <table class="table mb-0">
                                <thead><tr><th>Type</th><th>Invoice no</th><th>Date</th><th class="text-end">Value</th><th></th></tr></thead>
                                <tbody>
                                    @forelse ($job->jobInvoices as $ref)
                                        <tr>
                                            <td>{{ ucfirst($ref->type) }}</td>
                                            <td class="num fw-650">{{ $ref->invoice_no }}</td>
                                            <td>@shortdate($ref->invoice_date)</td>
                                            <td class="text-end num">{{ $ref->value !== null ? number_format((float) $ref->value, 2) . ' ' . ($ref->currency?->code ?? '') : '—' }}</td>
                                            <td class="text-end">
                                                @can('jobs.edit')
                                                    @unless ($job->isClosed())
                                                        <form method="POST" action="{{ route('job-invoices.destroy', $ref) }}" data-confirm="Remove {{ $ref->invoice_no }} from this job?">
                                                            @csrf @method('DELETE')
                                                            <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Remove"><i class="bi bi-trash"></i></button>
                                                        </form>
                                                    @endunless
                                                @endcan
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted-2 py-4">No invoice numbers recorded yet.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        @can('jobs.edit')
                            @unless ($job->isClosed())
                                <div class="card-body border-top">
                                    <form method="POST" action="{{ route('job-invoices.store', $job) }}" class="row g-2 align-items-end">
                                        @csrf
                                        <div class="col-6 col-md-2">
                                            <label class="form-label" for="ji_type">Type <span class="text-danger">*</span></label>
                                            <select id="ji_type" name="type" class="form-select">
                                                <option value="commercial">Commercial</option>
                                                <option value="tax">Tax</option>
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-3">
                                            <label class="form-label" for="ji_no">Invoice no <span class="text-danger">*</span></label>
                                            <input id="ji_no" name="invoice_no" class="form-control" required maxlength="60">
                                        </div>
                                        <div class="col-6 col-md-2">
                                            <label class="form-label" for="ji_date">Date</label>
                                            <input id="ji_date" type="date" name="invoice_date" class="form-control">
                                        </div>
                                        <div class="col-6 col-md-2">
                                            <label class="form-label" for="ji_value">Value</label>
                                            <input id="ji_value" type="number" step="0.01" min="0" name="value" class="form-control">
                                        </div>
                                        <div class="col-6 col-md-1">
                                            <label class="form-label" for="ji_cur">Cur.</label>
                                            <select id="ji_cur" name="currency_id" class="form-select">
                                                <option value=""></option>
                                                @foreach ($currencies as $currency)
                                                    <option value="{{ $currency->id }}">{{ $currency->code }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6 col-md-2 d-grid">
                                            <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i> Add</button>
                                        </div>
                                    </form>
                                </div>
                            @endunless
                        @endcan
                    </div>
                </div>
                </div>
            </div>

        @endcan
    </div>
@endsection

@push('styles')
    <style>
        /* The job's life as a row of steps. */
        .job-stepper { display: flex; list-style: none; padding: 0; margin: 0; gap: 0; overflow-x: auto; }
        .job-stepper li { flex: 1 1 0; min-width: 84px; text-align: center; position: relative; font-size: .76rem; color: var(--text-muted); }
        .job-stepper li::before { content: ""; position: absolute; top: 11px; left: -50%; width: 100%; height: 3px; background: var(--border); z-index: 0; }
        .job-stepper li:first-child::before { display: none; }
        .job-stepper li.done::before, .job-stepper li.current::before { background: var(--siam-navy); }
        .job-stepper .dot { position: relative; z-index: 1; display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px;
            border-radius: 50%; background: var(--surface); border: 3px solid var(--border); color: #fff; font-size: .72rem; }
        .job-stepper li.done .dot { background: var(--siam-navy); border-color: var(--siam-navy); }
        .job-stepper li.current .dot { border-color: var(--siam-navy); box-shadow: 0 0 0 4px rgba(15, 35, 66, .15); }
        .job-stepper .lbl { display: block; margin-top: .25rem; }
        .job-stepper li.current .lbl { color: var(--text); font-weight: 700; }
        /* On a phone all the steps fit across: smaller dots and labels instead of scrolling. */
        @media (max-width: 575.98px) {
            .job-stepper { overflow: visible; }
            .job-stepper li { min-width: 0; font-size: .62rem; line-height: 1.15; }
            .job-stepper li::before { top: 8px; }
            .job-stepper .dot { width: 18px; height: 18px; border-width: 2px; font-size: .58rem; }
        }
        /* The overview strip: four short parts, each opening its tab. Two by two on a phone. */
        .job-strip__part { flex: 1 1 25%; min-width: 0; padding: .6rem .9rem; display: flex; flex-direction: column; gap: .05rem; border-left: 1px solid var(--border); }
        .job-strip__part:first-child { border-left: 0; }
        .job-strip__label { font-size: .7rem; text-transform: uppercase; letter-spacing: .03em; color: var(--text-muted); }
        .job-strip__part strong { font-size: 1.05rem; }
        .job-strip__meta { font-size: .76rem; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        @media (max-width: 767.98px) {
            .job-strip__part { flex-basis: 50%; border-left: 0; border-top: 1px solid var(--border); }
            .job-strip__part:nth-child(-n+2) { border-top: 0; }
            .job-strip__part:nth-child(even) { border-left: 1px solid var(--border); }
        }
        /* Summary parts open their tab. */
        .job-box[data-open-tab] { cursor: pointer; transition: background-color .15s; }
        .job-box[data-open-tab]:hover, .job-box[data-open-tab]:focus-visible { background: var(--surface-2); outline: 2px solid var(--siam-navy); outline-offset: -2px; }
        /* Every tab is always in view: they wrap instead of scrolling sideways. On a computer the bar stays at the top
           while scrolling; on a phone the tabs are a grid of buttons. A red count shows where something waits. */
        .job-tabs { flex-wrap: wrap; background: var(--app-bg); }
        .job-tabs .nav-link { white-space: nowrap; display: inline-flex; align-items: center; }
        .job-tabs .nav-link.active .badge-soft { background: var(--siam-navy); color: #fff; }
        @media (min-width: 768px) { .job-tabs { position: sticky; top: var(--topbar-h, 62px); z-index: 20; } }
        @media (max-width: 767.98px) {
            .job-tabs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .4rem; border-bottom: 0; }
            .job-tabs .nav-link { width: 100%; height: 100%; justify-content: center; gap: .3rem; padding: .5rem .4rem; font-size: .8rem; text-align: center;
                border: 1px solid var(--btn-line); border-radius: 8px; background: var(--surface); color: var(--text); }
            .job-tabs .nav-link .badge-soft, .job-tabs .nav-link .tab-alert { margin-left: 0 !important; }
            .job-tabs .nav-link.active { background: var(--siam-navy); border-color: var(--siam-navy); color: #fff; }
            .job-tabs .nav-link.active .badge-soft { background: rgba(255, 255, 255, .2); }
        }
        /* The next-step button shows the whole step name, wrapping if it is long. */
        .unit-row .unit-next { white-space: normal; text-align: left; }
        .tab-alert { display: inline-flex; align-items: center; justify-content: center; min-width: 1.2rem; height: 1.2rem; padding: 0 .3rem; margin-left: .3rem;
            border-radius: 1rem; background: var(--siam-red); color: #fff; font-size: .68rem; font-weight: 700; }
        .unit-timeline > summary { cursor: pointer; }
        .unit-row[hidden] { display: none !important; }
    </style>
@endpush
@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const tabs = document.querySelector('[data-job-tabs]');
            const showTab = (target) => { const b = tabs?.querySelector(`[data-bs-target="${target}"]`); if (b) bootstrap.Tab.getOrCreateInstance(b).show(); return b; };

            // A summary box opens its tab.
            document.querySelectorAll('[data-open-tab]').forEach((box) => {
                const open = () => { if (showTab(box.dataset.openTab)) tabs.scrollIntoView({ block: 'start', behavior: 'smooth' }); };
                box.addEventListener('click', open);
                box.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
            });

            // Job details: show or hide the empty fields.
            document.querySelector('[data-show-empty]')?.addEventListener('click', (e) => {
                const btn = e.currentTarget, show = btn.getAttribute('aria-pressed') !== 'true';
                document.querySelectorAll('.detail-empty').forEach((row) => row.classList.toggle('d-none', ! show));
                document.querySelectorAll('.detail-none').forEach((row) => row.classList.toggle('d-none', show));
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                btn.querySelector('span').textContent = show ? 'Hide empty fields' : btn.dataset.label;
            });
            document.querySelectorAll('[data-show-empty]').forEach((b) => { b.dataset.label = b.querySelector('span').textContent.trim(); });

            // Units: show all, or only those on the road / at plant / delivered.
            document.querySelectorAll('[data-unit-filter] [data-filter]').forEach((btn) => btn.addEventListener('click', () => {
                const group = btn.dataset.filter;
                btn.parentElement.querySelectorAll('[data-filter]').forEach((b) => { b.classList.toggle('btn-primary', b === btn); b.classList.toggle('btn-outline-secondary', b !== btn); });
                document.querySelectorAll('.unit-row').forEach((row) => { row.hidden = group !== 'all' && row.dataset.group !== group; });
            }));
        });
    </script>
    <script>
        // Opening the page at #tab-lrs (or any other tab's id) shows that tab, e.g. "Back to the job" from LR Management.
        // A card's id inside a tab (#cost-estimate) shows its tab and scrolls to the card.
        // The same when a link on this page changes the hash (a "What's next" item), not only on arrival.
        const openHash = () => {
            if (! location.hash) return;
            let button = document.querySelector(`[data-bs-target="${CSS.escape(location.hash)}"]`);
            const target = button ? null : document.getElementById(location.hash.slice(1));
            const pane = target?.closest('.tab-pane');
            if (pane) button = document.querySelector(`[data-bs-target="#${CSS.escape(pane.id)}"]`);
            if (button) {
                bootstrap.Tab.getOrCreateInstance(button).show();
                setTimeout(() => (target ?? document.querySelector('[data-job-tabs]'))?.scrollIntoView({ block: 'start' }), 200);
            }
        };
        document.addEventListener('DOMContentLoaded', openHash);
        window.addEventListener('hashchange', openHash);
    </script>
    <script>
        // Saving a form inside a tab reloads the page: it comes back on that tab, at that form's card, instead of the tab
        // the job's stage would open. Remembered for this job, for a minute, in this browser tab only.
        (() => {
            const tabs = document.querySelector('[data-job-tabs]');
            if (! tabs) return;
            const key = 'job-tab-' + tabs.dataset.jobTabs;
            document.addEventListener('submit', (e) => {
                const pane = e.target.closest('.tab-pane');
                if (! pane || e.target.closest('.modal')) return;
                const card = e.target.closest('[id]:not(form):not(.tab-pane)');
                sessionStorage.setItem(key, JSON.stringify({ pane: pane.id, card: card && pane.contains(card) ? card.id : null, at: Date.now() }));
            });
            document.addEventListener('DOMContentLoaded', () => {
                const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
                sessionStorage.removeItem(key);
                if (! saved || location.hash || Date.now() - saved.at > 60000) return;
                const button = tabs.querySelector(`[data-bs-target="#${CSS.escape(saved.pane)}"]`);
                if (! button) return;
                bootstrap.Tab.getOrCreateInstance(button).show();
                const card = saved.card ? document.getElementById(saved.card) : null;
                if (card) setTimeout(() => card.scrollIntoView({ block: 'start' }), 200);
            });
        })();

        // The status window: opened by a link to it or to its checklist (a "What's next" item), and by itself when a
        // status change came back with an error.
        (() => {
            const modal = document.getElementById('status-modal');
            if (! modal) return;
            const open = () => bootstrap.Modal.getOrCreateInstance(modal).show();
            const fromHash = () => { if (['#status-modal', '#closure-checklist', '#status-override'].includes(location.hash)) open(); };
            document.addEventListener('DOMContentLoaded', () => { if (modal.hasAttribute('data-open-on-load')) open(); else fromHash(); });
            window.addEventListener('hashchange', fromHash);
        })();
    </script>
@endpush
