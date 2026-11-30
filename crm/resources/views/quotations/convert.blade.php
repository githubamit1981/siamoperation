@extends('layouts.app')

@section('title', 'Convert ' . $quotation->quotation_no)

@section('content')
    <div class="page-head">
        <div>
            <h1>Convert to job</h1>
            <p>
                {{ $quotation->quotation_no }} for {{ $quotation->customer?->name }} &mdash; the agreed rates carry
                across to the job's cost sheet, so nothing is re-keyed.
            </p>
        </div>
        <a href="{{ route('quotations.show', $quotation) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <form method="POST" action="{{ route('quotations.convert', $quotation) }}" novalidate>
                @csrf

                <div class="form-section">
                    <h6><i class="bi bi-briefcase"></i> Job details</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="job_date">Job date <span class="text-danger">*</span></label>
                            <input id="job_date" type="date" name="job_date"
                                   value="{{ old('job_date', now()->toDateString()) }}" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="financial_year_id">Financial year <span class="text-danger">*</span></label>
                            <select id="financial_year_id" name="financial_year_id" class="form-select" required>
                                @foreach ($financialYears as $fy)
                                    <option value="{{ $fy->id }}"
                                            @selected(old('financial_year_id', $quotation->financial_year_id ?? $financialYears->firstWhere('is_current', true)?->id) == $fy->id)>
                                        {{ $fy->label }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="consignee_id">Consignee</label>
                            <div class="quick-add-row">
                                <select id="consignee_id" name="consignee_id" class="form-select">
                                    <option value="">Select</option>
                                    @foreach ($consignees as $consignee)
                                        <option value="{{ $consignee->id }}" @selected(old('consignee_id') == $consignee->id)>
                                            {{ $consignee->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @can('masters_parties.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="consignee" data-target="consignee_id" title="Add a new consignee" aria-label="Add a new consignee"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="customer_order_no">Customer order no</label>
                            <input id="customer_order_no" type="text" name="customer_order_no"
                                   value="{{ old('customer_order_no') }}" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="loading_point_id">Loading point</label>
                            <div class="quick-add-row">
                                <select data-quick-all="#loading_point_id, #delivery_point_id" id="loading_point_id" name="loading_point_id" class="form-select">
                                    <option value="">Select</option>
                                    @foreach ($locations as $location)
                                        <option value="{{ $location->id }}" @selected(old('loading_point_id') == $location->id)>
                                            {{ $location->name }}
                                        </option>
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
                                    <option value="">Select</option>
                                    @foreach ($locations as $location)
                                        <option value="{{ $location->id }}" @selected(old('delivery_point_id') == $location->id)>
                                            {{ $location->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @can('masters_operations.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="location" data-target="delivery_point_id" data-point="delivery" title="Add a new delivery point" aria-label="Add a new delivery point"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="transporter_id">Transporter</label>
                            <div class="quick-add-row">
                                <select id="transporter_id" name="transporter_id" class="form-select">
                                    <option value="">Select</option>
                                    @foreach ($vendors as $vendor)
                                        <option value="{{ $vendor->id }}" @selected(old('transporter_id') == $vendor->id)>
                                            {{ $vendor->name }}
                                        </option>
                                    @endforeach
                                </select>
                                @can('masters_parties.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="transporter" data-target="transporter_id" title="Add a new transporter" aria-label="Add a new transporter"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="no_of_vehicles">No. of vehicles</label>
                            <input id="no_of_vehicles" type="number" name="no_of_vehicles"
                                   value="{{ old('no_of_vehicles', $quotation->quotedVehicleCount()) }}" class="form-control" min="0">
                            @if ($summary = $quotation->vehicleSummary())<div class="form-text" style="font-size: .74rem;">Quoted: {{ $summary }}</div>@endif
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="no_of_packages">Packages</label>
                            <input id="no_of_packages" type="number" name="no_of_packages"
                                   value="{{ old('no_of_packages') }}" class="form-control" min="0">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="gross_weight">Gross weight (MT)</label>
                            <input id="gross_weight" type="number" step="0.001" name="gross_weight"
                                   value="{{ old('gross_weight') }}" class="form-control" min="0">
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 justify-content-end">
                    <a href="{{ route('quotations.show', $quotation) }}" class="btn btn-outline-secondary">Cancel</a>
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-arrow-right-circle me-1"></i> Create the job
                    </button>
                </div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header"><h2>Carried across</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @foreach ([
                                'Customer' => $quotation->customer?->name,
                                'Mode' => \App\Models\Job::OPERATION_TYPES[$quotation->operation_type] ?? null,
                                'Type' => ucfirst($quotation->shipment_type),
                                'Trade lane' => $quotation->tradeLane?->name,
                                'Milestone chain' => $quotation->tradeLane?->milestoneTemplate?->name ?? 'Mode default',
                                'Cargo' => $quotation->cargo?->name,
                                'Currency' => $quotation->currency?->code,
                                'Exchange rate' => $quotation->exchange_rate,
                            ] as $label => $value)
                                <tr>
                                    <td class="text-muted-2" style="width: 46%;">{{ $label }}</td>
                                    <td class="fw-650">{{ filled($value) ? $value : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Agreed rates</h2>
                    <span class="badge-soft badge-green">Becomes revenue on the cost sheet</span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Charge</th><th class="text-end">Qty</th><th class="text-end">Amount</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($quotation->lines as $line)
                                <tr>
                                    <td>
                                        {{ $line->description }}
                                        @if ($line->vehicleType)<div class="text-muted-2" style="font-size: .74rem;"><i class="bi bi-truck"></i> {{ $line->vehicleType->name }}</div>@endif
                                    </td>
                                    <td class="text-end num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</td>
                                    <td class="text-end num fw-650">@money($line->amount)</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr style="background: var(--surface-2);">
                                <td colspan="2" class="text-end fw-650">Total</td>
                                <td class="text-end num fw-650">{{ $quotation->currency?->code }} @money($quotation->grand_total)</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection

{{-- The "+" add dialogs, outside the page form. --}}
@push('scripts')
    @include('jobs._quick-add', ['quickOnly' => ['consignee', 'location', 'transporter']])
@endpush
