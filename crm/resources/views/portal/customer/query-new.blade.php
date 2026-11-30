@extends('layouts.portal')

@section('title', 'New query')

@section('content')
    <div class="page-head">
        <div><h1>New query or claim</h1><p>Tell us what you need. Our team replies here and by email.</p></div>
        <a href="{{ route('portal.queries') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Queries</a>
    </div>

    <form method="POST" action="{{ route('portal.queries.store') }}" enctype="multipart/form-data" class="card" style="max-width: 760px;">
        @csrf
        <input type="hidden" name="invoice_id" value="{{ old('invoice_id', $invoiceId) }}">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" for="type">What is it about? <span class="text-danger">*</span></label>
                    <select id="type" name="type" class="form-select" required>
                        @foreach (\App\Models\PortalQuery::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', request('type', $invoiceId ? 'invoice' : 'query')) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="job_id">Shipment</label>
                    <select id="job_id" name="job_id" class="form-select">
                        <option value="">Not about one shipment</option>
                        @foreach ($jobs as $j)
                            <option value="{{ $j->id }}" @selected(old('job_id', $job?->id) == $j->id)>{{ $j->job_no }} &middot; {{ $j->job_date?->format('d M Y') }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($job && $job->vehicles->isNotEmpty())
                    <div class="col-md-6">
                        <label class="form-label" for="job_vehicle_id">{{ ucfirst(\App\Support\UnitLabels::for($job->operation_type)['noun']) }}</label>
                        <select id="job_vehicle_id" name="job_vehicle_id" class="form-select">
                            <option value="">All of the shipment</option>
                            @foreach ($job->vehicles->where('status', '!=', 'cancelled') as $unit)
                                <option value="{{ $unit->id }}" @selected(old('job_vehicle_id', request('unit')) == $unit->id)>{{ $unit->vehicle_no }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-12">
                    <label class="form-label" for="subject">Subject <span class="text-danger">*</span></label>
                    <input id="subject" name="subject" value="{{ old('subject') }}" class="form-control @error('subject') is-invalid @enderror" required>
                    @error('subject') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="body">Details <span class="text-danger">*</span></label>
                    <textarea id="body" name="body" rows="5" class="form-control @error('body') is-invalid @enderror" required placeholder="For a shortage or damage, say what and how much, and attach a photo or the signed challan.">{{ old('body') }}</textarea>
                    @error('body') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label class="form-label" for="attachment">Attachment</label>
                    <input id="attachment" type="file" name="attachment" class="form-control @error('attachment') is-invalid @enderror">
                    @error('attachment') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">Optional. PDF, picture, Excel or Word, up to 10 MB.</div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end"><button class="btn btn-primary"><i class="bi bi-send me-1"></i> Send</button></div>
    </form>
@endsection
