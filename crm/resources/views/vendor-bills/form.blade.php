@extends('layouts.app')

@section('title', $bill->exists ? 'Edit vendor bill' : 'Capture vendor bill')

@php
    $val = fn ($f, $d = null) => old($f, $bill->{$f} ?? $d);
    // A date field: the saved value is a date, but after a failed save it comes back as the text that was typed.
    $dateVal = fn ($field) => ($v = $val($field)) instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $bill->exists ? 'Edit vendor bill' : 'Capture a vendor bill' }}</h1>
            <p>TDS withheld and any debit note are deducted to give the payable amount.</p>
        </div>
        <a href="{{ route('vendor-bills.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    <form method="POST"
          action="{{ $bill->exists ? route('vendor-bills.update', $bill) : route('vendor-bills.store') }}"
          enctype="multipart/form-data" novalidate>
        @csrf
        @if ($bill->exists) @method('PUT') @endif

        <div class="row g-3">
            <div class="col-lg-7">
                <div class="form-section">
                    <h6><i class="bi bi-receipt-cutoff"></i> Bill</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="vendor_id">Vendor <span class="text-danger">*</span></label>
                            <select id="vendor_id" name="vendor_id" class="form-select @error('vendor_id') is-invalid @enderror" required>
                                <option value="">Select</option>
                                @foreach ($vendors as $vendor)
                                    <option value="{{ $vendor->id }}" @selected($val('vendor_id') == $vendor->id)>{{ $vendor->name }}</option>
                                @endforeach
                            </select>
                            @error('vendor_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="job_id">Against job</label>
                            <select id="job_id" name="job_id" class="form-select">
                                <option value="">Not job-specific</option>
                                @foreach ($jobs as $job)
                                    <option value="{{ $job->id }}" @selected($val('job_id') == $job->id)>{{ $job->job_no }}</option>
                                @endforeach
                            </select>
                        </div>
                        {{-- Opened from a job: its costs from this vendor not yet on a bill. Ticked ones are linked to this bill. --}}
                        @if (($linkable ?? collect())->isNotEmpty())
                            <input type="hidden" name="back_to_job" value="1">
                            <div class="col-12">
                                <label class="form-label">Costs on this bill</label>
                                <div class="border rounded p-2" style="font-size: .86rem;">
                                    @foreach ($linkable as $cost)
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="expense_ids[]" value="{{ $cost->id }}" id="link-{{ $cost->id }}"
                                                   @checked(in_array($cost->id, old('expense_ids', $linkedIds ?? []), false))>
                                            <label class="form-check-label" for="link-{{ $cost->id }}">
                                                {{ $cost->chargeHead?->name ?? 'Cost' }}{{ $cost->narration_text ? ' · ' . $cost->narration_text : '' }}
                                                · ₹ @money((float) $cost->basic_amount * ((float) $cost->exchange_rate ?: 1)) + GST
                                                <span class="text-muted-2">({{ $cost->status === 'approved' ? 'approved' : 'waiting approval' }})</span>
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="form-text">The amounts below are these costs added up; correct them to match the vendor's bill if they differ.</div>
                            </div>
                        @endif
                        <div class="col-md-4">
                            <label class="form-label" for="bill_no">Bill number <span class="text-danger">*</span></label>
                            <input id="bill_no" type="text" name="bill_no" value="{{ $val('bill_no') }}"
                                   class="form-control @error('bill_no') is-invalid @enderror" required>
                            @error('bill_no') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="bill_date">Bill date <span class="text-danger">*</span></label>
                            <input id="bill_date" type="date" name="bill_date"
                                   value="{{ $dateVal('bill_date') }}"
                                   class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="due_date">Due date</label>
                            <input id="due_date" type="date" name="due_date"
                                   value="{{ $dateVal('due_date') }}" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="attachment">Scanned bill</label>
                            <input id="attachment" type="file" name="attachment" class="form-control"
                                   accept=".pdf,.jpg,.jpeg,.png">
                            <div class="form-text" style="font-size: .74rem;">
                                PDF or image, up to 200 KB. Stored outside the webroot and served only through an authorised download.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="bi bi-percent"></i> Amounts</h6>
                    <div class="row g-3">
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="basic_amount">Basic <span class="text-danger">*</span></label>
                            <input id="basic_amount" type="number" step="0.01" min="0" name="basic_amount"
                                   value="{{ $val('basic_amount', 0) }}" class="form-control text-end" required data-calc>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="cgst_amount">CGST</label>
                            <input id="cgst_amount" type="number" step="0.01" min="0" name="cgst_amount"
                                   value="{{ $val('cgst_amount', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="sgst_amount">SGST</label>
                            <input id="sgst_amount" type="number" step="0.01" min="0" name="sgst_amount"
                                   value="{{ $val('sgst_amount', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="igst_amount">IGST</label>
                            <input id="igst_amount" type="number" step="0.01" min="0" name="igst_amount"
                                   value="{{ $val('igst_amount', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="tds_amount">TDS withheld</label>
                            <input id="tds_amount" type="number" step="0.01" min="0" name="tds_amount"
                                   value="{{ $val('tds_amount', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="debit_note_amount">Debit note</label>
                            <input id="debit_note_amount" type="number" step="0.01" min="0" name="debit_note_amount"
                                   value="{{ $val('debit_note_amount', 0) }}" class="form-control text-end" data-calc>
                        </div>
                        <div class="col-6 col-md-4">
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
                        <div class="col-6 col-md-4">
                            <label class="form-label" for="exchange_rate">Exchange rate <span class="text-danger">*</span></label>
                            <input id="exchange_rate" type="number" step="0.000001" name="exchange_rate"
                                   value="{{ $val('exchange_rate', 1) }}" class="form-control text-end" required>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="form-section">
                    <h6><i class="bi bi-calculator"></i> What will be paid</h6>
                    <table class="table mb-0">
                        <tbody>
                            <tr><td class="text-muted-2">Basic</td><td class="text-end num" id="s-basic">0.00</td></tr>
                            <tr><td class="text-muted-2">Tax</td><td class="text-end num" id="s-tax">0.00</td></tr>
                            <tr><td class="text-muted-2">Bill total</td><td class="text-end num fw-650" id="s-total">0.00</td></tr>
                            <tr><td class="text-muted-2">Less TDS</td><td class="text-end num" id="s-tds">0.00</td></tr>
                            <tr><td class="text-muted-2">Less debit note</td><td class="text-end num" id="s-dn">0.00</td></tr>
                            <tr>
                                <td class="text-muted-2 fw-650">Payable</td>
                                <td class="text-end num fw-650" id="s-payable" style="font-size: 1.05rem;">0.00</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 justify-content-end mt-3">
            <a href="{{ route('vendor-bills.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i> {{ $bill->exists ? 'Save changes' : 'Capture bill' }}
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
            const basic = num('basic_amount');
            const tax = num('cgst_amount') + num('sgst_amount') + num('igst_amount');
            const tds = num('tds_amount');
            const dn = num('debit_note_amount');
            const total = basic + tax;

            document.getElementById('s-basic').textContent = money(basic);
            document.getElementById('s-tax').textContent = money(tax);
            document.getElementById('s-total').textContent = money(total);
            document.getElementById('s-tds').textContent = money(tds);
            document.getElementById('s-dn').textContent = money(dn);
            document.getElementById('s-payable').textContent = money(total - tds - dn);
        }

        document.querySelectorAll('[data-calc]').forEach((el) => el.addEventListener('input', recalc));
        recalc();
    })();
</script>
@endpush
