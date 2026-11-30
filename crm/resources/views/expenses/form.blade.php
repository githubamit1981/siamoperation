@extends('layouts.app')

@section('title', $expense->exists ? 'Edit expense' : 'Book expense')

@php
    $val = fn ($field, $default = null) => old($field, $expense->{$field} ?? $default);
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $expense->exists ? 'Edit expense' : 'Book an expense' }}</h1>
            <p>On job {{ $job?->job_no }} for {{ $job?->customer?->name }}.</p>
        </div>
        <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to job
        </a>
    </div>

    <form method="POST"
          action="{{ $expense->exists ? route('expenses.update', $expense) : route('expenses.store', $job) }}"
          enctype="multipart/form-data" novalidate>
        @csrf
        @if ($expense->exists) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="form-section">
                    <h6><i class="bi bi-tags"></i> What is being booked</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="charge_head_id">Charge head <span class="text-danger">*</span></label>
                            <div class="quick-add-row">
                                <select id="charge_head_id" name="charge_head_id"
                                        class="form-select @error('charge_head_id') is-invalid @enderror" required>
                                    <option value="">Select</option>
                                    @foreach ($chargeHeads as $head)
                                        <option value="{{ $head->id }}" data-basis="{{ $head->default_basis }}"
                                                @selected($val('charge_head_id') == $head->id)>{{ $head->name }}</option>
                                    @endforeach
                                </select>
                                @can('masters_finance.create')
                                    <button type="button" class="btn btn-outline-primary" data-quick-add="charge-head" data-target="charge_head_id" title="Add a new charge head" aria-label="Add a new charge head"><i class="bi bi-plus-lg"></i></button>
                                @endcan
                            </div>
                            @error('charge_head_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="vendor_id">Vendor</label>
                            <select id="vendor_id" name="vendor_id" class="form-select">
                                <option value="">Select</option>
                                @foreach ($vendors as $vendor)
                                    <option value="{{ $vendor->id }}" @selected($val('vendor_id') == $vendor->id)>{{ $vendor->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="job_vehicle_id">Vehicle</label>
                            <select id="job_vehicle_id" name="job_vehicle_id" class="form-select">
                                <option value="">Whole job</option>
                                @foreach ($job?->vehicles ?? [] as $vehicle)
                                    <option value="{{ $vehicle->id }}" @selected($val('job_vehicle_id') == $vehicle->id)>
                                        {{ $vehicle->vehicle_no }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="narration_text">Narration</label>
                            <input id="narration_text" type="text" name="narration_text"
                                   value="{{ $val('narration_text') }}" class="form-control" list="narration-list">
                            <datalist id="narration-list">
                                @foreach ($narrations as $narration)
                                    <option value="{{ $narration->text }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-calculator"></i> Amount</h6>
                    <div class="row g-3">
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="basis">Basis <span class="text-danger">*</span></label>
                            <select id="basis" name="basis" class="form-select" required>
                                @foreach (['per_vehicle' => 'Per vehicle', 'per_mt' => 'Per MT', 'per_package' => 'Per package', 'lumpsum' => 'Lump sum'] as $value => $label)
                                    <option value="{{ $value }}" @selected($val('basis') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="quantity">Quantity <span class="text-danger">*</span></label>
                            <input id="quantity" type="number" step="0.01" min="0" name="quantity"
                                   value="{{ $val('quantity', 1) }}" class="form-control text-end" required data-calc>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="rate">Rate <span class="text-danger">*</span></label>
                            <input id="rate" type="number" step="0.01" min="0" name="rate"
                                   value="{{ $val('rate', 0) }}" class="form-control text-end" required data-calc>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label">Basic</label>
                            <input type="text" class="form-control text-end num" id="basic-preview" readonly value="0.00">
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="form-label" for="currency_id">Currency</label>
                            <select id="currency_id" name="currency_id" class="form-select">
                                @foreach ($currencies as $currency)
                                    <option value="{{ $currency->id }}"
                                            @selected($val('currency_id', $currencies->firstWhere('code', 'INR')?->id) == $currency->id)>
                                        {{ $currency->code }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="exchange_rate">Exchange rate <span class="text-danger">*</span></label>
                            <input id="exchange_rate" type="number" step="0.000001" name="exchange_rate"
                                   value="{{ $val('exchange_rate', 1) }}" class="form-control text-end" required>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="form-section">
                    <h6><i class="bi bi-percent"></i> Tax</h6>
                    <div class="row g-3">
                        <div class="col-4">
                            <label class="form-label" for="cgst_percent">CGST %</label>
                            <input id="cgst_percent" type="number" step="0.001" min="0" max="100" name="cgst_percent"
                                   value="{{ $val('cgst_percent', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-4">
                            <label class="form-label" for="sgst_percent">SGST %</label>
                            <input id="sgst_percent" type="number" step="0.001" min="0" max="100" name="sgst_percent"
                                   value="{{ $val('sgst_percent', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-4">
                            <label class="form-label" for="igst_percent">IGST %</label>
                            <input id="igst_percent" type="number" step="0.001" min="0" max="100" name="igst_percent"
                                   value="{{ $val('igst_percent', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_rcm" value="1"
                                       id="is_rcm" @checked($val('is_rcm'))>
                                <label class="form-check-label" for="is_rcm">Reverse charge applies</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="is_provisional" value="1"
                                       id="is_provisional" @checked($val('is_provisional'))>
                                <label class="form-check-label" for="is_provisional">
                                    Provisional estimate, to be replaced by the actual bill
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-receipt"></i> Line total</h6>
                    <table class="table mb-0">
                        <tbody>
                            <tr><td class="text-muted-2">Basic</td><td class="text-end num" id="sum-basic">0.00</td></tr>
                            <tr><td class="text-muted-2">Tax</td><td class="text-end num" id="sum-tax">0.00</td></tr>
                            <tr>
                                <td class="text-muted-2 fw-650">Total</td>
                                <td class="text-end num fw-650" id="sum-total">0.00</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                {{-- The bill or receipt behind the cost: a PDF or a photo, kept with the expense. --}}
                <div class="form-section">
                    <h6><i class="bi bi-paperclip"></i> Bill scans</h6>
                    @if ($expense->exists && $expense->attachments->isNotEmpty())
                        <ul class="list-unstyled mb-2" style="font-size: .86rem;">
                            @foreach ($expense->attachments as $file)
                                <li><a data-download href="{{ route('expense-attachments.open', $file) }}" target="_blank" rel="noopener" class="table-link"><i class="bi bi-file-earmark me-1" aria-hidden="true"></i>{{ $file->original_name }}</a></li>
                            @endforeach
                        </ul>
                    @endif
                    <label class="form-label" for="attachments">Attach the bill or receipt</label>
                    <input id="attachments" type="file" name="attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png"
                           class="form-control @error('attachments.*') is-invalid @enderror">
                    @error('attachments.*') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <div class="form-text">PDF or photo, up to {{ \App\Models\ExpenseAttachment::MAX_KB / 1024 }} MB each, up to 5 files.</div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> {{ $expense->exists ? 'Save changes' : 'Book expense' }}
            </button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    (function () {
        const money = (n) => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const num = (id) => parseFloat(document.getElementById(id).value) || 0;

        function recalc() {
            const basic = num('quantity') * num('rate');
            const tax = basic * (num('cgst_percent') + num('sgst_percent') + num('igst_percent')) / 100;

            document.getElementById('basic-preview').value = money(basic);
            document.getElementById('sum-basic').textContent = money(basic);
            document.getElementById('sum-tax').textContent = money(tax);
            document.getElementById('sum-total').textContent = money(basic + tax);
        }

        document.querySelectorAll('[data-calc]').forEach((el) => el.addEventListener('input', recalc));

        // Picking a charge head sets its usual basis.
        document.getElementById('charge_head_id').addEventListener('change', (e) => {
            const basis = e.target.selectedOptions[0]?.dataset.basis;
            if (basis) document.getElementById('basis').value = basis;
        });

        recalc();
    })();
</script>
    @include('jobs._quick-add', ['quickOnly' => ['charge-head']])
@endpush
