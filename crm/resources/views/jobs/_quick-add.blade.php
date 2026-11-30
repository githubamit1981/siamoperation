{{--
    The "+" dialogs beside the job form's customer, consignee, billing-to, project, cargo and trade lane pickers, and the
    LR form's cargo type and indented vehicle type, and the quotation's pickers and charge-line heads (pass $quickOnly to
    render just the ones a page uses; the lists come from App\Support\QuickAdd::lists). Each one
    saves through the master's own rules (numbering, approval, duplicate check) by AJAX, then adds the new record to its
    picker and selects it, so nothing already typed on the job is lost. Pushed outside the job's <form>: these are forms of
    their own, and none of their fields is posted with the job or LR.
--}}
@php
    $quickOnly ??= ['customer', 'consignee', 'project', 'cargo', 'lane', 'incoterm', 'location', 'carrier'];
    $canParties = auth()->user()->can('masters_parties.create') && array_intersect(['customer', 'consignee', 'project'], $quickOnly);
    $canCargo = auth()->user()->can('masters_operations.create') && in_array('cargo', $quickOnly, true);
    $canLanes = auth()->user()->can('trade_lanes.create') && in_array('lane', $quickOnly, true);
    $canVehicleTypes = auth()->user()->can('masters_fleet.create') && in_array('vehicle-type', $quickOnly, true);
    $canChargeHeads = auth()->user()->can('masters_finance.create') && in_array('charge-head', $quickOnly, true);
    // Transporters and carriers are vendors; loading and delivery points are locations; drop points are a Settings list.
    $canTransporter = auth()->user()->can('masters_parties.create') && in_array('transporter', $quickOnly, true);
    $canCarrier = auth()->user()->can('masters_parties.create') && in_array('carrier', $quickOnly, true);
    $canLocations = auth()->user()->can('masters_operations.create') && in_array('location', $quickOnly, true);
    $canIncoterms = auth()->user()->can('masters_reference.create') && in_array('incoterm', $quickOnly, true);
    $canDropPoints = (auth()->user()->can('lr.create') || auth()->user()->can('lr.edit')) && in_array('drop-point', $quickOnly, true);
    // Pages that do not pass the reference lists (convert quotation, add truck …) load them here.
    if (! isset($quickCountries)) {
        extract(\App\Support\QuickAdd::lists(auth()->user()));
    }
    $indiaId = ($quickCountries ?? collect())->firstWhere('iso2', 'IN')?->id;
@endphp

