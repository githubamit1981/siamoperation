@extends('layouts.app')

@section('title', $lane->exists ? 'Edit trade lane' : 'New trade lane')

@php
    $val = fn ($field, $default = null) => old($field, $lane->{$field} ?? $default);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $lane->exists ? 'Edit trade lane' : 'New trade lane' }}</h1>
            <p>Opening a country is data entry: name the route, pick its milestone chain and checklist, and jobs booked on it follow automatically.</p>
        </div>
        <a href="{{ route('trade-lanes.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <form method="POST" action="{{ $lane->exists ? route('trade-lanes.update', $lane) : route('trade-lanes.store') }}" novalidate>
        @csrf
        @if ($lane->exists) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="form-section">
                    <h6><i class="bi bi-signpost-split"></i> Lane</h6>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label" for="name">Lane name <span class="text-danger">*</span></label>
                            <input id="name" type="text" name="name" value="{{ $val('name') }}"
                                   class="form-control @error('name') is-invalid @enderror" required
                                   placeholder="India (Petrapole) to Bangladesh (Benapole) - Road Export">
                            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="code">Short code</label>
                            <input id="code" type="text" name="code" value="{{ $val('code') }}"
                                   class="form-control @error('code') is-invalid @enderror" placeholder="IN-BD-ROAD-EXP">
                            @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="operation_type">Mode <span class="text-danger">*</span></label>
                            <select id="operation_type" name="operation_type" class="form-select" required>
                                @foreach ($modes as $value => $label)
                                    <option value="{{ $value }}" @selected($val('operation_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="shipment_type">Direction <span class="text-danger">*</span></label>
                            <select id="shipment_type" name="shipment_type" class="form-select" required>
                                <option value="export" @selected($val('shipment_type') === 'export')>Export</option>
                                <option value="import" @selected($val('shipment_type') === 'import')>Import</option>
                                <option value="both" @selected($val('shipment_type') === 'both')>Export and import</option>
                                <option value="domestic" @selected($val('shipment_type') === 'domestic')>Domestic (within India)</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-geo"></i> Route</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="origin_country_id">Origin country</label>
                            <select id="origin_country_id" name="origin_country_id" class="form-select">
                                <option value="">Select</option>
                                @foreach ($countries as $country)
                                    <option value="{{ $country->id }}" @selected($val('origin_country_id') == $country->id)>
                                        {{ $country->name }}{{ $country->is_active ? '' : ' (inactive)' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="origin_port_id">Origin port / border post</label>
                            <select id="origin_port_id" name="origin_port_id" class="form-select">
                                <option value="">Select</option>
                                @foreach ($ports as $port)
                                    <option value="{{ $port->id }}" @selected($val('origin_port_id') == $port->id)>{{ $port->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="destination_country_id">Destination country</label>
                            <select id="destination_country_id" name="destination_country_id" class="form-select">
                                <option value="">Select</option>
                                @foreach ($countries as $country)
                                    <option value="{{ $country->id }}" @selected($val('destination_country_id') == $country->id)>
                                        {{ $country->name }}{{ $country->is_active ? '' : ' (inactive)' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="destination_port_id">Destination port / border post</label>
                            <select id="destination_port_id" name="destination_port_id" class="form-select">
                                <option value="">Select</option>
                                @foreach ($ports as $port)
                                    <option value="{{ $port->id }}" @selected($val('destination_port_id') == $port->id)>{{ $port->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="form-section">
                    <h6><i class="bi bi-diagram-2"></i> What this lane applies</h6>
                    <div class="mb-3">
                        <label class="form-label" for="milestone_template_id">Milestone chain</label>
                        <select id="milestone_template_id" name="milestone_template_id" class="form-select">
                            <option value="">Use the default chain for the mode</option>
                            @foreach ($templates as $template)
                                <option value="{{ $template->id }}" @selected($val('milestone_template_id') == $template->id)>
                                    {{ $template->name }} ({{ $template->items_count }} steps)
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text" style="font-size: .74rem;">
                            Applied to every vehicle booked on this lane.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="document_checklist_template_id">Document checklist</label>
                        <select id="document_checklist_template_id" name="document_checklist_template_id" class="form-select">
                            <option value="">None</option>
                            @foreach ($checklists as $checklist)
                                <option value="{{ $checklist->id }}" @selected($val('document_checklist_template_id') == $checklist->id)>
                                    {{ $checklist->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="default_incoterm_id">Default Incoterm</label>
                        <select id="default_incoterm_id" name="default_incoterm_id" class="form-select">
                            <option value="">None</option>
                            @foreach ($incoterms as $incoterm)
                                <option value="{{ $incoterm->id }}" @selected($val('default_incoterm_id') == $incoterm->id)>
                                    {{ $incoterm->code }} — {{ $incoterm->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="transit_days">Default transit days</label>
                        <input id="transit_days" type="number" name="transit_days" value="{{ $val('transit_days') }}" class="form-control">
                    </div>

                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1"
                               id="is_active" @checked($val('is_active', true))>
                        <label class="form-check-label" for="is_active">Active — available when booking</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('trade-lanes.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> {{ $lane->exists ? 'Save changes' : 'Create lane' }}
            </button>
        </div>
    </form>
@endsection
