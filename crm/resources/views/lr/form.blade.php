@extends('layouts.app')

@section('title', $lr->exists ? 'Edit LR ' . $lr->lr_no : 'New lorry receipt')

@php
    $val = fn ($f, $d = null) => old($f, $lr->{$f} ?? $d);
    $date = fn ($f) => ($v = $val($f)) instanceof \Illuminate\Support\Carbon ? $v->format('Y-m-d') : $v;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $lr->exists ? 'Edit LR ' . $lr->lr_no : 'New lorry receipt' }}</h1>
            <p>Everything here prints onto the consignment note. The PDF is ready as soon as you save.</p>
        </div>
        @if ($forJob ?? null)
            <a href="{{ route('jobs.show', $forJob) }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back to job
            </a>
        @else
            <a href="{{ route('lr.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back to LR Management
            </a>
        @endif
    </div>

    <form method="POST" action="{{ $lr->exists ? route('lr.update', $lr) : route('lr.document.store') }}" novalidate>
        @csrf
        @if ($lr->exists) @method('PUT') @endif

        @if ($forJob ?? null)
            <input type="hidden" name="for_job_id" value="{{ $forJob->id }}">
            <div class="alert alert-info py-2" style="font-size: .86rem;">
                <i class="bi bi-briefcase me-1"></i>
                LR for job <a href="{{ route('jobs.show', $forJob) }}" class="fw-650 num">{{ $forJob->job_no }}</a>
                &middot; {{ $forJob->customer?->name }}.
                Filled from the job. Saving adds the truck to the job, with its milestone chain, unless you pick one of the job's trucks below.
            </div>
        @endif

        <div class="row g-3">
            <div class="col-lg-8">
                <div class="form-section">
                    <h6><i class="bi bi-receipt"></i> Consignment</h6>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label" for="lr_no">Consignment no (LR no)</label>
                            @if ($lr->exists && auth()->user()->isAdmin())
                                {{-- An admin may correct an existing LR's number; it must not be used by any other LR. --}}
                                <input id="lr_no" type="text" name="lr_no" value="{{ old('lr_no', $lr->lr_no) }}" maxlength="60" required
                                       class="form-control num fw-650 @error('lr_no') is-invalid @enderror"
                                       data-check-lr-url="{{ route('lr.check-number', ['except' => $lr->id]) }}" data-original="{{ $lr->lr_no }}" autocomplete="off">
                                <div class="invalid-feedback" data-lr-no-feedback>@error('lr_no'){{ $message }}@enderror</div>
                                <div class="form-text" style="font-size: .72rem;" data-lr-no-help>Admin only: change it to correct the number. It is checked against every other LR.</div>
                            @else
                                {{-- Issued by the system on save; only an admin can correct it afterwards. --}}
                                <input id="lr_no" type="text" value="{{ $lr->lr_no ?? $nextLrNo }}"
                                       class="form-control num fw-650" readonly tabindex="-1"
                                       @unless ($lr->exists) data-next-lr-url="{{ route('lr.next-number') }}" @endunless>
                                <div class="form-text" style="font-size: .72rem;">
                                    @if ($lr->exists)
                                        Automatic: year + running number. Only an admin can change it.
                                    @else
                                        Automatic. Confirmed on save; if another LR is saved first, this one takes the next number.
                                    @endif
                                </div>
                            @endif
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="lr_date">Date <span class="text-danger">*</span></label>
                            <input id="lr_date" type="date" name="lr_date" value="{{ $date('lr_date') }}"
                                   class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="billing_entity_id">Issued by <span class="text-danger">*</span></label>
                            <select id="billing_entity_id" name="billing_entity_id" class="form-select" required>
                                @foreach ($entities as $entity)
                                    <option value="{{ $entity->id }}" @selected($val('billing_entity_id') == $entity->id)>
                                        {{ $entity->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="vehicle_no">Vehicle no <span class="text-danger">*</span></label>
                            <input id="vehicle_no" type="text" name="vehicle_no" value="{{ $val('vehicle_no') }}"
                                   class="form-control @error('vehicle_no') is-invalid @enderror" required
                                   style="text-transform: uppercase;">
                            @error('vehicle_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            @php
                                // From the register a new LR must name its truck, and a linked LR stays linked; only an old unlinked LR may stay so.
                                $mustLink = ! ($forJob ?? null) && (! $lr->exists || $lr->job_vehicle_id);
                            @endphp
                            <label class="form-label" for="job_vehicle_id">{{ ($forJob ?? null) ? 'Truck on this job' : 'Link to a job vehicle' }}@if ($mustLink) <span class="text-danger">*</span>@endif</label>
                            <select id="job_vehicle_id" name="job_vehicle_id" class="form-select @error('job_vehicle_id') is-invalid @enderror" @if ($mustLink) required @endif
                                    @unless ($lr->exists) data-vehicle-details-url="{{ route('lr.vehicle-details', ['vehicle' => '__ID__']) }}" @endunless>
                                <option value="">{{ ($forJob ?? null) ? 'New truck: added to ' . $forJob->job_no . ' on save' : ($mustLink ? 'Pick the job vehicle' : 'Not linked') }}</option>
                                @foreach ($vehicles as $jv)
                                    <option value="{{ $jv->id }}" @selected($val('job_vehicle_id') == $jv->id)>
                                        {{ $jv->vehicle_no }} — {{ $jv->job?->job_no }}
                                    </option>
                                @endforeach
                            </select>
                            @error('job_vehicle_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <div class="form-text" style="font-size: .72rem;">
                                @unless ($lr->exists)
                                    Picking a vehicle fills in its job's details below.
                                @endunless
                                Linking stamps the LR number back onto the vehicle on its job.
                                <span id="vehicle-fill-status" class="text-success"></span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="from_place">From <span class="text-danger">*</span></label>
                            <input id="from_place" type="text" name="from_place" value="{{ $val('from_place') }}"
                                   class="form-control" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="to_place">To <span class="text-danger">*</span></label>
                            <input id="to_place" type="text" name="to_place" value="{{ $val('to_place') }}"
                                   class="form-control" required>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-people"></i> Consignor &amp; consignee</h6>

                    {{-- Picking a party fills its GSTIN and address. The text
                         fields stay editable, because the LR must print what
                         was agreed for this consignment even when that differs
                         from the master record. --}}
                    @foreach ([
                        'consignor' => ['label' => 'Consignor', 'required' => true],
                        'consignee' => ['label' => 'Consignee', 'required' => true],
                    ] as $side => $meta)
                        <div class="row g-3 {{ ! $loop->last ? 'mb-3 pb-3' : '' }}"
                             @if (! $loop->last) style="border-bottom: 1px solid var(--border);" @endif>
                            <div class="col-md-8">
                                <label class="form-label" for="{{ $side }}_picker">
                                    {{ $meta['label'] }} <span class="text-danger">*</span>
                                </label>
                                <div class="input-group">
                                    <select id="{{ $side }}_picker" class="form-select" data-party-picker="{{ $side }}">
                                        <option value="">— Select a party or type below —</option>
                                        @foreach ($partyOptions as $group => $options)
                                            @if (count($options))
                                                <optgroup label="{{ $group }}">
                                                    @foreach ($options as $option)
                                                        <option value="{{ $option['key'] }}"
                                                                data-name="{{ $option['name'] }}"
                                                                data-gstin="{{ $option['gstin'] }}"
                                                                data-address="{{ $option['address'] }}"
                                                                @selected($val($side . '_name') === $option['name'])>
                                                            {{ $option['name'] }}{{ $option['gstin'] ? ' — ' . $option['gstin'] : '' }}
                                                        </option>
                                                    @endforeach
                                                </optgroup>
                                            @endif
                                        @endforeach
                                    </select>
                                    @can('masters_parties.create')
                                        <button class="btn btn-outline-secondary" type="button"
                                                data-add-party="{{ $side }}" title="Add a new party">
                                            <i class="bi bi-plus-lg"></i>
                                        </button>
                                    @endcan
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="{{ $side }}_gstin">{{ $meta['label'] }} GSTIN</label>
                                <input id="{{ $side }}_gstin" type="text" name="{{ $side }}_gstin"
                                       value="{{ $val($side . '_gstin') }}"
                                       class="form-control" style="text-transform: uppercase;">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="{{ $side }}_name">
                                    Name as printed <span class="text-danger">*</span>
                                </label>
                                <input id="{{ $side }}_name" type="text" name="{{ $side }}_name"
                                       value="{{ $val($side . '_name') }}"
                                       class="form-control @error($side . '_name') is-invalid @enderror" required>
                                @error($side . '_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="{{ $side }}_address">Address as printed</label>
                                <textarea id="{{ $side }}_address" name="{{ $side }}_address" rows="2"
                                          class="form-control">{{ $val($side . '_address') }}</textarea>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-box-seam"></i> Goods</h6>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label" for="packages_count">No. of packages</label>
                            <input id="packages_count" type="text" name="packages_count" value="{{ $val('packages_count') }}"
                                   class="form-control" placeholder="1200 BAGS">
                        </div>
                        <div class="col-md-9">
                            <label class="form-label" for="goods_description">Description (said to contain)</label>
                            <input id="goods_description" type="text" name="goods_description" value="{{ $val('goods_description') }}"
                                   class="form-control" placeholder="CARPMAX 22/3 -3 mm(LP)- 25 KG BAG">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="actual_weight">Net weight</label>
                            <input id="actual_weight" type="number" step="0.001" min="0" name="actual_weight"
                                   value="{{ $val('actual_weight') }}" class="form-control text-end">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="charged_weight">Gross weight</label>
                            <input id="charged_weight" type="number" step="0.001" min="0" name="charged_weight"
                                   value="{{ $val('charged_weight') }}" class="form-control text-end">
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label" for="weight_unit">Unit</label>
                            <select id="weight_unit" name="weight_unit" class="form-select" required>
                                <option value="KGS" @selected($val('weight_unit') === 'KGS')>KGS</option>
                                <option value="MTS" @selected($val('weight_unit') === 'MTS')>MTS</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="weight_is_fixed" value="1"
                                       id="weight_is_fixed" @checked($val('weight_is_fixed', true))>
                                <label class="form-check-label" for="weight_is_fixed">
                                    Rate is fixed &mdash; print "Fixed" in the weight columns
                                </label>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="customer_invoice_no">Invoice no</label>
                            <input id="customer_invoice_no" type="text" name="customer_invoice_no" value="{{ $val('customer_invoice_no') }}" class="form-control">
                            <div class="form-text" style="font-size:.74rem;">Printed under the goods description.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="customer_invoice_date">Invoice date</label>
                            <input id="customer_invoice_date" type="date" name="customer_invoice_date" value="{{ $date('customer_invoice_date') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="eway_bill_no">E-way bill no</label>
                            <input id="eway_bill_no" type="text" name="eway_bill_no" value="{{ $val('eway_bill_no') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="eway_bill_date">E-way bill date</label>
                            <input id="eway_bill_date" type="date" name="eway_bill_date" value="{{ $date('eway_bill_date') }}" max="{{ now()->toDateString() }}"
                                   class="form-control @error('eway_bill_date') is-invalid @enderror">
                            @error('eway_bill_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="eway_bill_valid_until">E-way bill valid until</label>
                            <input id="eway_bill_valid_until" type="date" name="eway_bill_valid_until" value="{{ $date('eway_bill_valid_until') }}"
                                   class="form-control @error('eway_bill_valid_until') is-invalid @enderror">
                            @error('eway_bill_valid_until') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            <div class="form-text" style="font-size:.74rem;">The truck is flagged on the dashboard if it is still on the road after this date.</div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-geo"></i> Delivery door / godown</h6>
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="delivery_at_name">Name</label>
                            <input id="delivery_at_name" type="text" name="delivery_at_name"
                                   value="{{ $val('delivery_at_name') }}" class="form-control">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="delivery_at_address">Address</label>
                            <input id="delivery_at_address" type="text" name="delivery_at_address"
                                   value="{{ $val('delivery_at_address') }}" class="form-control" placeholder="Mondal Para, Bongaon">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="delivery_at_state">State</label>
                            <input id="delivery_at_state" type="text" name="delivery_at_state"
                                   value="{{ $val('delivery_at_state', 'W.B') }}" class="form-control">
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-shield-check"></i> Cargo, route &amp; customs</h6>
                    <p class="text-muted-2 mb-3" style="font-size: .8rem;">
                        For road jobs these are kept per truck here, not on the job. Saving fills any of them the job has left empty.
                    </p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="cargo_id">Cargo type</label>
                            <div class="quick-add-row">
                                <select id="cargo_id" name="cargo_id" class="form-select" data-quick-label="name">
                                    <option value="">—</option>
                                    @foreach ($cargoes as $cargo)
                                        <option value="{{ $cargo->id }}" @selected($val('cargo_id') == $cargo->id)>{{ $cargo->name }}</option>
                                    @endforeach
                                </select>
                                @can('masters_operations.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="cargo" data-target="cargo_id" title="Add a new cargo type" aria-label="Add a new cargo type"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label" for="volume">Volume (CBM)</label>
                            <input id="volume" type="number" step="0.001" min="0" name="volume" value="{{ $val('volume') }}" class="form-control text-end">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="transhipment_place">Transhipment / border point</label>
                            <input id="transhipment_place" type="text" name="transhipment_place" value="{{ $val('transhipment_place') }}" class="form-control" placeholder="Petrapole">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="export_date">Border crossing date</label>
                            <input id="export_date" type="date" name="export_date" value="{{ $date('export_date') }}" class="form-control">
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="form-label" for="sb_no">Shipping Bill no</label>
                            <input id="sb_no" type="text" name="sb_no" value="{{ $val('sb_no') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="sb_date">SB date</label>
                            <input id="sb_date" type="date" name="sb_date" value="{{ $date('sb_date') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="be_no">Bill of Entry no</label>
                            <input id="be_no" type="text" name="be_no" value="{{ $val('be_no') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="be_date">BE date</label>
                            <input id="be_date" type="date" name="be_date" value="{{ $date('be_date') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="leo_date">LEO date</label>
                            <input id="leo_date" type="date" name="leo_date" value="{{ $date('leo_date') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="leo_time">LEO time</label>
                            <input id="leo_time" type="time" name="leo_time" value="{{ $val('leo_time') ? substr((string) $val('leo_time'), 0, 5) : '' }}" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="incoterm_id">Incoterm</label>
                            <div class="quick-add-row">
                                <select id="incoterm_id" name="incoterm_id" class="form-select">
                                    <option value="">—</option>
                                    @foreach ($incoterms as $term)
                                        <option value="{{ $term->id }}" @selected($val('incoterm_id') == $term->id)>{{ $term->code }} — {{ $term->name }}</option>
                                    @endforeach
                                </select>
                                @can('masters_reference.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="incoterm" data-target="incoterm_id" title="Add a new incoterm" aria-label="Add a new incoterm"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                        </div>

                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="is_dangerous" value="1" id="is_dangerous" @checked($val('is_dangerous'))>
                                <label class="form-check-label" for="is_dangerous">Dangerous goods</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="imo_class">IMO class</label>
                            <input id="imo_class" type="text" name="imo_class" value="{{ $val('imo_class') }}" maxlength="10" placeholder="e.g. 3 or 4.1"
                                   class="form-control @error('imo_class') is-invalid @enderror">
                            @error('imo_class') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="un_number">UN number</label>
                            <input id="un_number" type="text" name="un_number" value="{{ $val('un_number') }}" maxlength="10" placeholder="e.g. UN1263"
                                   class="form-control @error('un_number') is-invalid @enderror">
                            @error('un_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="is_reefer" value="1" id="is_reefer" @checked($val('is_reefer'))>
                                <label class="form-check-label" for="is_reefer">Refrigerated (reefer) cargo</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="reefer_temp_c">Carry at (°C)</label>
                            <input id="reefer_temp_c" type="number" step="0.1" name="reefer_temp_c" value="{{ $val('reefer_temp_c') }}"
                                   class="form-control text-end @error('reefer_temp_c') is-invalid @enderror">
                            @error('reefer_temp_c') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-3">
                            @foreach (['fumigation_required' => 'Fumigation required', 'phyto_required' => 'Phytosanitary certificate', 'coo_required' => 'Certificate of origin', 'has_transhipment' => 'Transhipment'] as $flag => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="{{ $flag }}" value="1" id="{{ $flag }}" @checked($val($flag))>
                                    <label class="form-check-label" for="{{ $flag }}">{{ $label }}</label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-card-list"></i> Customer references</h6>
                    <div class="row g-3">
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="lr_type">LR type</label>
                            <select id="lr_type" name="lr_type" class="form-select">
                                <option value="">—</option>
                                @foreach (\App\Models\LrRegister::LR_TYPES as $value => $label)
                                    <option value="{{ $value }}" @selected($val('lr_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="bid_lot">Bid lot</label>
                            <input id="bid_lot" type="text" name="bid_lot" value="{{ $val('bid_lot') }}" class="form-control" placeholder="1ST">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="trip_no">Trip no</label>
                            <input id="trip_no" type="text" name="trip_no" value="{{ $val('trip_no') }}" class="form-control">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="drop_point">Drop point</label>
                            <div class="quick-add-row">
                                <select id="drop_point" name="drop_point" class="form-select">
                                    <option value="">—</option>
                                    @foreach (array_merge(\App\Models\LrRegister::dropPoints(), array_filter([$val('drop_point') => $val('drop_point')])) as $value => $label)
                                        <option value="{{ $value }}" @selected($val('drop_point') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @can('lr.view')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="drop-point" data-target="drop_point" title="Add a drop point" aria-label="Add a drop point"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="so_sto_no">SO / STO no</label>
                            <input id="so_sto_no" type="text" name="so_sto_no" value="{{ $val('so_sto_no') }}" class="form-control"
                                   placeholder="Separate two numbers with a comma">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="contact_details">Contact at delivery</label>
                            <input id="contact_details" type="text" name="contact_details" value="{{ $val('contact_details') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="billing_document_no">Billing document no</label>
                            <input id="billing_document_no" type="text" name="billing_document_no" value="{{ $val('billing_document_no') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="delivery_number">Delivery number</label>
                            <input id="delivery_number" type="text" name="delivery_number" value="{{ $val('delivery_number') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="shipment_no">Shipment no</label>
                            <input id="shipment_no" type="text" name="shipment_no" value="{{ $val('shipment_no') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="order_no">Customer order no</label>
                            <input id="order_no" type="text" name="order_no" value="{{ $val('order_no') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="order_date">Order date</label>
                            <input id="order_date" type="date" name="order_date" value="{{ $date('order_date') }}" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="indent_date">Indent date</label>
                            <input id="indent_date" type="date" name="indent_date" value="{{ $date('indent_date') }}"
                                   class="form-control @error('indent_date') is-invalid @enderror">
                            @error('indent_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="indented_vehicle_type_id">Vehicle type as per indent</label>
                            <div class="quick-add-row">
                                <select id="indented_vehicle_type_id" name="indented_vehicle_type_id" class="form-select" data-quick-label="name">
                                    <option value="">—</option>
                                    @foreach ($vehicleTypes as $type)
                                        <option value="{{ $type->id }}" @selected($val('indented_vehicle_type_id') == $type->id)>{{ $type->name }}</option>
                                    @endforeach
                                </select>
                                @can('masters_fleet.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="vehicle-type" data-target="indented_vehicle_type_id" title="Add a new vehicle type" aria-label="Add a new vehicle type"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                            <div class="form-text" style="font-size: .72rem;">You are warned if the truck placed is a different type.</div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-truck"></i> Transporter</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="transporter_id">Transporter</label>
                            <div class="quick-add-row">
                                <select id="transporter_id" name="transporter_id" class="form-select">
                                    <option value="">—</option>
                                    @foreach ($transporters as $t)
                                        <option value="{{ $t->id }}" @selected($val('transporter_id') == $t->id)>{{ $t->name }}</option>
                                    @endforeach
                                </select>
                                @can('masters_parties.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="transporter" data-target="transporter_id" title="Add a new transporter" aria-label="Add a new transporter"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                        </div>
                        <div class="col-md-6 d-flex align-items-end">
                            <div class="text-muted-2 mb-2" style="font-size:.8rem;">
                                <i class="bi bi-currency-rupee"></i> The transporter payment (trip freight, advance, TDS, bill) and the customer rate are entered in the job's
                                @if ($lr->exists && $lr->job_id)
                                    <a href="{{ route('jobs.show', $lr->job_id) }}#tab-money">Cost and Sell</a> tab.
                                @else
                                    <strong>Cost and Sell</strong> tab, once the LR is saved on a job's truck.
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="form-section">
                    <h6><i class="bi bi-cash-stack"></i> Charges</h6>
                    {{-- Which of these reach the money (see TransportCost): the rest are printed on the LR only. --}}
                    <p class="text-muted-2 mb-2" style="font-size: .76rem;">
                        <i class="bi bi-info-circle"></i> Hamali, surcharge, risk and statistical charges are paid to the transporter: saving the LR books them
                        as this truck's expenses, waiting for approval. Freight and GST are printed on the LR only.
                    </p>
                    <div class="row g-2">
                        @foreach ([
                            'freight' => 'Freight',
                            'hamali_charge' => 'Hamali charge',
                            'surcharge' => 'Sur. ch.',
                            'statistical_charge' => 'Statistical charge',
                            'risk_charge' => 'Risk ch.',
                            'gst_charge' => 'GST ch.',
                        ] as $field => $label)
                            <div class="col-12">
                                <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                                <input id="{{ $field }}" type="number" step="0.01" min="0" name="{{ $field }}"
                                       value="{{ $val($field, 0) }}" class="form-control form-control-sm text-end" data-charge>
                            </div>
                        @endforeach
                        <div class="col-12">
                            <hr style="border-color: var(--border);">
                            <div class="d-flex justify-content-between">
                                <span class="fw-650">Total</span>
                                <span class="num fw-650" id="charge-total" style="font-size: 1.1rem;">0.00</span>
                            </div>
                        </div>
                        <div class="col-12 mt-2">
                            <label class="form-label" for="freight_terms">Freight terms</label>
                            <select id="freight_terms" name="freight_terms" class="form-select form-select-sm" required>
                                <option value="to_pay" @selected($val('freight_terms') === 'to_pay')>To pay</option>
                                <option value="paid" @selected($val('freight_terms') === 'paid')>Paid</option>
                                <option value="tbb" @selected($val('freight_terms') === 'tbb')>To be billed</option>
                            </select>
                        </div>
                        <div class="col-7">
                            <label class="form-label" for="declared_value">Declared value</label>
                            <input id="declared_value" type="number" step="0.01" min="0" name="declared_value"
                                   value="{{ $val('declared_value') }}" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-5">
                            <label class="form-label" for="declared_value_currency">Currency</label>
                            <input id="declared_value_currency" type="text" maxlength="3" name="declared_value_currency"
                                   value="{{ $val('declared_value_currency', 'USD') }}"
                                   class="form-control form-control-sm" style="text-transform: uppercase;">
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-shield-exclamation"></i> Risk &amp; demurrage</h6>
                    <div class="mb-3">
                        <label class="form-label" for="risk_type">Carried at</label>
                        <select id="risk_type" name="risk_type" class="form-select" required>
                            <option value="owner" @selected($val('risk_type') === 'owner')>Owner's risk</option>
                            <option value="carrier" @selected($val('risk_type') === 'carrier')>Carrier's risk</option>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label" for="demurrage_after_days">Free days</label>
                            <input id="demurrage_after_days" type="number" min="0" name="demurrage_after_days"
                                   value="{{ $val('demurrage_after_days') }}" class="form-control form-control-sm text-end">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="demurrage_rate_per_qtl">Rate / day / Qtl</label>
                            <input id="demurrage_rate_per_qtl" type="number" step="0.01" min="0" name="demurrage_rate_per_qtl"
                                   value="{{ $val('demurrage_rate_per_qtl') }}" class="form-control form-control-sm text-end">
                        </div>
                    </div>
                    <div class="form-text mt-2" style="font-size: .74rem;">
                        Printed in the demurrage clause on the note.
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-chat-left-text"></i> Internal remarks</h6>
                    <textarea name="remarks" rows="2" class="form-control">{{ $val('remarks') }}</textarea>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('lr.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> {{ $lr->exists ? 'Save changes' : 'Create the LR' }}
            </button>
        </div>
    </form>

    {{-- Kept outside the LR form: a form cannot be nested inside another. --}}
    @can('masters_parties.create')
        <div class="modal fade" id="add-party-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Add a party</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted-2" style="font-size: .84rem;">
                            Saved to the party list, so it is available on the next LR and on jobs.
                        </p>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="np-name">Name <span class="text-danger">*</span></label>
                                <input id="np-name" type="text" class="form-control" required>
                                <div class="invalid-feedback" data-error="name"></div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="np-gstin">GSTIN</label>
                                <input id="np-gstin" type="text" class="form-control" style="text-transform: uppercase;">
                                <div class="invalid-feedback" data-error="gstin"></div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="np-address">Address</label>
                                <textarea id="np-address" rows="2" class="form-control"></textarea>
                            </div>
                            {{-- Country, then State, then City: the same GeoNames type-ahead as the master forms (partials.geo-lookup). --}}
                            @php $npIndia = \App\Models\Country::where('iso2', 'IN')->value('id'); @endphp
                            <div class="col-md-6">
                                <label class="form-label" for="np-country">Country</label>
                                <select id="np-country" class="form-select" data-no-search data-default="{{ $npIndia }}">
                                    <option value="">Not set</option>
                                    @foreach (\App\Models\Country::orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'iso2']) as $country)
                                        <option value="{{ $country->id }}" data-iso2="{{ $country->iso2 }}" @selected($country->id === $npIndia)>{{ $country->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="np-state">State</label>
                                <input id="np-state" type="text" class="form-control" maxlength="191" autocomplete="off" data-geo="state" data-geo-country-field="np-country">
                                <input id="np-state-geocode" type="hidden" value="" data-geo-code-for="np-state">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="np-city">City</label>
                                <input id="np-city" type="text" class="form-control" maxlength="120" autocomplete="off" data-geo="city" data-geo-country-field="np-country" data-geo-state-field="np-state">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="np-pincode">PIN / ZIP code</label>
                                <input id="np-pincode" type="text" class="form-control" maxlength="20">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="np-pan">PAN</label>
                                <input id="np-pan" type="text" class="form-control" style="text-transform: uppercase;">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="np-phone">Phone</label>
                                <input id="np-phone" type="tel" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="np-email">Email</label>
                                <input id="np-email" type="email" class="form-control">
                                <div class="invalid-feedback" data-error="email"></div>
                            </div>
                        </div>
                        <div class="alert alert-danger mt-3 d-none" data-party-error></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" data-save-party>
                            <i class="bi bi-check-lg me-1"></i> Add and select
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endcan
@endsection

@push('scripts')
<script>
    (function () {
        const fields = Array.from(document.querySelectorAll('[data-charge]'));
        const total = document.getElementById('charge-total');

        function recalc() {
            const sum = fields.reduce((acc, el) => acc + (parseFloat(el.value) || 0), 0);
            total.textContent = sum.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        fields.forEach((el) => el.addEventListener('input', recalc));

        // Gross defaults to net until someone types a different figure.
        const net = document.getElementById('actual_weight');
        const gross = document.getElementById('charged_weight');

        net.addEventListener('input', () => {
            if (!gross.dataset.touched) gross.value = net.value;
        });
        gross.addEventListener('input', () => { gross.dataset.touched = '1'; });

        recalc();
    })();

    // ------------------------------------------------------------ LR number
    // The series follows the financial year of the LR date, so the number shown follows the date.

    (function () {
        const lrNo = document.querySelector('[data-next-lr-url]');
        const date = document.getElementById('lr_date');
        if (!lrNo || !date) return;

        date.addEventListener('change', async () => {
            if (!date.value) return;
            try {
                const url = new URL(lrNo.dataset.nextLrUrl, window.location.origin);
                url.searchParams.set('date', date.value);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.ok) lrNo.value = (await response.json()).lr_no;
            } catch {
                // Keep the number already shown; the real one is given on save.
            }
        });
    })();

    // ------------------------------------------------------------ job vehicle
    // Picking a vehicle while adding an LR fills in what its job already knows.

    (function () {
        const select = document.querySelector('[data-vehicle-details-url]');
        if (!select) return;
        const status = document.getElementById('vehicle-fill-status');

        select.addEventListener('change', async () => {
            status.textContent = '';
            if (!select.value) return;

            try {
                const response = await fetch(select.dataset.vehicleDetailsUrl.replace('__ID__', select.value), {
                    headers: { Accept: 'application/json' },
                });
                if (!response.ok) return;
                const data = await response.json();

                // One truck carries one LR: open the one it has rather than start a second.
                if (data.existing) {
                    if (confirm(`This vehicle already has LR ${data.existing.lr_no}. Open that LR instead?`)) {
                        window.location = data.existing.edit_url;
                    } else {
                        select.value = '';
                    }
                    return;
                }

                Object.entries(data.fields).forEach(([field, value]) => {
                    const input = document.getElementById(field);
                    if (!input || input === select) return;
                    if (input.type === 'checkbox') {
                        input.checked = Boolean(value);
                    } else {
                        input.value = value;
                    }
                    // Let the other parts of the form react: totals, gross weight, the payment figures.
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });

                // Show the matching party in the pickers, when it is on the list.
                ['consignor', 'consignee'].forEach((side) => {
                    const picker = document.getElementById(`${side}_picker`);
                    const match = Array.from(picker?.options || []).find((o) => o.dataset.name && o.dataset.name === data.fields[`${side}_name`]);
                    if (picker) picker.value = match ? match.value : '';
                });

                // Filled, not typed: gross keeps following net until someone types a different figure.
                delete document.getElementById('charged_weight').dataset.touched;

                status.textContent = 'Filled from the job.';
            } catch {
                // Nothing filled; the form can still be completed by hand.
            }
        });
    })();

    // ------------------------------------------------------------ parties

    // Bootstrap arrives with the page's deferred app script, so this waits until the page has loaded.
    document.addEventListener('DOMContentLoaded', function () {
        const pickers = Array.from(document.querySelectorAll('[data-party-picker]'));
        if (!pickers.length) return;

        const csrf = document.querySelector('meta[name="csrf-token"]')?.content;

        // Copies the selected party into the three printed fields. Clearing the
        // picker leaves what is typed alone, so a one-off party can be entered
        // by hand without being forced into the master list.
        function apply(picker) {
            const option = picker.selectedOptions[0];
            if (!option || !option.value) return;

            const side = picker.dataset.partyPicker;
            document.getElementById(`${side}_name`).value = option.dataset.name || '';
            document.getElementById(`${side}_gstin`).value = option.dataset.gstin || '';
            document.getElementById(`${side}_address`).value = option.dataset.address || '';
        }

        pickers.forEach((picker) => picker.addEventListener('change', () => apply(picker)));

        const modalEl = document.getElementById('add-party-modal');
        if (!modalEl) return;

        const modal = new bootstrap.Modal(modalEl);
        const errorBox = modalEl.querySelector('[data-party-error]');
        const saveBtn = modalEl.querySelector('[data-save-party]');
        let targetSide = null;

        const fieldIds = {
            name: 'np-name', gstin: 'np-gstin', address: 'np-address', city: 'np-city',
            country_id: 'np-country', country_state_id: 'np-state', country_state_id_geocode: 'np-state-geocode',
            pincode: 'np-pincode', pan: 'np-pan', phone: 'np-phone', email: 'np-email',
        };

        function resetModal() {
            Object.values(fieldIds).forEach((id) => { document.getElementById(id).value = ''; });
            const country = document.getElementById(fieldIds.country_id);
            country.value = country.dataset.default || '';
            modalEl.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
            errorBox.classList.add('d-none');
            errorBox.textContent = '';
        }

        document.querySelectorAll('[data-add-party]').forEach((btn) => {
            btn.addEventListener('click', () => {
                targetSide = btn.dataset.addParty;
                resetModal();
                // Carry across whatever is already typed, so nothing is lost.
                document.getElementById(fieldIds.name).value =
                    document.getElementById(`${targetSide}_name`).value || '';
                document.getElementById(fieldIds.gstin).value =
                    document.getElementById(`${targetSide}_gstin`).value || '';
                document.getElementById(fieldIds.address).value =
                    document.getElementById(`${targetSide}_address`).value || '';
                modal.show();
            });
        });

        saveBtn.addEventListener('click', async () => {
            const payload = {};
            Object.entries(fieldIds).forEach(([key, id]) => {
                const value = document.getElementById(id).value.trim();
                if (value) payload[key] = value;
            });

            modalEl.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
            errorBox.classList.add('d-none');
            saveBtn.disabled = true;

            try {
                const response = await fetch(@json(route('parties.store')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify(payload),
                });

                const data = await response.json();

                if (response.status === 422) {
                    Object.entries(data.errors || {}).forEach(([field, messages]) => {
                        const input = document.getElementById(fieldIds[field]);
                        const hint = modalEl.querySelector(`[data-error="${field}"]`);
                        if (input) input.classList.add('is-invalid');
                        if (hint) hint.textContent = messages[0];
                    });
                    return;
                }

                if (!response.ok) {
                    errorBox.textContent = data.message || 'The party could not be saved.';
                    errorBox.classList.remove('d-none');
                    return;
                }

                // Add the party to both pickers so it can be used on either side.
                pickers.forEach((picker) => {
                    let group = Array.from(picker.querySelectorAll('optgroup'))
                        .find((g) => g.label === 'Other parties');

                    if (!group) {
                        group = document.createElement('optgroup');
                        group.label = 'Other parties';
                        picker.appendChild(group);
                    }

                    if (!picker.querySelector(`option[value="${data.option.key}"]`)) {
                        const opt = new Option(
                            data.option.gstin ? `${data.option.name} — ${data.option.gstin}` : data.option.name,
                            data.option.key
                        );
                        opt.dataset.name = data.option.name;
                        opt.dataset.gstin = data.option.gstin || '';
                        opt.dataset.address = data.option.address || '';
                        group.appendChild(opt);
                    }
                });

                const picker = document.querySelector(`[data-party-picker="${targetSide}"]`);
                picker.value = data.option.key;
                apply(picker);
                modal.hide();
            } catch {
                errorBox.textContent = 'Could not reach the server. Check your connection and try again.';
                errorBox.classList.remove('d-none');
            } finally {
                saveBtn.disabled = false;
            }
        });
    });
</script>
<script>
    // An admin correcting an LR number: told at once whether it is free, and the form is not sent with a number in use.
    document.addEventListener('DOMContentLoaded', () => {
        const input = document.querySelector('[data-check-lr-url]');
        if (!input) return;
        const feedback = document.querySelector('[data-lr-no-feedback]');
        const help = document.querySelector('[data-lr-no-help]');
        let timer = null;
        let taken = false;

        const show = (ok, message) => {
            taken = !ok;
            input.classList.toggle('is-invalid', !ok);
            input.classList.toggle('is-valid', ok && input.value.trim() !== input.dataset.original);
            feedback.textContent = ok ? '' : message;
            if (ok && input.value.trim() !== input.dataset.original) help.textContent = message;
        };

        const check = async () => {
            const value = input.value.replace(/\s+/g, '');
            if (value === input.dataset.original) { show(true, ''); return; }
            try {
                const url = new URL(input.dataset.checkLrUrl, window.location.href);
                url.searchParams.set('lr_no', value);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) return;
                const data = await response.json();
                show(data.available, data.message);
            } catch (e) { /* the save checks again */ }
        };

        input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(check, 350); });
        input.form?.addEventListener('submit', (event) => {
            if (taken) { event.preventDefault(); input.focus(); }
        });
    });
</script>
{{-- "+" beside Cargo type and Vehicle type as per indent. --}}
@include('jobs._quick-add', ['quickOnly' => ['cargo', 'vehicle-type', 'incoterm', 'transporter', 'drop-point']])
{{-- The party dialog's State and City type-ahead (once per page, even if a quick-add dialog brought it already). --}}
@include('partials.geo-lookup')
@endpush
