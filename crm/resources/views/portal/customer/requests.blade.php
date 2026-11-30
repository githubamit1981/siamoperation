@extends('layouts.portal')

@section('title', 'Book or ask for a quotation')

@php $kind = old('kind', request('kind', 'booking')) === 'quote' ? 'quote' : 'booking'; @endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Book a shipment or ask for a quotation</h1>
            <p>Tell us what you need moved. For a booking, our team confirms it or comes back to you with a reason; for a quotation, we send you our price.</p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <form method="POST" action="{{ route('portal.requests.store') }}" class="card" enctype="multipart/form-data">
                @csrf
                <div class="card-header"><h2>New request</h2></div>
                <div class="card-body">
                    @if ($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif
                    <div class="row g-3">
                        <div class="col-12">
                            <span class="form-label d-block">What do you need? <span class="text-danger">*</span></span>
                            <div class="btn-group w-100" role="group" aria-label="Booking or quotation">
                                <input type="radio" class="btn-check" name="kind" id="kind-booking" value="booking" @checked($kind === 'booking') data-request-kind>
                                <label class="btn btn-outline-primary" for="kind-booking"><i class="bi bi-truck me-1"></i> Book a shipment</label>
                                <input type="radio" class="btn-check" name="kind" id="kind-quote" value="quote" @checked($kind === 'quote') data-request-kind>
                                <label class="btn btn-outline-primary" for="kind-quote"><i class="bi bi-calculator me-1"></i> Ask for a quotation</label>
                            </div>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="operation_type">Mode <span class="text-danger">*</span></label>
                            <select id="operation_type" name="operation_type" class="form-select">
                                @foreach (\App\Models\Job::OPERATION_TYPES as $value => $label)<option value="{{ $value }}" @selected(old('operation_type', 'road') === $value)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="shipment_type">Type <span class="text-danger">*</span></label>
                            <select id="shipment_type" name="shipment_type" class="form-select">
                                @foreach (['export' => 'Export', 'import' => 'Import', 'domestic' => 'Within India'] as $value => $label)<option value="{{ $value }}" @selected(old('shipment_type', 'export') === $value)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="ready_on" data-kind-label data-booking="Ready to load on" data-quote="Expected from">{{ $kind === 'quote' ? 'Expected from' : 'Ready to load on' }}</label>
                            <input id="ready_on" type="date" name="ready_on" value="{{ old('ready_on') }}" class="form-control" min="{{ now()->toDateString() }}">
                        </div>
                        <div class="col-md-6"><label class="form-label" for="loading_point">Pick up from <span class="text-danger">*</span></label><input id="loading_point" name="loading_point" value="{{ old('loading_point') }}" class="form-control" required maxlength="191"></div>
                        <div class="col-md-6"><label class="form-label" for="delivery_point">Deliver to <span class="text-danger">*</span></label><input id="delivery_point" name="delivery_point" value="{{ old('delivery_point') }}" class="form-control" required maxlength="191"></div>
                        <div class="col-12"><label class="form-label" for="cargo_description">What is being moved <span class="text-danger">*</span></label><input id="cargo_description" name="cargo_description" value="{{ old('cargo_description') }}" class="form-control" required maxlength="191"></div>
                        <div class="col-6 col-md-4"><label class="form-label" for="weight">Weight</label><input id="weight" type="number" step="0.001" min="0" name="weight" value="{{ old('weight') }}" class="form-control"></div>
                        <div class="col-6 col-md-4"><label class="form-label" for="weight_type">Unit</label><select id="weight_type" name="weight_type" class="form-select"><option value="MTS" @selected(old('weight_type', 'MTS') === 'MTS')>MTS</option><option value="KGS" @selected(old('weight_type') === 'KGS')>KGS</option></select></div>
                        <div class="col-12 col-md-4"><label class="form-label" for="vehicles_needed">Vehicles needed</label><input id="vehicles_needed" type="number" min="1" max="200" name="vehicles_needed" value="{{ old('vehicles_needed', 1) }}" class="form-control"></div>
                        <div class="col-12" data-kind-only="quote" @if ($kind !== 'quote') hidden @endif>
                            <label class="form-label" for="expected_volume">Expected volume</label>
                            <input id="expected_volume" name="expected_volume" value="{{ old('expected_volume') }}" class="form-control" maxlength="191" placeholder="e.g. 20 trucks a month, or 500 MT this quarter">
                        </div>
                        <div class="col-md-6"><label class="form-label" for="contact_name">Contact person</label><input id="contact_name" name="contact_name" value="{{ old('contact_name', auth()->user()->name) }}" class="form-control" maxlength="191"></div>
                        <div class="col-md-6"><label class="form-label" for="contact_phone">Contact phone</label><input id="contact_phone" name="contact_phone" value="{{ old('contact_phone', auth()->user()->phone) }}" class="form-control" maxlength="40"></div>
                        <div class="col-12"><label class="form-label" for="notes">Anything else we should know</label><textarea id="notes" name="notes" rows="3" class="form-control" maxlength="1000">{{ old('notes') }}</textarea></div>
                        <div class="col-12">
                            <label class="form-label" for="files">Documents (optional)</label>
                            <input id="files" type="file" name="files[]" class="form-control" multiple accept=".pdf,.jpg,.jpeg,.png,.xlsx,.xls,.doc,.docx">
                            <div class="form-text">Packing list, invoice, permit… Up to 5 files: PDF, JPG/PNG, Excel or Word, 10 MB each.</div>
                        </div>
                    </div>
                </div>
                <div class="card-footer text-end"><button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i> <span data-kind-label data-booking="Send request" data-quote="Ask for a quotation">{{ $kind === 'quote' ? 'Ask for a quotation' : 'Send request' }}</span></button></div>
            </form>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h2>Your requests</h2></div>
                <div class="list-group list-group-flush">
                    @forelse ($requests as $req)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-2">
                                <strong>{{ $req->loading_point }} &rarr; {{ $req->delivery_point }}</strong>
                                <span class="badge-soft badge-{{ ['new' => 'amber', 'converted' => 'green', 'quoted' => 'green', 'declined' => 'red'][$req->status] ?? 'grey' }}">{{ \App\Models\BookingRequest::STATUSES[$req->status] ?? $req->status }}</span>
                            </div>
                            <div class="text-muted-2" style="font-size: .8rem;">
                                @if ($req->isQuote())<span class="badge-soft badge-blue me-1">Quotation</span>@endif
                                {{ $req->cargo_description }} &middot; sent @shortdate($req->created_at)
                            </div>
                            @if ($req->job)<div style="font-size: .8rem;">Booked as <a href="{{ route('portal.job', $req->job_id) }}" class="table-link num">{{ $req->job->job_no }}</a></div>@endif
                            @if ($req->quotation)
                                <div style="font-size: .8rem;">
                                    Quotation <span class="num">{{ $req->quotation->quotation_no }}</span>
                                    @if (in_array($req->quotation->status, ['sent', 'approved', 'rejected', 'converted'], true))
                                        &middot; <a href="{{ route('portal.quotations') }}" class="table-link">see it</a>
                                    @else
                                        &middot; being prepared
                                    @endif
                                </div>
                            @endif
                            @if ($req->files->isNotEmpty())
                                <div style="font-size: .78rem;">
                                    @foreach ($req->files as $file)
                                        <a data-download href="{{ route('portal.requests.file', $file->id) }}" class="me-2"><i class="bi bi-paperclip"></i>{{ $file->original_name }}</a>
                                    @endforeach
                                </div>
                            @endif
                            @if ($req->status === 'declined' && $req->response_note)<div class="text-danger" style="font-size: .8rem;">{{ $req->response_note }}</div>@endif
                        </div>
                    @empty
                        <div class="list-group-item text-muted-2">You have not sent a request yet.</div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    // Booking or quotation: the quotation asks for the expected volume, and the wording follows the choice.
    document.addEventListener('DOMContentLoaded', () => {
        const sync = () => {
            const kind = document.querySelector('[data-request-kind]:checked')?.value || 'booking';
            document.querySelectorAll('[data-kind-only]').forEach((el) => { el.hidden = el.dataset.kindOnly !== kind; });
            document.querySelectorAll('[data-kind-label]').forEach((el) => { el.textContent = el.dataset[kind]; });
        };
        document.querySelectorAll('[data-request-kind]').forEach((r) => r.addEventListener('change', sync));
        sync();
    });
</script>
@endpush
