@php
    $val = fn ($field, $default = null) => old($field, $job->{$field} ?? $default);
    // A date field: the saved value is a date, but after a failed save it comes back as the text that was typed.
    $dateVal = fn ($field) => ($v = $val($field)) instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
@endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="form-section">
            <h6><i class="bi bi-info-circle"></i> Booking</h6>
            <div class="row g-3">
                @if (isset($quotations))
                    {{-- A job exists only against an approved customer quotation; its agreed rates become the cost sheet. --}}
                    <div class="col-12">
                        <label class="form-label" for="quotation_id">Approved quotation <span class="text-danger">*</span></label>
                        <select id="quotation_id" name="quotation_id" class="form-select @error('quotation_id') is-invalid @enderror" required data-quotation>
                            <option value="">{{ $quotations->isEmpty() ? 'No approved quotation is waiting to be booked' : 'Select the quotation this job is booked against' }}</option>
                            @foreach ($quotations as $q)
                                <option value="{{ $q->id }}" @selected($val('quotation_id') == $q->id)
                                        data-fill="{{ json_encode($q->jobFields()) }}">
                                    {{ $q->quotation_no }} · {{ $q->customer?->name }} · {{ strtoupper($q->operation_type) }} {{ ucfirst($q->shipment_type) }}{{ $q->valid_until ? ' · valid till ' . $q->valid_until->format('d M Y') : '' }}
                                </option>
                            @endforeach
                        </select>
                        @error('quotation_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <div class="form-text" style="font-size: .74rem;">
                            A job can only be booked against an approved customer quotation. Choosing one fills and locks
                            <i class="bi bi-lock-fill"></i> what the quotation settles: customer, booking account, type, mode, lane, cargo and currency.
                            @can('quotations.view')
                                <a href="{{ route('quotations.create') }}">Create a quotation</a>
                            @endcan
                        </div>
                    </div>
                @elseif ($job->quotation)
                    <div class="col-12">
                        <label class="form-label">Quotation</label>
                        <div class="form-control-plaintext py-0">
                            <a href="{{ route('quotations.show', $job->quotation) }}">{{ $job->quotation->quotation_no }}</a>
                        </div>
                    </div>
                @endif
                <div class="col-md-4">
                    <label class="form-label" for="job_date">Job date <span class="text-danger">*</span></label>
                    <input id="job_date" type="date" name="job_date" value="{{ $dateVal('job_date') }}"
                           class="form-control @error('job_date') is-invalid @enderror" required>
                    @error('job_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="financial_year_id">Financial year <span class="text-danger">*</span></label>
                    <select id="financial_year_id" name="financial_year_id" class="form-select" required>
                        @foreach ($financialYears as $fy)
                            <option value="{{ $fy->id }}" @selected($val('financial_year_id', $financialYears->firstWhere('is_current', true)?->id) == $fy->id)>
                                {{ $fy->label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="billing_entity_id">Booking account <span class="text-danger">*</span></label>
                    <select id="billing_entity_id" name="billing_entity_id" class="form-select" required>
                        @foreach ($entities as $entity)
                            <option value="{{ $entity->id }}" @selected($val('billing_entity_id') == $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label" for="shipment_type">Shipment type <span class="text-danger">*</span></label>
                    <select id="shipment_type" name="shipment_type" class="form-select" required data-shipment-type>
                        <option value="export" @selected($val('shipment_type') === 'export')>Export</option>
                        <option value="import" @selected($val('shipment_type') === 'import')>Import</option>
                        <option value="domestic" @selected($val('shipment_type') === 'domestic')>Domestic (within India)</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="operation_type">Shipment mode <span class="text-danger">*</span></label>
                    <select id="operation_type" name="operation_type" class="form-select" required data-operation-type>
                        @foreach ($modes as $value => $label)
                            <option value="{{ $value }}" @selected($val('operation_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="trade_lane_id">Trade lane</label>
                    <div class="quick-add-row">
                        <select id="trade_lane_id" name="trade_lane_id" class="form-select">
                            <option value="">Default for this mode</option>
                            @foreach ($tradeLanes as $lane)
                                <option value="{{ $lane->id }}" data-mode="{{ $lane->operation_type }}"
                                        @selected($val('trade_lane_id') == $lane->id)>{{ $lane->name }}</option>
                            @endforeach
                        </select>
                        @can('trade_lanes.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="lane" data-target="trade_lane_id" title="Add a new trade lane" aria-label="Add a new trade lane"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                    <div class="form-text" style="font-size: .74rem;">Supplies the milestone chain and document checklist.</div>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-people"></i> Parties</h6>
            <div class="row g-3">
                @if (! empty($bookingRequest))
                    <input type="hidden" name="booking_request_id" value="{{ $bookingRequest->id }}">
                    <div class="col-12"><div class="alert alert-info py-2 mb-0">Started from a booking request by <strong>{{ $bookingRequest->customer?->name }}</strong>: {{ $bookingRequest->loading_point }} to {{ $bookingRequest->delivery_point }}. Saving this job closes the request.</div></div>
                @elseif (old('booking_request_id'))
                    <input type="hidden" name="booking_request_id" value="{{ old('booking_request_id') }}">
                @endif
                <div class="col-md-6">
                    <label class="form-label" for="customer_id">Customer <span class="text-danger">*</span></label>
                    <div class="quick-add-row">
                        <select id="customer_id" name="customer_id" class="form-select @error('customer_id') is-invalid @enderror" required>
                            <option value="">Select a customer</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected($val('customer_id') == $customer->id)>
                                    {{ $customer->name }}{{ $customer->sanction_status !== 'clear' ? ' — ' . strtoupper($customer->sanction_status) : '' }}
                                </option>
                            @endforeach
                        </select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="customer" data-target="customer_id" title="Add a new customer" aria-label="Add a new customer"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                    @error('customer_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="consignee_id">Consignee</label>
                    <div class="quick-add-row">
                        <select id="consignee_id" name="consignee_id" class="form-select">
                            <option value="">Select a consignee</option>
                            @foreach ($consignees as $consignee)
                                <option value="{{ $consignee->id }}" @selected($val('consignee_id') == $consignee->id)>{{ $consignee->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="consignee" data-target="consignee_id" title="Add a new consignee" aria-label="Add a new consignee"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="billing_to_customer_id">Billing to</label>
                    <div class="quick-add-row">
                        <select id="billing_to_customer_id" name="billing_to_customer_id" class="form-select">
                            <option value="">Same as customer</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected($val('billing_to_customer_id') == $customer->id)>{{ $customer->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="customer" data-target="billing_to_customer_id" title="Add a new customer to bill" aria-label="Add a new customer to bill"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="project_id">Project</label>
                    <div class="quick-add-row">
                        <select id="project_id" name="project_id" class="form-select">
                            <option value="">None</option>
                            @foreach ($projects as $project)
                                <option value="{{ $project->id }}" @selected($val('project_id') == $project->id)>{{ $project->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="project" data-target="project_id" title="Add a new project" aria-label="Add a new project"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="customer_order_no">Customer order no</label>
                    <input id="customer_order_no" type="text" name="customer_order_no" value="{{ $val('customer_order_no') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="work_order_no">Work order no</label>
                    <input id="work_order_no" type="text" name="work_order_no" value="{{ $val('work_order_no') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="supplier_name">Supplier name</label>
                    <input id="supplier_name" type="text" name="supplier_name" value="{{ $val('supplier_name') }}" class="form-control">
                </div>
            </div>
        </div>

        {{-- Road jobs: cargo, route, transporter and customs are per truck, on each LR. --}}
        <div class="alert alert-info py-2" data-road-lr-note style="font-size: .84rem; display: none;">
            <i class="bi bi-info-circle me-1"></i>
            For a road job, cargo, route, transporter and customs details are entered on each truck's
            <strong>LR</strong>, and fill this job's empty fields when the LR is saved.
        </div>

        <div class="form-section" data-lr-owned>
            <h6><i class="bi bi-box-seam"></i> Cargo</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="cargo_id">Cargo</label>
                    <div class="quick-add-row">
                        <select id="cargo_id" name="cargo_id" class="form-select">
                            <option value="">Select cargo</option>
                            @foreach ($cargoes as $cargo)
                                <option value="{{ $cargo->id }}" @selected($val('cargo_id') == $cargo->id)>
                                    {{ $cargo->name }}{{ $cargo->policy !== 'free' ? ' — ' . strtoupper($cargo->policy) : '' }}
                                </option>
                            @endforeach
                        </select>
                        @can('masters_operations.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="cargo" data-target="cargo_id" title="Add a new cargo" aria-label="Add a new cargo"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="item_details">Item details</label>
                    <input id="item_details" type="text" name="item_details" value="{{ $val('item_details') }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="gross_weight">Gross weight</label>
                    <input id="gross_weight" type="number" step="0.001" name="gross_weight" value="{{ $val('gross_weight') }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="net_weight">Net weight</label>
                    <input id="net_weight" type="number" step="0.001" name="net_weight" value="{{ $val('net_weight') }}" class="form-control">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="weight_type">Unit</label>
                    <select id="weight_type" name="weight_type" class="form-select" required>
                        <option value="MTS" @selected($val('weight_type') === 'MTS')>MTS</option>
                        <option value="KGS" @selected($val('weight_type') === 'KGS')>KGS</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="no_of_packages">Packages</label>
                    <input id="no_of_packages" type="number" name="no_of_packages" value="{{ $val('no_of_packages') }}" class="form-control">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="volume">Volume</label>
                    <input id="volume" type="number" step="0.001" name="volume" value="{{ $val('volume') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="packing_type">Packing type</label>
                    <input id="packing_type" type="text" name="packing_type" value="{{ $val('packing_type') }}" class="form-control"
                           placeholder="Wooden Box / Cartons / Nos">
                </div>
            </div>
        </div>

        <div class="form-section" data-lr-owned>
            <h6><i class="bi bi-signpost-2"></i> Route</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="loading_point_id">Loading point</label>
                    <div class="quick-add-row">
                        <select data-quick-all="#loading_point_id, #delivery_point_id" id="loading_point_id" name="loading_point_id" class="form-select">
                            <option value="">Select</option>
                            @foreach ($locations as $location)
                                <option value="{{ $location->id }}" @selected($val('loading_point_id') == $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_operations.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="location" data-target="loading_point_id" data-point="loading" title="Add a new loading point" aria-label="Add a new loading point"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="delivery_point_id">Delivery point</label>
                    <div class="quick-add-row">
                        <select data-quick-all="#loading_point_id, #delivery_point_id" id="delivery_point_id" name="delivery_point_id" class="form-select">
                            <option value="">Select</option>
                            @foreach ($locations as $location)
                                <option value="{{ $location->id }}" @selected($val('delivery_point_id') == $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_operations.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="location" data-target="delivery_point_id" data-point="delivery" title="Add a new delivery point" aria-label="Add a new delivery point"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="transhipment_point_id">Transhipment point</label>
                    <select id="transhipment_point_id" name="transhipment_point_id" class="form-select">
                        <option value="">None</option>
                        @foreach ($locations as $location)
                            <option value="{{ $location->id }}" @selected($val('transhipment_point_id') == $location->id)>{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="etd">Due to leave (ETD)</label>
                    <input id="etd" type="date" name="etd" value="{{ $val('etd') }}" class="form-control @error('etd') is-invalid @enderror">
                    @error('etd') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="eta">Due to arrive (ETA)</label>
                    <input id="eta" type="date" name="eta" value="{{ $val('eta') }}" class="form-control @error('eta') is-invalid @enderror">
                    @error('eta') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">Once this date passes and the job is not delivered, Operation is alerted and the customer can be told it is running late.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="cut_off_on">Cut-off date</label>
                    <input id="cut_off_on" type="date" name="cut_off_on" value="{{ $val('cut_off_on') }}" class="form-control">
                    <div class="form-text">The last day cargo or documents are accepted (sea, air, rail). On sea this is the gate / CY cut-off; the SI and VGM cut-offs go on the job's Carrier booking panel.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="port_of_loading_id">Port of loading</label>
                    <select id="port_of_loading_id" name="port_of_loading_id" class="form-select">
                        <option value="">Select</option>
                        @foreach ($ports as $port)
                            <option value="{{ $port->id }}" @selected($val('port_of_loading_id') == $port->id)>{{ $port->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="port_of_discharge_id">Port of discharge</label>
                    <select id="port_of_discharge_id" name="port_of_discharge_id" class="form-select">
                        <option value="">Select</option>
                        @foreach ($ports as $port)
                            <option value="{{ $port->id }}" @selected($val('port_of_discharge_id') == $port->id)>{{ $port->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- Mode-specific blocks. Only the relevant one is shown. --}}
        <div class="form-section" data-mode-block="sea">
            <h6><i class="bi bi-water"></i> Sea</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="carrier_name">Carrier</label>
                    {{-- Pick a shipping line or airline from the vendors, or type a name; the "+" adds a new carrier vendor. --}}
                    <div class="quick-add-row">
                        <input id="carrier_name" type="text" name="carrier_name" value="{{ $val('carrier_name') }}" class="form-control"
                               list="carrier-options" autocomplete="off" placeholder="Pick or type the carrier">
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="carrier" data-target="carrier_name" title="Add a new carrier" aria-label="Add a new carrier"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                    <datalist id="carrier-options">
                        @foreach (\App\Models\Vendor::where('is_active', true)->orderBy('name')->pluck('name') as $carrierName)
                            <option value="{{ $carrierName }}"></option>
                        @endforeach
                    </datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="vessel_name">Vessel name</label>
                    <input id="vessel_name" type="text" name="vessel_name" value="{{ $val('vessel_name') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="voyage_no">Voyage no</label>
                    <input id="voyage_no" type="text" name="voyage_no" value="{{ $val('voyage_no') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="hbl_awb_cn_no">HBL number</label>
                    <input id="hbl_awb_cn_no" type="text" name="hbl_awb_cn_no" value="{{ $val('hbl_awb_cn_no') }}" class="form-control @error('hbl_awb_cn_no') is-invalid @enderror">
                    @error('hbl_awb_cn_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">Leave empty to issue the next number of the company's series from the job page.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="load_type">Load type</label>
                    <select id="load_type" name="load_type" class="form-select">
                        <option value="">Select</option>
                        @foreach (\App\Models\Job::LOAD_TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($val('load_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="freight_terms">Freight terms</label>
                    <select id="freight_terms" name="freight_terms" class="form-select">
                        <option value="">Select</option>
                        @foreach (\App\Models\Job::FREIGHT_TERMS as $value => $label)
                            <option value="{{ $value }}" @selected($val('freight_terms') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- A job can carry many containers: each one, with its number, size and seal, is a unit on the job page. --}}
                <div class="col-12 form-text" style="font-size: .76rem;">
                    Container numbers, sizes and seals are entered per container on the job page (one or several at once).
                </div>
            </div>
        </div>

        <div class="form-section" data-mode-block="air">
            <h6><i class="bi bi-airplane"></i> Air</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="mawb_no">MAWB no</label>
                    <input id="mawb_no" type="text" name="mawb_no" value="{{ $val('mawb_no') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="coloader_id">Co-loader</label>
                    <select id="coloader_id" name="coloader_id" class="form-select">
                        <option value="">Select</option>
                        @foreach ($agents as $agent)
                            <option value="{{ $agent->id }}" @selected($val('coloader_id') == $agent->id)>{{ $agent->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="agent_id">Destination agent</label>
                    <select id="agent_id" name="agent_id" class="form-select">
                        <option value="">Select</option>
                        @foreach ($agents as $agent)
                            <option value="{{ $agent->id }}" @selected($val('agent_id') == $agent->id)>{{ $agent->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="form-section" data-mode-block="rail">
            <h6><i class="bi bi-train-front"></i> Rail</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="rake_no">Rake no</label>
                    <input id="rake_no" type="text" name="rake_no" value="{{ $val('rake_no') }}" class="form-control">
                </div>
                {{-- A rake carries many wagons: each one is a unit on the job page, with its own milestones. --}}
                <div class="col-md-6 form-text d-flex align-items-end" style="font-size: .76rem;">
                    Wagon numbers are entered per wagon on the job page (one or several at once).
                </div>
            </div>
        </div>

        <div class="form-section" data-lr-owned>
            <h6><i class="bi bi-file-earmark-check"></i> Customs &amp; compliance</h6>
            <div class="row g-3">
                <div class="col-md-3" data-shipment-block="export">
                    <label class="form-label" for="sb_no">Shipping Bill no</label>
                    <input id="sb_no" type="text" name="sb_no" value="{{ $val('sb_no') }}" class="form-control">
                </div>
                <div class="col-md-3" data-shipment-block="export">
                    <label class="form-label" for="sb_date">S.B. date</label>
                    <input id="sb_date" type="date" name="sb_date" value="{{ $dateVal('sb_date') }}" class="form-control">
                </div>
                <div class="col-md-3" data-shipment-block="import">
                    <label class="form-label" for="be_no">Bill of Entry no</label>
                    <input id="be_no" type="text" name="be_no" value="{{ $val('be_no') }}" class="form-control">
                </div>
                <div class="col-md-3" data-shipment-block="import">
                    <label class="form-label" for="be_date">B.E. date</label>
                    <input id="be_date" type="date" name="be_date" value="{{ $dateVal('be_date') }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="leo_date">LEO date</label>
                    <input id="leo_date" type="date" name="leo_date" value="{{ $dateVal('leo_date') }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="leo_time">LEO time</label>
                    <input id="leo_time" type="time" name="leo_time" value="{{ $val('leo_time') }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="incoterm_id">Incoterm</label>
                    <div class="quick-add-row">
                        <select id="incoterm_id" name="incoterm_id" class="form-select">
                            <option value="">Lane default</option>
                            @foreach ($incoterms as $incoterm)
                                <option value="{{ $incoterm->id }}" @selected($val('incoterm_id') == $incoterm->id)>
                                    {{ $incoterm->code }} — {{ $incoterm->name }}
                                </option>
                            @endforeach
                        </select>
                        @can('masters_reference.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="incoterm" data-target="incoterm_id" title="Add a new incoterm" aria-label="Add a new incoterm"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="form-check mt-md-4 pt-md-2">
                        <input class="form-check-input" type="checkbox" name="is_dangerous" value="1" id="is_dangerous" @checked($val('is_dangerous'))>
                        <label class="form-check-label" for="is_dangerous">Dangerous goods</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="imo_class">IMO class</label>
                    <input id="imo_class" type="text" name="imo_class" value="{{ $val('imo_class') }}" class="form-control @error('imo_class') is-invalid @enderror" maxlength="10" placeholder="e.g. 3 or 4.1">
                    @error('imo_class') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="un_number">UN number</label>
                    <input id="un_number" type="text" name="un_number" value="{{ $val('un_number') }}" class="form-control @error('un_number') is-invalid @enderror" maxlength="10" placeholder="e.g. UN1263">
                    @error('un_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3"></div>
                <div class="col-md-3">
                    <div class="form-check mt-md-4 pt-md-2">
                        <input class="form-check-input" type="checkbox" name="is_reefer" value="1" id="is_reefer" @checked($val('is_reefer'))>
                        <label class="form-check-label" for="is_reefer">Refrigerated (reefer) cargo</label>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="reefer_temp_c">Carry at (&deg;C)</label>
                    <input id="reefer_temp_c" type="number" step="0.1" name="reefer_temp_c" value="{{ $val('reefer_temp_c') !== null && $val('reefer_temp_c') !== '' ? round((float) $val('reefer_temp_c'), 1) : '' }}" class="form-control @error('reefer_temp_c') is-invalid @enderror">
                    @error('reefer_temp_c') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6"></div>
                <div class="col-12 d-flex flex-wrap gap-4 pt-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="fumigation_required" value="1"
                               id="fumigation_required" @checked($val('fumigation_required'))>
                        <label class="form-check-label" for="fumigation_required">Fumigation required</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="phyto_required" value="1"
                               id="phyto_required" @checked($val('phyto_required'))>
                        <label class="form-check-label" for="phyto_required">Phytosanitary required</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="coo_required" value="1"
                               id="coo_required" @checked($val('coo_required'))>
                        <label class="form-check-label" for="coo_required">Certificate of Origin required</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="has_transhipment" value="1"
                               id="has_transhipment" @checked($val('has_transhipment'))>
                        <label class="form-check-label" for="has_transhipment">Transhipment</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Side column --}}
    <div class="col-lg-4">
        <div class="form-section">
            <h6><i class="bi bi-currency-exchange"></i> Value</h6>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="invoice_value">Invoice value</label>
                    <input id="invoice_value" type="number" step="0.01" name="invoice_value" value="{{ $val('invoice_value') }}" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label" for="fob_value">FOB value</label>
                    <input id="fob_value" type="number" step="0.01" name="fob_value" value="{{ $val('fob_value') }}" class="form-control">
                </div>
                <div class="col-7">
                    <label class="form-label" for="currency_id">Currency</label>
                    <select id="currency_id" name="currency_id" class="form-select">
                        @foreach ($currencies as $currency)
                            <option value="{{ $currency->id }}" @selected($val('currency_id', $currencies->firstWhere('code', 'INR')?->id) == $currency->id)>
                                {{ $currency->code }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-5">
                    <label class="form-label" for="exchange_rate">Ex. rate</label>
                    <input id="exchange_rate" type="number" step="0.000001" name="exchange_rate"
                           value="{{ $val('exchange_rate', 1) }}" class="form-control" required>
                </div>
                <div class="col-12">
                    <label class="form-label" for="lc_number">LC number</label>
                    <input id="lc_number" type="text" name="lc_number" value="{{ $val('lc_number') }}" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label" for="lc_date">LC date</label>
                    <input id="lc_date" type="date" name="lc_date" value="{{ $dateVal('lc_date') }}" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label" for="po_number">PO number</label>
                    <input id="po_number" type="text" name="po_number" value="{{ $val('po_number') }}" class="form-control">
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-flag"></i> Status</h6>
            <div class="mb-3">
                <label class="form-label" for="status">Job status</label>
                <select id="status" name="status" class="form-select" required>
                    @foreach (\App\Models\Job::STATUSES as $value => $label)
                        @continue(in_array($value, ['closed', 'cancelled'], true) && ! auth()->user()->hasPermission('jobs.finalise'))
                        <option value="{{ $value }}" @selected($val('status', 'draft') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" rows="4" class="form-control">{{ $val('remarks') }}</textarea>
            </div>
        </div>
    </div>
</div>

@push('styles')
<style>
    /* Set by the chosen quotation: shown, posted, but not editable here. */
    .is-locked { pointer-events: none; background-color: var(--bs-secondary-bg); color: var(--bs-secondary-color); }
</style>
@endpush
@push('scripts')
<script>
    // Show only the fields that belong to the chosen mode and direction.
    (function () {
        const modeSelect = document.querySelector('[data-operation-type]');
        const typeSelect = document.querySelector('[data-shipment-type]');
        const laneSelect = document.getElementById('trade_lane_id');

        function syncMode() {
            const mode = modeSelect.value;

            document.querySelectorAll('[data-mode-block]').forEach((block) => {
                block.style.display = block.dataset.modeBlock === mode ? '' : 'none';
            });

            // Road jobs keep these on the LR: hidden, and switched off so nothing is posted from them.
            const onLr = mode === 'road';
            document.querySelectorAll('[data-lr-owned]').forEach((section) => {
                section.style.display = onLr ? 'none' : '';
                section.querySelectorAll('input, select, textarea').forEach((input) => { input.disabled = onLr; });
            });
            document.querySelectorAll('[data-road-lr-note]').forEach((note) => { note.style.display = onLr ? '' : 'none'; });

            // Only offer lanes that match the chosen mode.
            Array.from(laneSelect.options).forEach((option) => {
                if (!option.value) return;
                const matches = option.dataset.mode === mode;
                option.hidden = !matches;
                if (!matches && option.selected) laneSelect.value = '';
            });
        }

        function syncType() {
            const type = typeSelect.value;

            document.querySelectorAll('[data-shipment-block]').forEach((block) => {
                block.style.display = block.dataset.shipmentBlock === type ? '' : 'none';
            });
        }

        modeSelect.addEventListener('change', syncMode);
        typeSelect.addEventListener('change', syncType);

        // Choosing the quotation carries what it settles into the form and locks those fields.
        // A locked select still posts its value (unlike a disabled one); the server takes them from the quotation anyway.
        const quotationSelect = document.querySelector('[data-quotation]');
        function lock(input, locked) {
            input.classList.toggle('is-locked', locked);
            input.setAttribute('aria-readonly', locked ? 'true' : 'false');
            input.tabIndex = locked ? -1 : 0;
            input.title = locked ? 'Set by the quotation' : '';
            input.closest('.quick-add-row')?.querySelector('[data-quick-add]')?.classList.toggle('d-none', locked);
        }
        function applyQuotation() {
            const fill = JSON.parse(quotationSelect.selectedOptions[0]?.dataset.fill || '{}');
            document.querySelectorAll('.is-locked').forEach((input) => lock(input, false));
            // Mode first, so the lane list is filtered before the quotation's lane is chosen.
            if (fill.operation_type) { modeSelect.value = fill.operation_type; syncMode(); }
            Object.entries(fill).forEach(([field, value]) => {
                const input = document.getElementById(field);
                if (!input) return;
                input.value = value;
                lock(input, true);
            });
            syncType();
        }
        quotationSelect?.addEventListener('change', applyQuotation);

        syncMode();
        syncType();
        // A quotation already chosen (from its page, or after a failed save) is locked in too.
        if (quotationSelect?.value) applyQuotation();
    })();
</script>
@include('jobs._quick-add')
@endpush