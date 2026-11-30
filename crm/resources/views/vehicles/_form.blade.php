@php
    $val = fn ($field, $default = null) => old($field, $jobVehicle->{$field} ?? $default);
    // A date field: the saved value is a date, but after a failed save it comes back as the text that was typed.
    $dateVal = fn ($field) => ($v = $val($field)) instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
    $unitMode = ($job ?? $jobVehicle->job)?->operation_type ?? 'road';
    $unit = \App\Support\UnitLabels::for($unitMode);
    $isRoad = $unitMode === 'road';
@endphp

<div class="row g-3">
    <div class="col-lg-7">
        <div class="form-section">
            <h6><i class="bi bi-{{ $unit['icon'] }}"></i> {{ ucfirst($unit['noun']) }}</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="vehicle_no">{{ $unit['number'] }} <span class="text-danger">*</span></label>
                    <input id="vehicle_no" type="text" name="vehicle_no" value="{{ $val('vehicle_no') }}" list="fleet-list"
                           class="form-control @error('vehicle_no') is-invalid @enderror" required
                           style="text-transform: uppercase;">
                    <datalist id="fleet-list">
                        @foreach ($fleet as $item)
                            <option value="{{ $item->vehicle_no }}">{{ $item->vehicleType?->name }}</option>
                        @endforeach
                    </datalist>
                    @error('vehicle_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                @unless ($isRoad)
                    <div class="col-md-6">
                        <label class="form-label" for="vehicle_size">{{ $unit['size'] }}</label>
                        <input id="vehicle_size" type="text" name="vehicle_size" value="{{ $val('vehicle_size') }}" class="form-control" maxlength="30">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="seal_no">Seal number</label>
                        <input id="seal_no" type="text" name="seal_no" value="{{ $val('seal_no') }}" class="form-control" maxlength="40" style="text-transform: uppercase;">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="unit_ref">{{ $unit['ref'] }}</label>
                        <input id="unit_ref" type="text" name="unit_ref" value="{{ $val('unit_ref') }}" class="form-control" maxlength="60">
                    </div>
                @endunless
                @if ($unitMode === 'sea')
                    <?php $import = ($job ?? $jobVehicle->job)->shipment_type === 'import'; ?>
                    <div class="col-md-6">
                        <label class="form-label" for="equipment_out_on">{{ $import ? 'Container left the port / CFS on' : 'Empty container picked up on' }}</label>
                        <input id="equipment_out_on" type="date" name="equipment_out_on" value="{{ $val('equipment_out_on') instanceof \Carbon\Carbon ? $val('equipment_out_on')->toDateString() : $val('equipment_out_on') }}" class="form-control @error('equipment_out_on') is-invalid @enderror">
                        @error('equipment_out_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="equipment_in_on">{{ $import ? 'Empty returned to the depot on' : 'Gated in at the port on' }}</label>
                        <input id="equipment_in_on" type="date" name="equipment_in_on" value="{{ $val('equipment_in_on') instanceof \Carbon\Carbon ? $val('equipment_in_on')->toDateString() : $val('equipment_in_on') }}" class="form-control @error('equipment_in_on') is-invalid @enderror">
                        @error('equipment_in_on') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="depot_name">Depot</label>
                        <input id="depot_name" type="text" name="depot_name" value="{{ $val('depot_name') }}" class="form-control" maxlength="191">
                    </div>
                @endif
                <div class="col-md-6 {{ $isRoad ? '' : 'd-none' }}">
                    <label class="form-label" for="transhipment_vehicle_no">Transhipment vehicle number</label>
                    <input id="transhipment_vehicle_no" type="text" name="transhipment_vehicle_no"
                           value="{{ $val('transhipment_vehicle_no') }}" class="form-control" style="text-transform: uppercase;">
                    <div class="form-text" style="font-size: .74rem;">
                        The second registration when the load changes vehicle for the border leg.
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="vehicle_type_id">Vehicle type</label>
                    <div class="quick-add-row">
                        <select id="vehicle_type_id" name="vehicle_type_id" class="form-select">
                            <option value="">Select</option>
                            @foreach ($vehicleTypes as $type)
                                <option value="{{ $type->id }}" @selected($val('vehicle_type_id') == $type->id)>
                                    {{ $type->name }}@if ($type->weight_capacity_mt) ({{ rtrim(rtrim(number_format((float) $type->weight_capacity_mt, 3), '0'), '.') }} MT)@endif
                                </option>
                            @endforeach
                        </select>
                        @can('masters_fleet.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="vehicle-type" data-target="vehicle_type_id" title="Add a new vehicle type" aria-label="Add a new vehicle type"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="transporter_id">Transporter</label>
                    <div class="quick-add-row">
                        <select id="transporter_id" name="transporter_id" class="form-select">
                            <option value="">Select</option>
                            @foreach ($transporters as $transporter)
                                <option value="{{ $transporter->id }}" @selected($val('transporter_id') == $transporter->id)>{{ $transporter->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="transporter" data-target="transporter_id" title="Add a new transporter" aria-label="Add a new transporter"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="weight">Weight</label>
                    <input id="weight" type="number" step="0.001" name="weight" value="{{ $val('weight') }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="weight_type">Unit</label>
                    <select id="weight_type" name="weight_type" class="form-select" required>
                        <option value="MTS" @selected($val('weight_type') === 'MTS')>MTS</option>
                        <option value="KGS" @selected($val('weight_type') === 'KGS')>KGS</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="no_of_packages">Packages</label>
                    <input id="no_of_packages" type="number" name="no_of_packages" value="{{ $val('no_of_packages') }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" required>
                        @foreach (['planned', 'placed', 'loaded', 'in_transit', 'at_border', 'delivered', 'cancelled'] as $status)
                            <option value="{{ $status }}" @selected($val('status') === $status)>
                                {{ ucfirst(str_replace('_', ' ', $status)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-person-vcard"></i> Driver &amp; documents</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="driver_name">Driver name</label>
                    <input id="driver_name" type="text" name="driver_name" value="{{ $val('driver_name') }}" class="form-control" list="driver-list">
                    <datalist id="driver-list">
                        @foreach ($drivers as $driver)
                            <option value="{{ $driver->name }}">{{ $driver->mobile }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="driver_mobile">Driver mobile</label>
                    <input id="driver_mobile" type="tel" name="driver_mobile" value="{{ $val('driver_mobile') }}" class="form-control" inputmode="tel">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="driver_licence_no">Driving licence no</label>
                    <input id="driver_licence_no" type="text" name="driver_licence_no" value="{{ $val('driver_licence_no') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="rc_book_no">RC book no</label>
                    <input id="rc_book_no" type="text" name="rc_book_no" value="{{ $val('rc_book_no') }}" class="form-control">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="owner_pan">Owner PAN</label>
                    <input id="owner_pan" type="text" name="owner_pan" value="{{ $val('owner_pan') }}" class="form-control" style="text-transform: uppercase;">
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="form-section">
            <h6><i class="bi bi-receipt"></i> Documents &amp; references</h6>
            <div class="row g-3">
                <div class="col-7">
                    <label class="form-label" for="lr_no">LR number</label>
                    {{-- Issued automatically by the LR form, which stamps it here; not typed on the vehicle. --}}
                    <input id="lr_no" type="text" value="{{ $jobVehicle->lr_no ?? '' }}" placeholder="Not issued yet" class="form-control num" readonly tabindex="-1">
                    <div class="form-text">
                        @if ($jobVehicle->exists && $jobVehicle->lr_no)
                            Issued automatically. <a href="{{ route('lr.create', ['job_vehicle_id' => $jobVehicle->id]) }}">Open the LR</a>
                        @elseif ($jobVehicle->exists)
                            <a href="{{ route('lr.create', ['job_vehicle_id' => $jobVehicle->id]) }}">Create the LR</a>: the number is given automatically.
                        @else
                            Given automatically when the LR is created, after the vehicle is saved.
                        @endif
                    </div>
                </div>
                <div class="col-5">
                    <label class="form-label" for="lr_date">LR date</label>
                    <input id="lr_date" type="date" value="{{ $jobVehicle->lr_date?->format('Y-m-d') }}" class="form-control" readonly tabindex="-1">
                </div>
                <div class="col-7">
                    <label class="form-label" for="cn_no">CN number</label>
                    <input id="cn_no" type="text" name="cn_no" value="{{ $val('cn_no') }}" class="form-control">
                </div>
                <div class="col-5">
                    <label class="form-label" for="cn_date">CN date</label>
                    <input id="cn_date" type="date" name="cn_date" value="{{ $dateVal('cn_date') }}" class="form-control">
                </div>
                <div class="col-7">
                    <label class="form-label" for="way_bill_no">E-way bill number</label>
                    <input id="way_bill_no" type="text" name="way_bill_no" value="{{ $val('way_bill_no') }}" class="form-control">
                </div>
                <div class="col-5">
                    <label class="form-label" for="way_bill_valid_until">Valid until</label>
                    <input id="way_bill_valid_until" type="date" name="way_bill_valid_until"
                           value="{{ $dateVal('way_bill_valid_until') }}" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label" for="kt_entry_serial_no">Kalitala entry serial no</label>
                    <input id="kt_entry_serial_no" type="text" name="kt_entry_serial_no" value="{{ $val('kt_entry_serial_no') }}" class="form-control">
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-signpost"></i> Route &amp; notes</h6>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="loading_point_id">Loading point</label>
                    <div class="quick-add-row">
                        <select data-quick-all="#loading_point_id, #delivery_point_id" id="loading_point_id" name="loading_point_id" class="form-select">
                            <option value="">From the job</option>
                            @foreach ($locations as $location)
                                <option value="{{ $location->id }}" @selected($val('loading_point_id') == $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_operations.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="location" data-target="loading_point_id" data-point="loading" title="Add a new loading point" aria-label="Add a new loading point"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="delivery_point_id">Delivery point</label>
                    <div class="quick-add-row">
                        <select data-quick-all="#loading_point_id, #delivery_point_id" id="delivery_point_id" name="delivery_point_id" class="form-select">
                            <option value="">From the job</option>
                            @foreach ($locations as $location)
                                <option value="{{ $location->id }}" @selected($val('delivery_point_id') == $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_operations.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="location" data-target="delivery_point_id" data-point="delivery" title="Add a new delivery point" aria-label="Add a new delivery point"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label" for="remarks">Remarks</label>
                    <textarea id="remarks" name="remarks" rows="3" class="form-control">{{ $val('remarks') }}</textarea>
                </div>
            </div>
        </div>
    </div>
</div>