{{-- One edit window per charge of the quotation, and one to add a charge. The truck type is offered on road quotations only. --}}
@php
    $liveJobs = $quotation->jobs->where('status', '!=', 'cancelled');
    $windows = $quotation->lines->map(fn ($line) => ['key' => $line->id, 'line' => $line, 'action' => route('quotation-lines.update', [$quotation, $line]), 'title' => 'Edit charge', 'save' => 'Save charge']);
    $windows->push(['key' => 'add', 'line' => new \App\Models\QuotationLine(['basis' => $quotation->operation_type === 'road' ? 'per_vehicle' : 'lumpsum', 'quantity' => 1]),
        'action' => route('quotation-lines.store', $quotation), 'title' => 'Add charge', 'save' => 'Add charge']);
@endphp
@foreach ($windows as $w)
    @php $line = $w['line']; $key = $w['key']; @endphp
    <div class="modal fade" id="line-{{ $key === 'add' ? 'add' : 'edit-' . $key }}" tabindex="-1" aria-labelledby="line-title-{{ $key }}" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ $w['action'] }}" class="modal-content">
                @csrf
                @if ($line->exists) @method('PUT') @endif
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="line-title-{{ $key }}">{{ $w['title'] }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if ($liveJobs->isNotEmpty())
                        <div class="alert alert-info py-2" style="font-size: .84rem;">
                            Saving updates job {{ $liveJobs->pluck('job_no')->join(', ') }} straight away.
                        </div>
                    @endif
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="ql-head-{{ $key }}">Charge head</label>
                            <select id="ql-head-{{ $key }}" name="charge_head_id" class="form-select">
                                <option value="">None</option>
                                @foreach ($chargeHeads as $head)
                                    <option value="{{ $head->id }}" @selected($line->charge_head_id === $head->id)>{{ $head->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="ql-desc-{{ $key }}">Description</label>
                            <input id="ql-desc-{{ $key }}" name="description" class="form-control" maxlength="191" value="{{ $line->description }}" @unless ($line->exists) placeholder="The charge head's name when left blank" @endunless>
                        </div>
                        @if ($quotation->operation_type === 'road')
                            <div class="col-12">
                                <label class="form-label" for="ql-type-{{ $key }}">Truck type</label>
                                <select id="ql-type-{{ $key }}" name="vehicle_type_id" class="form-select">
                                    <option value="">Any truck</option>
                                    @foreach ($vehicleTypes as $type)
                                        <option value="{{ $type->id }}" @selected($line->vehicle_type_id === $type->id)>{{ $type->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="col-md-4">
                            <label class="form-label" for="ql-basis-{{ $key }}">Basis</label>
                            <select id="ql-basis-{{ $key }}" name="basis" class="form-select" required>
                                @foreach (\App\Services\Quotations\QuotationLineEditor::BASES as $value => $label)
                                    <option value="{{ $value }}" @selected($line->basis === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="ql-qty-{{ $key }}">Quantity</label>
                            <input id="ql-qty-{{ $key }}" type="number" step="0.01" min="0.01" name="quantity" class="form-control" required value="{{ rtrim(rtrim(number_format((float) $line->quantity, 2, '.', ''), '0'), '.') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="ql-rate-{{ $key }}">Rate ({{ $quotation->currency?->code }})</label>
                            <input id="ql-rate-{{ $key }}" type="number" step="0.01" min="0" name="rate" class="form-control" required value="{{ $line->exists ? number_format((float) $line->rate, 2, '.', '') : '' }}">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">{{ $w['save'] }}</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