@if ($canParties)
    @foreach (array_intersect_key(['customer' => 'Customer', 'consignee' => 'Consignee'], array_flip($quickOnly)) as $kind => $title)
        <div class="modal fade" id="quick-add-{{ $kind }}" tabindex="-1" aria-labelledby="quick-add-{{ $kind }}-title" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <form class="modal-content" data-quick-form="{{ $kind }}" action="{{ route('masters.quick-store', $kind === 'customer' ? 'customers' : 'consignees') }}" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title" id="quick-add-{{ $kind }}-title">Add a new {{ strtolower($title) }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="alert d-none py-2" data-quick-status></div>
                        <input type="hidden" name="is_active" value="1">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label">{{ $title }} name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" maxlength="191" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Compliance status</label>
                                <select name="sanction_status" class="form-select" data-no-search>
                                    <option value="clear">Clear</option>
                                    <option value="restricted">Restricted</option>
                                    <option value="blocked">Blocked</option>
                                </select>
                            </div>
                            @if ($kind === 'consignee')
                                <div class="col-12" data-link-customer hidden>
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input" id="quick-consignee-link" name="customer_id" value="">
                                        <label class="form-check-label" for="quick-consignee-link">Link to this job's customer, <strong data-link-customer-name></strong></label>
                                    </div>
                                </div>
                            @endif
                            <div class="col-md-6">
                                <label class="form-label">GSTIN</label>
                                <input type="text" name="gstin" class="form-control text-uppercase" maxlength="20">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">PAN</label>
                                <input type="text" name="pan" class="form-control text-uppercase" maxlength="20">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" rows="2" class="form-control" maxlength="500"></textarea>
                            </div>
                            {{-- Country, then State, then City: the same GeoNames type-ahead as the master forms (partials.geo-lookup). --}}
                            <div class="col-md-6">
                                <label class="form-label" for="qa-{{ $kind }}-country">Country</label>
                                <select id="qa-{{ $kind }}-country" name="country_id" class="form-select" data-no-search>
                                    <option value="">Not set</option>
                                    @foreach ($quickCountries as $country)
                                        <option value="{{ $country->id }}" data-iso2="{{ $country->iso2 }}" @selected($country->id === $indiaId)>{{ $country->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="qa-{{ $kind }}-state">State</label>
                                <input id="qa-{{ $kind }}-state" type="text" name="country_state_id" class="form-control" maxlength="191" autocomplete="off"
                                       data-geo="state" data-geo-country-field="qa-{{ $kind }}-country">
                                <input type="hidden" name="country_state_id_geocode" value="" data-geo-code-for="qa-{{ $kind }}-state">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="qa-{{ $kind }}-city">City</label>
                                <input id="qa-{{ $kind }}-city" type="text" name="city" class="form-control" maxlength="120" autocomplete="off"
                                       data-geo="city" data-geo-country-field="qa-{{ $kind }}-country" data-geo-state-field="qa-{{ $kind }}-state">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="qa-{{ $kind }}-pincode">PIN code</label>
                                <input id="qa-{{ $kind }}-pincode" type="text" name="pincode" class="form-control" maxlength="20">
                            </div>
                            <div class="col-12 form-text mt-1" style="font-size: .74rem;">Click State or City to choose from the list, or type it by hand.</div>
                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" maxlength="191">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" maxlength="40">
                            </div>
                            @if ($kind === 'customer')
                                <div class="col-md-4">
                                    <label class="form-label">Credit days</label>
                                    <input type="number" name="credit_days" min="0" class="form-control">
                                </div>
                            @endif
                        </div>
                        <div class="form-text mt-3">Anything else (documents, account manager, credit limit) can be added later under Master data.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary" data-quick-save>Save {{ strtolower($title) }}</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

    @if (in_array('project', $quickOnly, true))
    <div class="modal fade" id="quick-add-project" tabindex="-1" aria-labelledby="quick-add-project-title" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" data-quick-form="project" action="{{ route('masters.quick-store', 'projects') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-project-title">Add a new project</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Project name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required>
                        </div>
                        <div class="col-12" data-link-customer hidden>
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="quick-project-link" name="customer_id" value="" checked>
                                <label class="form-check-label" for="quick-project-link">Project of this job's customer, <strong data-link-customer-name></strong></label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Project code</label>
                            <input type="text" name="code" class="form-control" maxlength="40">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Order number</label>
                            <input type="text" name="order_no" class="form-control" maxlength="60">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Order date</label>
                            <input type="date" name="order_date" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save project</button>
                </div>
            </form>
        </div>
    </div>
    @endif
@endif

@if ($canCargo)
    <div class="modal fade" id="quick-add-cargo" tabindex="-1" aria-labelledby="quick-add-cargo-title" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" data-quick-form="cargo" action="{{ route('masters.quick-store', 'cargoes') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-cargo-title">Add a new cargo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Cargo name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">ITC-HS policy <span class="text-danger">*</span></label>
                            <select name="policy" class="form-select" data-no-search>
                                <option value="free">Free</option>
                                <option value="restricted">Restricted</option>
                                <option value="prohibited">Prohibited</option>
                                <option value="stc">State trading</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Default packing type</label>
                            <input type="text" name="default_packing_type" class="form-control" maxlength="60" placeholder="e.g. Bags">
                        </div>
                        <div class="col-md-6">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="quick-cargo-haz" name="is_hazardous" value="1">
                                <label class="form-check-label" for="quick-cargo-haz">Hazardous</label>
                            </div>
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="quick-cargo-dual" name="is_dual_use" value="1">
                                <label class="form-check-label" for="quick-cargo-dual">Dual use</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">IMDG class</label>
                            <input type="text" name="imdg_class" class="form-control" maxlength="20">
                        </div>
                    </div>
                    <div class="form-text mt-3">The HSN code and policy note can be added later under Master data &gt; Cargo.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save cargo</button>
                </div>
            </form>
        </div>
    </div>
@endif

@if ($canLanes)
    <div class="modal fade" id="quick-add-lane" tabindex="-1" aria-labelledby="quick-add-lane-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form class="modal-content" data-quick-form="lane" action="{{ route('trade-lanes.store') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-lane-title">Add a new trade lane</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    <input type="hidden" name="operation_type" value="">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Lane name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required placeholder="e.g. Kolkata to Dhaka by road">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Code</label>
                            <input type="text" name="code" class="form-control" maxlength="40">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Mode</label>
                            <input type="text" class="form-control" data-lane-mode-label readonly tabindex="-1">
                            <div class="form-text">Same as the job.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Direction <span class="text-danger">*</span></label>
                            <select name="shipment_type" class="form-select" data-no-search>
                                <option value="export">Export</option>
                                <option value="import">Import</option>
                                <option value="domestic">Domestic</option>
                                <option value="both">Both</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Transit days</label>
                            <input type="number" name="transit_days" min="0" max="365" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Origin country</label>
                            <select name="origin_country_id" class="form-select" data-no-search>
                                <option value="">Not set</option>
                                @foreach ($quickCountries as $country)
                                    <option value="{{ $country->id }}">{{ $country->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Destination country</label>
                            <select name="destination_country_id" class="form-select" data-no-search>
                                <option value="">Not set</option>
                                @foreach ($quickCountries as $country)
                                    <option value="{{ $country->id }}">{{ $country->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Origin port / border</label>
                            <select name="origin_port_id" class="form-select" data-no-search>
                                <option value="">Not set</option>
                                @foreach ($quickPorts as $port)
                                    <option value="{{ $port->id }}">{{ $port->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Destination port / border</label>
                            <select name="destination_port_id" class="form-select" data-no-search>
                                <option value="">Not set</option>
                                @foreach ($quickPorts as $port)
                                    <option value="{{ $port->id }}">{{ $port->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Milestone chain</label>
                            <select name="milestone_template_id" class="form-select" data-no-search>
                                <option value="">Default for this mode</option>
                                @foreach ($quickTemplates as $template)
                                    <option value="{{ $template->id }}" data-mode="{{ $template->operation_type }}">{{ $template->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-text mt-3">The document checklist and default Incoterm can be set later under Trade lanes.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save trade lane</button>
                </div>
            </form>
        </div>
    </div>
@endif

@if ($canVehicleTypes)
    <div class="modal fade" id="quick-add-vehicle-type" tabindex="-1" aria-labelledby="quick-add-vehicle-type-title" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" data-quick-form="vehicle-type" action="{{ route('masters.quick-store', 'vehicle-types') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-vehicle-type-title">Add a new vehicle type</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Type name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required placeholder="e.g. 32 ft multi-axle">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Size</label>
                            <input type="text" name="size" class="form-control" maxlength="30" placeholder="e.g. 32 ft">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Weight capacity (MT)</label>
                            <input type="number" name="weight_capacity_mt" step="0.001" min="0" class="form-control">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save vehicle type</button>
                </div>
            </form>
        </div>
    </div>
@endif

@if ($canChargeHeads)
    <div class="modal fade" id="quick-add-charge-head" tabindex="-1" aria-labelledby="quick-add-charge-head-title" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" data-quick-form="charge-head" action="{{ route('masters.quick-store', 'charge-heads') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-charge-head-title">Add a new charge head</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Charge head <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required placeholder="e.g. Loading charges">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Short code</label>
                            <input type="text" name="code" class="form-control text-uppercase" maxlength="30">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Default basis <span class="text-danger">*</span></label>
                            <select name="default_basis" class="form-select" data-no-search>
                                <option value="per_vehicle">Per vehicle</option>
                                <option value="per_mt">Per MT</option>
                                <option value="per_package">Per package</option>
                                <option value="lumpsum">Lump sum</option>
                                <option value="percentage">Percentage</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Applies to <span class="text-danger">*</span></label>
                            <select name="applies_to" class="form-select" data-no-search>
                                <option value="both">Revenue and cost</option>
                                <option value="revenue">Revenue only</option>
                                <option value="cost">Cost only</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input type="checkbox" class="form-check-input" id="quick-head-pass" name="is_pass_through" value="1">
                                <label class="form-check-label" for="quick-head-pass">Pass-through: paid on the customer's behalf and billed at cost (duty, delivery order, CFS)</label>
                            </div>
                        </div>
                    </div>
                    <div class="form-text mt-3">The SAC code can be added later under Master data &gt; Charge heads.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save charge head</button>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- A transporter or a carrier (shipping line, airline): both are vendors; a transporter is marked as one. --}}
@foreach (array_filter(['transporter' => $canTransporter, 'carrier' => $canCarrier]) as $kind => $on)
    <div class="modal fade" id="quick-add-{{ $kind }}" tabindex="-1" aria-labelledby="quick-add-{{ $kind }}-title" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" data-quick-form="{{ $kind }}" action="{{ route('masters.quick-store', 'vendors') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-{{ $kind }}-title">Add a new {{ $kind === 'transporter' ? 'transporter' : 'carrier (shipping line / airline)' }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    @if ($kind === 'transporter')<input type="hidden" name="is_transporter" value="1">@endif
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">{{ $kind === 'transporter' ? 'Transporter' : 'Carrier' }} name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" maxlength="40">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" maxlength="191">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">GSTIN</label>
                            <input type="text" name="gstin" class="form-control" maxlength="20" style="text-transform: uppercase;">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">PAN</label>
                            <input type="text" name="pan" class="form-control" maxlength="20" style="text-transform: uppercase;">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" rows="2" class="form-control" maxlength="500"></textarea>
                        </div>
                        {{-- Country, then State, then City: the same GeoNames type-ahead as the master forms (partials.geo-lookup). --}}
                        <div class="col-md-6">
                            <label class="form-label" for="qa-{{ $kind }}-country">Country</label>
                            <select id="qa-{{ $kind }}-country" name="country_id" class="form-select" data-no-search>
                                <option value="">Not set</option>
                                @foreach ($quickCountries as $country)
                                    <option value="{{ $country->id }}" data-iso2="{{ $country->iso2 }}" @selected($country->id === $indiaId)>{{ $country->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="qa-{{ $kind }}-state">State</label>
                            <input id="qa-{{ $kind }}-state" type="text" name="country_state_id" class="form-control" maxlength="191" autocomplete="off"
                                   data-geo="state" data-geo-country-field="qa-{{ $kind }}-country">
                            <input type="hidden" name="country_state_id_geocode" value="" data-geo-code-for="qa-{{ $kind }}-state">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="qa-{{ $kind }}-city">City</label>
                            <input id="qa-{{ $kind }}-city" type="text" name="city" class="form-control" maxlength="120" autocomplete="off"
                                   data-geo="city" data-geo-country-field="qa-{{ $kind }}-country" data-geo-state-field="qa-{{ $kind }}-state">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="qa-{{ $kind }}-pincode">PIN / ZIP code</label>
                            <input id="qa-{{ $kind }}-pincode" type="text" name="pincode" class="form-control" maxlength="20">
                        </div>
                    </div>
                    <div class="form-text mt-3">Bank details, TDS and payment terms can be added later under Master data &gt; Vendors. A new vendor may need approval before it can be picked.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save {{ $kind }}</button>
                </div>
            </form>
        </div>
    </div>
@endforeach

@if ($canLocations)
    <div class="modal fade" id="quick-add-location" tabindex="-1" aria-labelledby="quick-add-location-title" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" data-quick-form="location" action="{{ route('masters.quick-store', 'locations') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-location-title">Add a new location</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Location name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required placeholder="e.g. Haldia Petrochemicals plant">
                        </div>
                        {{-- Country, then City (a location has no state field): the same GeoNames type-ahead as the master forms. --}}
                        <div class="col-md-6">
                            <label class="form-label" for="qa-location-country">Country</label>
                            <select id="qa-location-country" name="country_id" class="form-select" data-no-search>
                                <option value="">Not set</option>
                                @foreach ($quickCountries as $country)
                                    <option value="{{ $country->id }}" data-iso2="{{ $country->iso2 }}" @selected($country->id === $indiaId)>{{ $country->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="qa-location-city">City</label>
                            <input id="qa-location-city" type="text" name="city" class="form-control" maxlength="120" autocomplete="off"
                                   data-geo="city" data-geo-country-field="qa-location-country">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="qa-location-pincode">PIN / ZIP code</label>
                            <input id="qa-location-pincode" type="text" name="pincode" class="form-control" maxlength="20">
                        </div>
                        <div class="col-12">
                            <div class="form-check form-check-inline">
                                <input type="checkbox" class="form-check-input" id="quick-loc-loading" name="is_loading_point" value="1" data-point-flag="loading">
                                <label class="form-check-label" for="quick-loc-loading">Loading point</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input type="checkbox" class="form-check-input" id="quick-loc-delivery" name="is_delivery_point" value="1" data-point-flag="delivery">
                                <label class="form-check-label" for="quick-loc-delivery">Delivery point</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save location</button>
                </div>
            </form>
        </div>
    </div>
@endif

@if ($canIncoterms)
    <div class="modal fade" id="quick-add-incoterm" tabindex="-1" aria-labelledby="quick-add-incoterm-title" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" data-quick-form="incoterm" action="{{ route('masters.quick-store', 'incoterms') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-incoterm-title">Add a new incoterm</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <input type="hidden" name="is_active" value="1">
                    <div class="row g-3">
                        <div class="col-4">
                            <label class="form-label">Code <span class="text-danger">*</span></label>
                            <input type="text" name="code" class="form-control" minlength="3" maxlength="3" required style="text-transform: uppercase;" placeholder="FOB">
                        </div>
                        <div class="col-8">
                            <label class="form-label">Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" maxlength="191" required placeholder="Free On Board">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save incoterm</button>
                </div>
            </form>
        </div>
    </div>
@endif

@if ($canDropPoints)
    <div class="modal fade" id="quick-add-drop-point" tabindex="-1" aria-labelledby="quick-add-drop-point-title" aria-hidden="true">
        <div class="modal-dialog modal-sm">
            <form class="modal-content" data-quick-form="drop-point" action="{{ route('lr.drop-points.store') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="quick-add-drop-point-title">Add a drop point</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert d-none py-2" data-quick-status></div>
                    <label class="form-label">Drop point <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" maxlength="60" required placeholder="e.g. 4th point">
                    <div class="form-text">Added to the list for every LR. The list can be edited in Settings.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" data-quick-save>Save</button>
                </div>
            </form>
        </div>
    </div>
@endif

{{-- After every dialog, so the State and City boxes of all of them are found (it binds them when it runs). --}}
@if ($canParties || $canTransporter || $canCarrier || $canLocations)
    @include('partials.geo-lookup')
@endif

<style>
    .quick-add-row { display: flex; gap: .4rem; align-items: flex-start; }
    .quick-add-row > select, .quick-add-row > input { flex: 1 1 auto; min-width: 0; }
    .quick-add-row > [data-quick-add] { flex: 0 0 auto; }
</style>
<script>
    // Bootstrap arrives with the page's deferred app script, so this waits until the page has loaded.
    document.addEventListener('DOMContentLoaded', function () {
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const modeSelect = document.querySelector('[data-operation-type]') || document.getElementById('operation_type');
        const typeSelect = document.querySelector('[data-shipment-type]') || document.getElementById('shipment_type');
        const customerSelect = document.getElementById('customer_id');
        const modalIds = {
            customer: 'quick-add-customer', consignee: 'quick-add-consignee', project: 'quick-add-project', cargo: 'quick-add-cargo',
            lane: 'quick-add-lane', 'vehicle-type': 'quick-add-vehicle-type', 'charge-head': 'quick-add-charge-head',
            transporter: 'quick-add-transporter', carrier: 'quick-add-carrier', location: 'quick-add-location',
            incoterm: 'quick-add-incoterm', 'drop-point': 'quick-add-drop-point',
        };
        let target = null;

        // A "+" whose dialog this person may not use (no right to add that kind of record) is not shown at all.
        document.querySelectorAll('[data-quick-add]').forEach((btn) => {
            if (!document.getElementById(modalIds[btn.dataset.quickAdd])) btn.remove();
        });

        function status(form, text, kind) {
            const box = form.querySelector('[data-quick-status]');
            box.className = 'alert py-2 alert-' + kind + (text ? '' : ' d-none');
            box.textContent = text || '';
        }

        function clearErrors(form) {
            form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
            form.querySelectorAll('[data-quick-error]').forEach((el) => el.remove());
            status(form, '', 'danger');
        }

        // Adds the option (once) to every picker of its kind, then selects it in the picker the "+" belongs to.
        function addOption(option, kind) {
            // A box you can type in (the job's carrier): the name goes in, and joins its suggestions.
            if (target.tagName === 'INPUT') {
                target.value = option.name;
                const list = target.list;
                if (list && !Array.from(list.options).some((o) => o.value === option.name)) list.append(new Option(option.name));
                target.dispatchEvent(new Event('change', { bubbles: true }));
                return;
            }
            const selects = kind === 'customer'
                ? [document.getElementById('customer_id'), document.getElementById('billing_to_customer_id')]
                : target.dataset.quickAll
                    ? Array.from(document.querySelectorAll(target.dataset.quickAll))
                    : [target];

            selects.filter(Boolean).forEach((select) => {
                if (!Array.from(select.options).some((o) => o.value === String(option.id))) {
                    const opt = new Option(select.id === 'billing_to_customer_id' || select.dataset.quickLabel === 'name' ? option.name : option.label, option.id);
                    if (option.mode) opt.dataset.mode = option.mode;
                    if (kind === 'charge-head') { opt.dataset.name = option.name; opt.dataset.basis = option.basis || ''; }
                    select.add(opt);
                }
            });

            target.value = String(option.id);
            target.dispatchEvent(new Event('change', { bubbles: true }));

            // A charge line's cell is too narrow for a note; the selected head says enough there.
            const row = target.closest('.quick-add-row');
            if (!row || target.closest('td')) return;
            const note = document.createElement('div');
            note.className = 'form-text text-success';
            note.dataset.quickNote = '';
            note.textContent = option.message;
            row.parentNode.querySelectorAll('[data-quick-note]').forEach((el) => el.remove());
            row.after(note);
            setTimeout(() => note.remove(), 6000);
        }

        document.addEventListener('click', (event) => {
            const btn = event.target.closest('[data-quick-add]');
            if (!btn) return;
            const modalEl = document.getElementById(modalIds[btn.dataset.quickAdd]);
            if (!modalEl) return;
            const form = modalEl.querySelector('form');

            // The picker beside the "+": named by id, or the one in the same row (charge lines).
            target = btn.dataset.target
                ? document.getElementById(btn.dataset.target)
                : btn.closest('.quick-add-row').querySelector('select');
            form.reset();
            clearErrors(form);
            form.querySelector('[data-quick-save]').disabled = false;

            // A consignee or project can be tied to the customer already chosen on the job.
            const link = form.querySelector('[data-link-customer]');
            if (link && customerSelect) {
                const chosen = customerSelect.selectedOptions[0];
                link.hidden = !customerSelect.value;
                link.querySelector('input').value = customerSelect.value;
                link.querySelector('[data-link-customer-name]').textContent = chosen ? chosen.text.trim() : '';
            }

            // A location added from the loading (or delivery) point's "+" is ticked as one.
            form.querySelectorAll('[data-point-flag]').forEach((box) => { box.checked = !btn.dataset.point || box.dataset.pointFlag === btn.dataset.point; });

            // A lane takes the form's mode, so it is offered in the lane picker straight away.
            if (btn.dataset.quickAdd === 'lane' && modeSelect) {
                const mode = modeSelect.value;
                form.elements.operation_type.value = mode;
                form.querySelector('[data-lane-mode-label]').value = modeSelect.selectedOptions[0]?.text.trim() || mode;
                if (typeSelect && form.elements.shipment_type.querySelector(`option[value="${typeSelect.value}"]`)) {
                    form.elements.shipment_type.value = typeSelect.value;
                }
                Array.from(form.elements.milestone_template_id.options).forEach((o) => { o.hidden = !!o.value && o.dataset.mode !== mode; });
            }

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });

        document.querySelectorAll('.modal[id^="quick-add-"]').forEach((modalEl) => {
            modalEl.addEventListener('shown.bs.modal', () => modalEl.querySelector('form').elements.name.focus());
        });

        document.querySelectorAll('[data-quick-form]').forEach((form) => {
            const kind = form.dataset.quickForm;
            const modalEl = form.closest('.modal');

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                clearErrors(form);

                if (!form.elements.name.value.trim()) {
                    form.elements.name.classList.add('is-invalid');
                    form.elements.name.focus();
                    return;
                }

                const saveBtn = form.querySelector('[data-quick-save]');
                saveBtn.disabled = true;

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form),
                    });
                    const data = await response.json().catch(() => ({}));

                    if (response.status === 422) {
                        Object.entries(data.errors || {}).forEach(([field, messages]) => {
                            const input = form.elements[field];
                            if (!input || !input.classList) { status(form, messages[0], 'danger'); return; }
                            input.classList.add('is-invalid');
                            const hint = document.createElement('div');
                            hint.className = 'invalid-feedback';
                            hint.dataset.quickError = '';
                            hint.textContent = messages[0];
                            input.after(hint);
                        });
                        form.querySelector('.is-invalid')?.focus();
                        saveBtn.disabled = false;
                        return;
                    }

                    if (response.status === 419) {
                        status(form, 'Your session has expired. Copy anything you typed, then reload the page.', 'danger');
                        saveBtn.disabled = false;
                        return;
                    }

                    if (!response.ok) {
                        status(form, data.message || 'This could not be saved. Please try again.', response.status === 409 ? 'warning' : 'danger');
                        saveBtn.disabled = false;
                        return;
                    }

                    // Saved but waiting for approval: nothing to pick yet, so say so and keep the dialog open.
                    if (!data.option) {
                        status(form, data.message, 'warning');
                        return;
                    }

                    addOption({ ...data.option, message: data.message }, kind);
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                } catch (error) {
                    status(form, 'The connection failed. Nothing on the form has been lost; please try again.', 'danger');
                    saveBtn.disabled = false;
                }
            });
        });
    });
</script>
