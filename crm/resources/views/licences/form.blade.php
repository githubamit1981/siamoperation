@extends('layouts.app')

@section('title', $licence->exists ? 'Edit licence ' . $licence->licence_no : 'New licence')

@section('content')
    <div class="page-head"><div><h1>{{ $licence->exists ? 'Edit ' . $licence->licence_no : 'New licence' }}</h1></div></div>

    <form method="POST" action="{{ $licence->exists ? route('licences.update', $licence) : route('licences.store') }}" class="card">
        @csrf
        @if ($licence->exists) @method('PATCH') @endif
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label" for="l-type">Type</label>
                    <select id="l-type" name="type" class="form-select" required>@foreach (\App\Models\Licence::TYPES as $key => $label)<option value="{{ $key }}" @selected(old('type', $licence->type) === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-4"><label class="form-label" for="l-no">Licence number</label><input id="l-no" name="licence_no" class="form-control @error('licence_no') is-invalid @enderror" maxlength="60" value="{{ old('licence_no', $licence->licence_no) }}" required>@error('licence_no')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-4"><label class="form-label" for="l-cust">Holder</label>
                    <select id="l-cust" name="customer_id" class="form-select" required><option value="">Select</option>@foreach ($customers as $c)<option value="{{ $c->id }}" @selected(old('customer_id', $licence->customer_id) == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label" for="l-iss">Issued on</label><input id="l-iss" type="date" name="issued_on" class="form-control" value="{{ old('issued_on', $licence->issued_on?->toDateString()) }}"></div>
                <div class="col-md-3"><label class="form-label" for="l-to">Valid to</label><input id="l-to" type="date" name="valid_to" class="form-control @error('valid_to') is-invalid @enderror" value="{{ old('valid_to', $licence->valid_to?->toDateString()) }}">@error('valid_to')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                <div class="col-md-3"><label class="form-label" for="l-imp">Duty-free import limit (₹)</label><input id="l-imp" type="number" step="0.01" min="0" name="import_limit_inr" class="form-control" value="{{ old('import_limit_inr', $licence->import_limit_inr ? round((float) $licence->import_limit_inr, 2) : '') }}"></div>
                <div class="col-md-3"><label class="form-label" for="l-exp">Export obligation (₹)</label><input id="l-exp" type="number" step="0.01" min="0" name="export_obligation_inr" class="form-control" value="{{ old('export_obligation_inr', $licence->export_obligation_inr ? round((float) $licence->export_obligation_inr, 2) : '') }}"></div>
                <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="is_closed" value="1" id="l-closed" @checked(old('is_closed', $licence->is_closed))><label class="form-check-label" for="l-closed">Obligation discharged (closed)</label></div></div>
                <div class="col-12"><label class="form-label" for="l-rem">Remarks</label><textarea id="l-rem" name="remarks" rows="2" class="form-control" maxlength="2000">{{ old('remarks', $licence->remarks) }}</textarea></div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-between">
            <a href="{{ $licence->exists ? route('licences.show', $licence) : route('licences.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button class="btn btn-primary" type="submit">Save</button>
        </div>
    </form>
@endsection
