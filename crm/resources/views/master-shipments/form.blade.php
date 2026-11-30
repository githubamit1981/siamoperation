@extends('layouts.app')

@section('title', $master->exists ? 'Edit master ' . $master->master_no : 'New master shipment')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $master->exists ? 'Edit ' . $master->master_no : 'New master shipment' }}</h1>
            <p>Carrier, vessel or flight and dates entered here are passed down to every house shipment under this master.</p>
        </div>
    </div>

    <form method="POST" action="{{ $master->exists ? route('master-shipments.update', $master) : route('master-shipments.store') }}" class="card">
        @csrf
        @if ($master->exists) @method('PATCH') @endif
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label" for="m-no">Master bill no (MBL / MAWB)</label><input id="m-no" name="master_no" class="form-control @error('master_no') is-invalid @enderror" maxlength="60" value="{{ old('master_no', $master->master_no) }}" required>@error('master_no')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-4"><label class="form-label" for="m-mode">Mode</label>
                    <select id="m-mode" name="mode" class="form-select" required>@foreach ($modes as $mode)<option value="{{ $mode }}" @selected(old('mode', $master->mode) === $mode)>{{ \App\Models\MasterShipment::MODES[$mode] }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label" for="m-status">Status</label>
                    <select id="m-status" name="status" class="form-select" required>@foreach (\App\Models\MasterShipment::STATUSES as $key => $label)<option value="{{ $key }}" @selected(old('status', $master->status) === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label" for="m-carrier">Carrier (from vendors)</label>
                    <div class="quick-add-row">
                        <select id="m-carrier" name="carrier_id" class="form-select"><option value="">-</option>@foreach ($carriers as $c)<option value="{{ $c->id }}" @selected(old('carrier_id', $master->carrier_id) == $c->id)>{{ $c->name }}</option>@endforeach</select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="carrier" data-target="m-carrier" title="Add a new carrier" aria-label="Add a new carrier"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div></div>
                <div class="col-md-4"><label class="form-label" for="m-cname">Carrier name on documents</label><input id="m-cname" name="carrier_name" class="form-control" maxlength="191" value="{{ old('carrier_name', $master->carrier_name) }}"></div>
                <div class="col-md-2"><label class="form-label" for="m-vessel">Vessel / flight</label><input id="m-vessel" name="vessel_name" class="form-control" maxlength="191" value="{{ old('vessel_name', $master->vessel_name) }}"></div>
                <div class="col-md-2"><label class="form-label" for="m-voy">Voyage</label><input id="m-voy" name="voyage_no" class="form-control" maxlength="60" value="{{ old('voyage_no', $master->voyage_no) }}"></div>
                <div class="col-md-6"><label class="form-label" for="m-pol">Port of loading</label>
                    <select id="m-pol" name="port_of_loading_id" class="form-select"><option value="">-</option>@foreach ($ports as $p)<option value="{{ $p->id }}" @selected(old('port_of_loading_id', $master->port_of_loading_id) == $p->id)>{{ $p->name }} {{ $p->code }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label" for="m-pod">Port of discharge</label>
                    <select id="m-pod" name="port_of_discharge_id" class="form-select"><option value="">-</option>@foreach ($ports as $p)<option value="{{ $p->id }}" @selected(old('port_of_discharge_id', $master->port_of_discharge_id) == $p->id)>{{ $p->name }} {{ $p->code }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label" for="m-etd">ETD</label><input id="m-etd" type="date" name="etd" class="form-control" value="{{ old('etd', $master->etd?->toDateString()) }}"></div>
                <div class="col-md-4"><label class="form-label" for="m-eta">ETA</label><input id="m-eta" type="date" name="eta" class="form-control @error('eta') is-invalid @enderror" value="{{ old('eta', $master->eta?->toDateString()) }}">@error('eta')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-4"><label class="form-label" for="m-cut">Cut-off</label><input id="m-cut" type="date" name="cut_off_on" class="form-control" value="{{ old('cut_off_on', $master->cut_off_on?->toDateString()) }}"></div>
                <div class="col-12"><label class="form-label" for="m-rem">Remarks</label><textarea id="m-rem" name="remarks" rows="2" class="form-control" maxlength="2000">{{ old('remarks', $master->remarks) }}</textarea></div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ $master->exists ? route('master-shipments.show', $master) : route('master-shipments.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button class="btn btn-primary" type="submit">Save</button>
        </div>
    </form>
@endsection

{{-- The "+" add dialogs, outside the page form. --}}
@push('scripts')
    @include('jobs._quick-add', ['quickOnly' => ['carrier']])
@endpush
