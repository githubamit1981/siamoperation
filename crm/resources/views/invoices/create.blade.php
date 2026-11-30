@extends('layouts.app')

@section('title', 'Raise invoice')

@section('content')
    <div class="page-head">
        <div>
            <h1>Raise an invoice</h1>
            <p>From job {{ $job->job_no }} for {{ $job->customer?->name }}.</p>
        </div>
        <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back to job
        </a>
    </div>

    {{-- SOP Part 3 gate --}}
    <div class="card mb-3">
        <div class="card-header">
            <h2>Documents required before billing</h2>
            <span class="badge-soft badge-{{ $gate['passed'] ? 'green' : 'red' }}">
                {{ $gate['passed'] ? 'All received' : count($gate['missing']) . ' outstanding' }}
            </span>
        </div>
        <div class="card-body">
            <div class="row g-2">
                @foreach ($gate['received'] as $type)
                    <div class="col-md-6 d-flex align-items-center gap-2">
                        <i class="bi bi-check-circle-fill text-success"></i>
                        <span style="font-size: .86rem;">{{ $type->name }}</span>
                    </div>
                @endforeach
                @foreach ($gate['missing'] as $type)
                    <div class="col-md-6 d-flex align-items-center gap-2">
                        <i class="bi bi-x-circle-fill text-danger"></i>
                        <span style="font-size: .86rem;">{{ $type->name }}</span>
                        @can('documents.edit')
                            <form method="POST" action="{{ route('documents.received', [$job, $type]) }}" class="ms-auto">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Mark received</button>
                            </form>
                        @endcan
                    </div>
                @endforeach
            </div>

            @unless ($gate['passed'])
                <div class="alert alert-warning mt-3 mb-0 d-flex gap-2 align-items-start">
                    <i class="bi bi-exclamation-triangle mt-1"></i>
                    <div>
                        Billing is blocked until every original above is in hand. A user with finalise rights
                        can override this, with a reason recorded on the invoice.
                    </div>
                </div>
            @endunless
        </div>
    </div>

    @if (! $job->costSheet)
        {{-- An invoice's lines come from the cost sheet's sale side, so a job needs one before it can be billed. --}}
        <div class="alert alert-danger d-flex gap-2 align-items-center flex-wrap">
            <i class="bi bi-exclamation-octagon"></i>
            <div class="flex-grow-1">
                This job has no cost sheet, so there is nothing to invoice. The invoice lines are taken from the cost sheet's
                sale side (the quotation rates, trucks and detention).
                @cannot('cost_sheets.create')
                    Ask someone who can build cost sheets to build it first.
                @endcannot
            </div>
            @can('cost_sheets.create')
                <form method="POST" action="{{ route('cost-sheets.build', $job) }}">
                    @csrf
                    <input type="hidden" name="then" value="invoice">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                        <i class="bi bi-calculator me-1"></i> Build cost sheet now
                    </button>
                </form>
            @endcan
        </div>
    @else
        @php $loss = app(\App\Services\Billing\LossApproval::class)->state($job); @endphp
        @include('invoices._loss-approval', ['loss' => $loss])

        @php
            $sellLines = $job->costSheet->lines->where('sale_amount', '>', 0)->values();
            $firstOpen = $categories->first(fn ($c) => $sellLines->contains(fn ($l) => $lineCategory[$l->id] === $c->id && ! isset($billedOn[$l->id])));
            $chosen = (int) old('invoice_category_id', $firstOpen?->id ?? $categories->first()?->id);
            $gtaDefault = old('gta_option', ($job->billingToCustomer ?? $job->customer)?->default_gta_option ?: 'rcm5');
            $processHelp = ['slcf' => 'GST at each charge\'s SAC rate: CGST + SGST in the same state, IGST outside.', 'gta' => 'Goods transport agency: choose reverse charge or forward charge below.',
                'exempt' => 'No GST. Only when the goods are exempt: you confirm it below.', 'none' => 'Outside GST: amounts paid on the customer\'s behalf, recovered at cost. No SAC, no tax.'];
        @endphp
        @if ($sellLines->isNotEmpty() && $sellLines->every(fn ($l) => isset($billedOn[$l->id])))
            {{-- Nothing left to bill: say so before the user fills the form in. --}}
            <div class="alert alert-info d-flex gap-2 align-items-start">
                <i class="bi bi-info-circle mt-1"></i>
                <div>
                    <strong>Everything on this job is already billed</strong> ({{ collect($billedOn)->unique()->implode(', ') }}).
                    To bill more, add the charge to the cost sheet first, or raise a debit note on the invoice. A proforma can still be made from billed charges.
                </div>
            </div>
        @endif
        <form method="POST" action="{{ route('invoices.store', $job) }}" novalidate data-invoice-form>
            @csrf

            {{-- 1. The bill type decides the charges, the GST, the number series and the printed title. --}}
            <div class="form-section">
                <h6><i class="bi bi-files"></i> Bill type <span class="text-danger">*</span></h6>
                <div class="row g-2">
                    @foreach ($categories as $category)
                        @php $open = $sellLines->filter(fn ($l) => $lineCategory[$l->id] === $category->id && ! isset($billedOn[$l->id])); @endphp
                        <div class="col-md-6 col-xl-3">
                            <label class="card h-100 p-2 bill-type" style="cursor: pointer;">
                                <span class="d-flex gap-2 align-items-start">
                                    <input class="form-check-input mt-1" type="radio" name="invoice_category_id" value="{{ $category->id }}"
                                           data-process="{{ $category->gst_process }}" data-declaration="{{ $category->declaration }}" @checked($chosen === $category->id) required>
                                    <span>
                                        <span class="fw-650 d-block">{{ $category->name }}</span>
                                        <span class="text-muted-2 d-block" style="font-size: .76rem;">{{ $category->prefix }}{{ $job->financialYear?->short_label ?? 'FY' }}/… · {{ $processHelp[$category->gst_process] ?? '' }}</span>
                                        <span class="badge-soft badge-{{ $open->isNotEmpty() ? 'blue' : 'grey' }} mt-1">{{ $open->count() }} {{ \Illuminate\Support\Str::plural('charge', $open->count()) }} to bill · ₹ @money($open->sum('sale_amount'))</span>
                                    </span>
                                </span>
                            </label>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="form-section">
                        <h6><i class="bi bi-file-earmark-ruled"></i> Invoice</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="customer_id">Bill to</label>
                                <select id="customer_id" name="customer_id" class="form-select">
                                    @foreach ($customers as $customer)
                                        <option value="{{ $customer->id }}"
                                                @selected(old('customer_id', $job->billing_to_customer_id ?? $job->customer_id) == $customer->id)>
                                            {{ $customer->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="invoice_date">Invoice date <span class="text-danger">*</span></label>
                                <input id="invoice_date" type="date" name="invoice_date"
                                       value="{{ old('invoice_date', now()->toDateString()) }}" class="form-control" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label" for="type">Type</label>
                                <select id="type" name="type" class="form-select" required>
                                    {{-- Held back while a loss-making job waits for Admin approval; a proforma can still be made. --}}
                                    <option value="tax" @selected(old('type', request('type')) === 'tax') @disabled($loss['blocked'])>Tax invoice{{ $loss['blocked'] ? ' (needs Admin approval)' : '' }}</option>
                                    <option value="proforma" @selected(old('type', request('type')) === 'proforma' || $loss['blocked'])>Proforma</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h6><i class="bi bi-percent"></i> GST</h6>

                        {{-- GTA: the transport bill's tax, chosen per bill (the customer's usual choice comes first). --}}
                        <div data-for-process="gta">
                            @foreach (\App\Models\InvoiceCategory::GTA_OPTIONS as $value => $label)
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="gta_option" value="{{ $value }}" id="gta_{{ $value }}" @checked($gtaDefault === $value)>
                                    <label class="form-check-label" for="gta_{{ $value }}">{{ $label }}</label>
                                </div>
                            @endforeach
                            <div class="form-text" style="font-size: .76rem;">Reverse charge: the tax is shown on the bill but not added to the total, and the bill says "RCM charges payable by the customer only".</div>
                        </div>

                        {{-- Exempt: any product can be, so the user says so on every bill; nothing is decided from the cargo. --}}
                        <div data-for-process="exempt">
                            <div class="alert alert-warning py-2 mb-2" style="font-size: .84rem;">
                                Cargo on this job: <strong>{{ $job->cargo?->name ?? $job->item_details ?? 'not recorded' }}</strong>. Use this bill only when these goods are exempt from GST.
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="exemption_confirmed" value="1" id="exemption_confirmed" @checked(old('exemption_confirmed'))>
                                <label class="form-check-label fw-650" for="exemption_confirmed">The goods on this bill are exempt from GST</label>
                            </div>
                            <label class="form-label" for="exemption_text">Declaration printed on the bill</label>
                            <textarea id="exemption_text" name="exemption_text" rows="3" class="form-control" maxlength="1000" data-declaration-box>{{ old('exemption_text') }}</textarea>
                            <div class="form-text" style="font-size: .76rem;">Your name is recorded on the bill as the person who confirmed the exemption.</div>
                        </div>

                        <div data-for-process="none" class="text-muted-2" style="font-size: .84rem;">
                            No GST on a reimbursement bill: no SAC, no tax table, and it is not sent for an e-invoice.
                        </div>

                        <div data-for-process="slcf">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="is_export" value="1"
                                   id="is_export" @checked(old('is_export')) data-export>
                            <label class="form-check-label" for="is_export">
                                Export of service &mdash; the recipient is outside India
                            </label>
                        </div>
                        <div data-export-options style="display: none;">
                            <div class="form-check mb-2 ms-4">
                                <input class="form-check-input" type="checkbox" name="is_lut" value="1"
                                       id="is_lut" @checked(old('is_lut', true))>
                                <label class="form-check-label" for="is_lut">
                                    LUT on file &mdash; zero-rated, no tax charged
                                </label>
                            </div>
                            <div class="form-check ms-4">
                                <input class="form-check-input" type="checkbox" name="export_with_payment" value="1"
                                       id="export_with_payment" @checked(old('export_with_payment'))>
                                <label class="form-check-label" for="export_with_payment">
                                    Instead, export on payment of IGST and claim a refund
                                </label>
                            </div>
                        </div>
                        <div class="form-text mt-2" style="font-size: .76rem;">
                            For a domestic supply the split follows place of supply: same state as the billing
                            entity gives CGST + SGST, a different state gives IGST.
                        </div>
                        </div>{{-- slcf --}}
                    </div>

                    {{-- Ship to and the header details printed on the bill, filled from the job. --}}
                    <div class="form-section">
                        <h6><i class="bi bi-card-heading"></i> Ship to and bill details</h6>
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label" for="consignee_id">Consignee (ship to)</label>
                                <select id="consignee_id" name="consignee_id" class="form-select">
                                    <option value="">Same as the buyer</option>
                                    @foreach ($consignees as $consignee)
                                        <option value="{{ $consignee->id }}" @selected(old('consignee_id', $job->consignee_id) == $consignee->id)>{{ $consignee->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @foreach (\App\Models\Invoice::HEADER_FIELDS as $field => $label)
                                <div class="{{ $field === 'terms_of_delivery' ? 'col-12' : 'col-md-6' }}">
                                    <label class="form-label" for="h_{{ $field }}">{{ $label }}</label>
                                    @if ($field === 'terms_of_delivery')
                                        <textarea id="h_{{ $field }}" name="{{ $field }}" rows="3" class="form-control" maxlength="500">{{ old($field, $headerDefaults[$field] ?? '') }}</textarea>
                                    @else
                                        <input id="h_{{ $field }}" name="{{ $field }}" type="{{ str_ends_with($field, '_date') ? 'date' : 'text' }}" class="form-control" value="{{ old($field, $headerDefaults[$field] ?? '') }}">
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    @unless ($gate['passed'])
                        @can('invoices.finalise')
                            <div class="form-section" style="border-color: var(--siam-red);">
                                <h6 style="color: var(--siam-red);"><i class="bi bi-shield-exclamation"></i> Override the document gate</h6>
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" name="override_gate" value="1" id="override_gate">
                                    <label class="form-check-label" for="override_gate">
                                        Bill this job without the required originals
                                    </label>
                                </div>
                                <label class="form-label" for="override_reason">Reason</label>
                                <textarea id="override_reason" name="override_reason" rows="2" class="form-control"
                                          placeholder="Why is this being billed early?">{{ old('override_reason') }}</textarea>
                            </div>
                        @endcan
                    @endunless
                </div>

                <div class="col-lg-5">
                    {{-- The job's sell, line by line: the bill type ticks its own charges; a charge already on a bill cannot be billed again. --}}
                    <div class="card">
                        <div class="card-header">
                            <h2>Charges to bill</h2>
                            <span class="badge-soft badge-grey">Basic ₹ <span data-basic-total>0.00</span></span>
                        </div>
                        <div class="table-wrap">
                            <table class="table mb-0">
                                <thead>
                                    <tr><th style="width: 28px;"></th><th>Charge</th><th class="text-end">Amount</th></tr>
                                </thead>
                                <tbody>
                                    @forelse ($sellLines as $line)
                                        @php $billed = $billedOn[$line->id] ?? null; @endphp
                                        <tr data-line data-category="{{ $lineCategory[$line->id] }}" data-amount="{{ (float) $line->sale_amount }}" @if ($billed) data-billed @endif>
                                            <td>
                                                <input class="form-check-input" type="checkbox" name="line_ids[]" value="{{ $line->id }}" id="line_{{ $line->id }}"
                                                       aria-label="Bill {{ $line->description }}" @checked(in_array($line->id, old('line_ids', []))) @disabled($billed && old('type', request('type')) !== 'proforma')>
                                            </td>
                                            <td>
                                                <label for="line_{{ $line->id }}" class="fw-650 d-block">{{ $line->chargeHead?->name ?? $line->description }}</label>
                                                <div class="text-muted-2" style="font-size: .72rem;">
                                                    {{ $line->chargeHead?->invoiceCategory?->name ?? \App\Models\InvoiceCategory::forHead($line->chargeHead)?->name }}
                                                    @if ($line->chargeHead?->hsnSacCode) · SAC {{ $line->chargeHead->hsnSacCode->code }} @endif
                                                    @if ((float) $line->quantity > 0 && (float) $line->sale_rate > 0) · {{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }} × ₹ @money($line->sale_rate) @endif
                                                </div>
                                                @if ($billed)
                                                    <span class="badge-soft badge-green mt-1">Billed on {{ $billed }}</span>
                                                @else
                                                    <div data-other-type class="text-wait d-none" style="font-size: .72rem;"><i class="bi bi-exclamation-triangle me-1"></i>Usually on another bill type</div>
                                                    <details class="mt-1" data-details-box>
                                                        <summary class="text-muted-2" style="font-size: .76rem;">Details under this charge</summary>
                                                        <textarea name="line_details[{{ $line->id }}]" rows="3" class="form-control form-control-sm mt-1" maxlength="2000"
                                                                  placeholder="e.g. Rs 13000.00 X 10 UNITS">{{ old('line_details.' . $line->id, ((float) $line->quantity > 1 && (float) $line->sale_rate > 0) ? 'Rs ' . number_format((float) $line->sale_rate, 2, '.', '') . ' X ' . rtrim(rtrim(number_format((float) $line->quantity, 2, '.', ''), '0'), '.') . ' UNITS' : '') }}</textarea>
                                                        @if ($unitList)
                                                            <button type="button" class="btn btn-sm btn-link px-0" data-add-units>Add the {{ $job->operation_type === 'road' ? 'vehicle' : 'container' }} list</button>
                                                        @endif
                                                    </details>
                                                @endif
                                            </td>
                                            <td class="text-end num fw-650">@money($line->sale_amount)</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="text-center text-muted-2 py-3">No revenue lines.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="card-body pt-3">
                            <div class="text-muted-2" style="font-size: .78rem;">
                                The bill type ticks its own charges; you can change the ticks. Tax is worked out when the draft is prepared.
                                Nothing is numbered until you issue it.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 justify-content-end mt-3">
                <a href="{{ route('jobs.show', $job) }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-file-earmark-plus me-1"></i> Prepare draft invoice
                </button>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
<script>
    (function () {
        const exportBox = document.querySelector('[data-export]');
        const options = document.querySelector('[data-export-options]');

        function sync() {
            options.style.display = exportBox.checked ? '' : 'none';
        }

        exportBox.addEventListener('change', sync);
        sync();

        // The two export routes are mutually exclusive.
        const lut = document.getElementById('is_lut');
        const withPayment = document.getElementById('export_with_payment');

        lut.addEventListener('change', () => { if (lut.checked) withPayment.checked = false; });
        withPayment.addEventListener('change', () => { if (withPayment.checked) lut.checked = false; });

        // The bill type: show its GST options, tick its own charges (not those already billed), and keep the total.
        const form = document.querySelector('[data-invoice-form]');
        const rows = [...form.querySelectorAll('[data-line]')];
        const totalEl = form.querySelector('[data-basic-total]');
        const declaration = form.querySelector('[data-declaration-box]');
        const units = @json($unitList);
        const keepTicks = {{ old('line_ids') ? 'true' : 'false' }};

        function total() {
            const sum = rows.filter((r) => r.querySelector('input[type=checkbox]').checked).reduce((s, r) => s + parseFloat(r.dataset.amount), 0);
            totalEl.textContent = sum.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function chooseType(radio, tick) {
            const process = radio.dataset.process;
            form.querySelectorAll('[data-for-process]').forEach((box) => { box.style.display = box.dataset.forProcess === process ? '' : 'none'; });
            if (process === 'exempt' && declaration && ! declaration.value.trim()) declaration.value = radio.dataset.declaration || '';
            rows.forEach((row) => {
                const box = row.querySelector('input[type=checkbox]');
                const own = row.dataset.category === radio.value;
                if (tick && ! row.hasAttribute('data-billed')) box.checked = own;
                row.querySelector('[data-other-type]')?.classList.toggle('d-none', own || ! box.checked);
            });
            total();
        }

        form.querySelectorAll('input[name=invoice_category_id]').forEach((radio) => {
            radio.addEventListener('change', () => chooseType(radio, true));
            if (radio.checked) chooseType(radio, ! keepTicks);
        });
        rows.forEach((row) => row.querySelector('input[type=checkbox]').addEventListener('change', () => {
            const radio = form.querySelector('input[name=invoice_category_id]:checked');
            if (radio) chooseType(radio, false); else total();
        }));

        // A proforma is only a request, so it may include charges already on a bill; a tax invoice may not.
        const typeSelect = form.querySelector('#type');
        function syncBilled() {
            const proforma = typeSelect.value === 'proforma';
            rows.filter((r) => r.hasAttribute('data-billed')).forEach((r) => {
                const box = r.querySelector('input[type=checkbox]');
                box.disabled = ! proforma;
                if (! proforma) box.checked = false;
            });
            total();
        }
        typeSelect.addEventListener('change', syncBilled);
        syncBilled();

        // Nothing ticked: say so here rather than after the page reloads.
        form.addEventListener('submit', (e) => {
            if (! rows.some((r) => r.querySelector('input[type=checkbox]').checked)) {
                e.preventDefault();
                alert(rows.every((r) => r.hasAttribute('data-billed'))
                    ? 'Everything on this job is already billed. Choose Proforma to make a proforma, or add the charge to the cost sheet first.'
                    : 'Tick at least one charge to bill.');
            }
        });

        // The container (or vehicle) list goes under a charge, as on the printed bill.
        form.querySelectorAll('[data-add-units]').forEach((btn) => btn.addEventListener('click', () => {
            const area = btn.closest('[data-details-box]').querySelector('textarea');
            area.value = (area.value.trim() ? area.value.trim() + '\n' : '') + units;
        }));
    })();
</script>
@endpush
