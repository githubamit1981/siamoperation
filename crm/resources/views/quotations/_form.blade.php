@php
    $val = fn ($field, $default = null) => old($field, $quotation->{$field} ?? $default);
    // A date field: the saved value is a date, but after a failed save it comes back as the text that was typed.
    $dateVal = fn ($field) => ($v = $val($field)) instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
    $existingLines = old('lines') ?? $quotation->lines->map(fn ($l) => [
        'charge_head_id' => $l->charge_head_id,
        'vehicle_type_id' => $l->vehicle_type_id,
        'description' => $l->description,
        'basis' => $l->basis,
        'quantity' => (float) $l->quantity,
        'rate' => (float) $l->rate,
    ])->all();

    if (empty($existingLines)) {
        $existingLines = [['charge_head_id' => '', 'vehicle_type_id' => '', 'description' => '', 'basis' => 'per_vehicle', 'quantity' => 1, 'rate' => 0]];
    }
@endphp

<div class="row g-3">
    <div class="col-lg-8">
        <div class="form-section">
            <h6><i class="bi bi-file-earmark-text"></i> Quotation</h6>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label" for="direction">Quoting <span class="text-danger">*</span></label>
                    <select id="direction" name="direction" class="form-select" required data-direction>
                        <option value="sale" @selected($val('direction') === 'sale')>For Sale</option>
                        <option value="purchase" @selected($val('direction') === 'purchase')>For Enquiry</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="quotation_date">Date <span class="text-danger">*</span></label>
                    <input id="quotation_date" type="date" name="quotation_date"
                           value="{{ $dateVal('quotation_date') }}"
                           class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="valid_until">Valid until</label>
                    <input id="valid_until" type="date" name="valid_until"
                           value="{{ $dateVal('valid_until') }}" class="form-control">
                </div>

                <div class="col-md-6" data-party="sale">
                    <label class="form-label" for="customer_id">Customer <span class="text-danger">*</span></label>
                    <div class="quick-add-row">
                        <select id="customer_id" name="customer_id" class="form-select @error('customer_id') is-invalid @enderror" data-quick-label="name">
                            <option value="">Select a customer</option>
                            @foreach ($customers as $customer)
                                <option value="{{ $customer->id }}" @selected($val('customer_id') == $customer->id)>{{ $customer->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="customer" data-target="customer_id" title="Add a new customer" aria-label="Add a new customer"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                    @error('customer_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-6" data-party="purchase">
                    <label class="form-label" for="vendor_id">Transporter <span class="text-danger">*</span></label>
                    <div class="quick-add-row">
                        <select id="vendor_id" name="vendor_id" class="form-select @error('vendor_id') is-invalid @enderror">
                            <option value="">Select a transporter</option>
                            @foreach ($vendors as $vendor)
                                <option value="{{ $vendor->id }}" @selected($val('vendor_id') == $vendor->id)>{{ $vendor->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_parties.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="transporter" data-target="vendor_id" title="Add a new transporter" aria-label="Add a new transporter"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                    @error('vendor_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="billing_entity_id">Booking account <span class="text-danger">*</span></label>
                    <select id="billing_entity_id" name="billing_entity_id" class="form-select" required>
                        @foreach ($entities as $entity)
                            <option value="{{ $entity->id }}" @selected($val('billing_entity_id') == $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="financial_year_id">Financial year <span class="text-danger">*</span></label>
                    <select id="financial_year_id" name="financial_year_id" class="form-select" required>
                        @foreach ($financialYears as $fy)
                            <option value="{{ $fy->id }}" @selected($val('financial_year_id', $financialYears->firstWhere('is_current', true)?->id) == $fy->id)>
                                {{ $fy->label }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="operation_type">Mode <span class="text-danger">*</span></label>
                    <select id="operation_type" name="operation_type" class="form-select" required>
                        @foreach ($modes as $value => $label)
                            <option value="{{ $value }}" @selected($val('operation_type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="shipment_type">Type <span class="text-danger">*</span></label>
                    <select id="shipment_type" name="shipment_type" class="form-select" required>
                        <option value="export" @selected($val('shipment_type') === 'export')>Export</option>
                        <option value="import" @selected($val('shipment_type') === 'import')>Import</option>
                        <option value="domestic" @selected($val('shipment_type') === 'domestic')>Domestic (within India)</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="trade_lane_id">Trade lane</label>
                    <div class="quick-add-row">
                        <select id="trade_lane_id" name="trade_lane_id" class="form-select" data-quick-label="name">
                            <option value="">None</option>
                            @foreach ($tradeLanes as $lane)
                                <option value="{{ $lane->id }}" @selected($val('trade_lane_id') == $lane->id)>{{ $lane->name }}</option>
                            @endforeach
                        </select>
                        @can('trade_lanes.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="lane" data-target="trade_lane_id" title="Add a new trade lane" aria-label="Add a new trade lane"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="cargo_id">Cargo</label>
                    <div class="quick-add-row">
                        <select id="cargo_id" name="cargo_id" class="form-select" data-quick-label="name">
                            <option value="">None</option>
                            @foreach ($cargoes as $cargo)
                                <option value="{{ $cargo->id }}" @selected($val('cargo_id') == $cargo->id)>{{ $cargo->name }}</option>
                            @endforeach
                        </select>
                        @can('masters_operations.create')
                            <button type="button" class="btn btn-outline-primary" data-quick-add="cargo" data-target="cargo_id" title="Add a new cargo" aria-label="Add a new cargo"><i class="bi bi-plus-lg"></i></button>
                        @endcan
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="loading_point">Loading point</label>
                    <input id="loading_point" type="text" name="loading_point" value="{{ $val('loading_point') }}" class="form-control">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="delivery_point">Delivery point</label>
                    <input id="delivery_point" type="text" name="delivery_point" value="{{ $val('delivery_point') }}" class="form-control">
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="form-section">
            <h6><i class="bi bi-currency-exchange"></i> Currency</h6>
            <div class="row g-3">
                <div class="col-7">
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
                <div class="col-5">
                    <label class="form-label" for="exchange_rate">Ex. rate</label>
                    <input id="exchange_rate" type="number" step="0.000001" name="exchange_rate"
                           value="{{ $val('exchange_rate', 1) }}" class="form-control" required>
                </div>
            </div>
        </div>

        <div class="form-section">
            <h6><i class="bi bi-card-text"></i> Terms &amp; notes</h6>
            <div class="mb-3">
                <label class="form-label" for="terms">Terms</label>
                <textarea id="terms" name="terms" rows="5" class="form-control"
                          placeholder="Payment terms, validity conditions, detention terms…">{{ $val('terms') }}</textarea>
            </div>
            <div>
                <label class="form-label" for="remarks">Internal remarks</label>
                <textarea id="remarks" name="remarks" rows="3" class="form-control">{{ $val('remarks') }}</textarea>
            </div>
        </div>
    </div>

    {{-- Charge lines: the full width of the page, so Qty, Rate and Amount are never squeezed (layouts in the style above). --}}
    <div class="col-12">
        <div class="form-section">
            <h6><i class="bi bi-list-ul"></i> <span data-lines-title>{{ $val('direction') === 'purchase' ? 'Cost Charges' : 'Sale Charges' }}</span> <span class="text-danger">*</span></h6>
            @error('lines') <div class="alert alert-danger py-2" style="font-size: .84rem;">{{ $message }}</div> @enderror
            <div class="quote-lines-wrap">
                <table class="table quote-lines" id="lines-table">
                    <colgroup>
                        <col style="width: 22%;">
                        <col style="width: 17%;">
                        <col>
                        <col style="width: 150px;">
                        <col style="width: 100px;">
                        <col style="width: 140px;">
                        <col style="width: 150px;">
                        <col style="width: 48px;">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Charge head</th>
                            <th>Vehicle type</th>
                            <th>Description</th>
                            <th>Basis</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Rate</th>
                            <th class="text-end">Amount</th>
                            <th><span class="visually-hidden">Remove</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($existingLines as $i => $line)
                            <tr data-line-row>
                                <td data-label="Charge head">
                                    <div class="quick-add-row">
                                        <select name="lines[{{ $i }}][charge_head_id]" class="form-select form-select-sm" data-head data-quick-all="select[data-head]" data-no-search aria-label="Charge head">
                                            <option value="">Free text</option>
                                            @foreach ($chargeHeads as $head)
                                                <option value="{{ $head->id }}"
                                                        data-name="{{ $head->name }}"
                                                        data-basis="{{ $head->default_basis }}"
                                                        @selected(($line['charge_head_id'] ?? null) == $head->id)>{{ $head->name }}</option>
                                            @endforeach
                                        </select>
                                        @can('masters_finance.create')
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-quick-add="charge-head" title="Add a new charge head" aria-label="Add a new charge head"><i class="bi bi-plus-lg"></i></button>
                                        @endcan
                                    </div>
                                </td>
                                <td data-label="Vehicle type">
                                    <div class="quick-add-row">
                                        <select name="lines[{{ $i }}][vehicle_type_id]" class="form-select form-select-sm" data-line-vehicle data-quick-all="select[data-line-vehicle]" data-quick-label="name" data-no-search aria-label="Vehicle type">
                                            <option value="">—</option>
                                            @foreach ($vehicleTypes as $type)
                                                <option value="{{ $type->id }}" @selected(($line['vehicle_type_id'] ?? null) == $type->id)>{{ $type->name }}</option>
                                            @endforeach
                                        </select>
                                        @can('masters_fleet.create')
                                            <button type="button" class="btn btn-sm btn-outline-primary" data-quick-add="vehicle-type" title="Add a new vehicle type" aria-label="Add a new vehicle type"><i class="bi bi-plus-lg"></i></button>
                                        @endcan
                                    </div>
                                </td>
                                <td data-label="Description">
                                    <input type="text" name="lines[{{ $i }}][description]" value="{{ $line['description'] ?? '' }}"
                                           class="form-control form-control-sm" data-description aria-label="Description">
                                </td>
                                <td data-label="Basis">
                                    <select name="lines[{{ $i }}][basis]" class="form-select form-select-sm" data-basis data-no-search aria-label="Basis">
                                        @foreach (['per_vehicle' => 'Per vehicle', 'per_mt' => 'Per MT', 'per_package' => 'Per package', 'lumpsum' => 'Lump sum'] as $value => $label)
                                            <option value="{{ $value }}" @selected(($line['basis'] ?? '') === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td data-label="Qty">
                                    <input type="number" step="0.01" min="0" name="lines[{{ $i }}][quantity]" inputmode="decimal"
                                           value="{{ $line['quantity'] ?? 1 }}" class="form-control form-control-sm text-end" data-qty aria-label="Quantity">
                                </td>
                                <td data-label="Rate">
                                    <input type="number" step="0.01" min="0" name="lines[{{ $i }}][rate]" inputmode="decimal"
                                           value="{{ $line['rate'] ?? 0 }}" class="form-control form-control-sm text-end" data-rate aria-label="Rate">
                                </td>
                                <td data-label="Amount" class="text-end num fw-650 quote-amount" data-amount>0.00</td>
                                <td class="text-end quote-remove">
                                    <button type="button" class="icon-btn text-danger" data-remove-line aria-label="Remove line" title="Remove line">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="quote-total">
                            <td colspan="6" class="text-end fw-650">Total</td>
                            <td class="text-end num fw-650" id="lines-total">0.00</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-2" id="add-line">
                <i class="bi bi-plus-lg me-1"></i> Add line
            </button>
        </div>
    </div>
</div>

@push('styles')
<style>
    /*
     * Charge lines take the layout the space allows (measured on the section itself, not the window, so the sidebar is
     * allowed for): a table with fixed columns when wide; two rows per line when medium (the figures on top, the
     * description below); a small card per line on a phone. Qty, Rate and Amount are never squeezed or scrolled away.
     */
    .quote-lines-wrap { container-type: inline-size; }
    .quote-lines { table-layout: fixed; width: 100%; margin-bottom: 0; }
    .quote-lines td, .quote-lines th { vertical-align: middle; }
    .quote-lines .quote-amount, #lines-total { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .quote-lines .quote-total td { background: var(--surface-3); }
    .quote-lines .quick-add-row .btn { padding-inline: .5rem; }
    .quote-lines tbody td::before { display: none; }

    @container (max-width: 1250px) {
        .quote-lines colgroup, .quote-lines thead { display: none; }
        .quote-lines tbody tr[data-line-row] {
            display: grid; gap: .5rem .75rem; align-items: end; padding: .75rem 0; border-bottom: 1px solid var(--bs-border-color);
            grid-template-columns: minmax(0, 1.4fr) minmax(0, 1.2fr) minmax(0, .9fr) minmax(0, 1.1fr) minmax(0, 1.2fr) 2rem;
            grid-template-areas: "head head vehicle vehicle basis remove" "desc desc qty rate amount amount";
        }
        .quote-lines tbody td { display: block; padding: 0; border: 0; min-width: 0; }
        .quote-lines tbody td::before {
            content: attr(data-label); display: block; font-size: .7rem; font-weight: 600; text-transform: uppercase;
            letter-spacing: .03em; color: var(--bs-secondary-color); margin-bottom: .2rem;
        }
        .quote-lines tbody td[data-label="Charge head"] { grid-area: head; }
        .quote-lines tbody td[data-label="Vehicle type"] { grid-area: vehicle; }
        .quote-lines tbody td[data-label="Description"] { grid-area: desc; }
        .quote-lines tbody td[data-label="Basis"] { grid-area: basis; }
        .quote-lines tbody td[data-label="Qty"] { grid-area: qty; }
        .quote-lines tbody td[data-label="Rate"] { grid-area: rate; }
        .quote-lines tbody .quote-amount { grid-area: amount; padding-bottom: .35rem; }
        .quote-lines tbody .quote-remove { grid-area: remove; padding-bottom: .2rem; }
        .quote-lines tfoot tr { display: flex; justify-content: flex-end; gap: 1.5rem; padding: .6rem .75rem; background: var(--surface-3); }
        .quote-lines tfoot td { display: block; border: 0; padding: 0; background: none !important; }
        .quote-lines tfoot td:empty { display: none; }
    }

    @container (max-width: 560px) {
        .quote-lines tbody tr[data-line-row] {
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            grid-template-areas: "head head" "vehicle vehicle" "desc desc" "basis qty" "rate amount";
            padding: .75rem; margin-bottom: .75rem; border: 1px solid var(--bs-border-color); border-radius: .5rem; position: relative;
        }
        .quote-lines tbody td[data-label="Charge head"] { padding-right: 2rem; }
        .quote-lines tbody .quote-amount { text-align: left !important; font-size: 1rem; }
        .quote-lines tbody .quote-remove { position: absolute; top: .4rem; right: .4rem; padding: 0; }
        .quote-lines tfoot tr { justify-content: space-between; }
    }
</style>
@endpush
@push('scripts')
<script>
    (function () {
        const table = document.querySelector('#lines-table tbody');
        const totalCell = document.getElementById('lines-total');

        const money = (n) => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function recalc() {
            let total = 0;

            table.querySelectorAll('[data-line-row]').forEach((row) => {
                const qty = parseFloat(row.querySelector('[data-qty]').value) || 0;
                const rate = parseFloat(row.querySelector('[data-rate]').value) || 0;
                const amount = qty * rate;
                row.querySelector('[data-amount]').textContent = money(amount);
                total += amount;
            });

            totalCell.textContent = money(total);
        }

        // Renumber the name="lines[n][...]" indexes after any add or remove.
        function reindex() {
            table.querySelectorAll('[data-line-row]').forEach((row, i) => {
                row.querySelectorAll('[name]').forEach((field) => {
                    field.name = field.name.replace(/lines\[\d+\]/, `lines[${i}]`);
                });
            });
        }

        table.addEventListener('input', recalc);

        table.addEventListener('change', (e) => {
            // Picking a charge head fills the description and basis if empty.
            if (e.target.matches('select[data-head]')) {
                const option = e.target.selectedOptions[0];
                const row = e.target.closest('[data-line-row]');
                const description = row.querySelector('[data-description]');
                // The select itself: the head's own options also carry data-basis, and must never be touched.
                const basis = row.querySelector('select[data-basis]');

                if (option.value && !description.value) {
                    description.value = option.dataset.name || '';
                }
                // Only a basis the line offers (a head may default to Percentage, which a quotation line does not take).
                if (option.value && option.dataset.basis && basis.querySelector(`option[value="${option.dataset.basis}"]`)) {
                    basis.value = option.dataset.basis;
                }
            }
            recalc();
        });

        table.addEventListener('click', (e) => {
            if (!e.target.closest('[data-remove-line]')) return;

            if (table.querySelectorAll('[data-line-row]').length === 1) {
                // Never leave the table with no rows; clear this one instead.
                const row = table.querySelector('[data-line-row]');
                row.querySelectorAll('input').forEach((i) => (i.value = i.dataset.qty !== undefined ? 1 : ''));
                row.querySelector('[data-qty]').value = 1;
                row.querySelector('[data-rate]').value = 0;
                row.querySelectorAll('select').forEach((s) => (s.selectedIndex = 0));
            } else {
                e.target.closest('[data-line-row]').remove();
            }

            reindex();
            recalc();
        });

        document.getElementById('add-line').addEventListener('click', () => {
            const row = table.querySelector('[data-line-row]').cloneNode(true);
            row.querySelectorAll('input').forEach((i) => (i.value = ''));
            row.querySelector('[data-qty]').value = 1;
            row.querySelector('[data-rate]').value = 0;
            row.querySelectorAll('select').forEach((s) => (s.selectedIndex = 0));
            table.appendChild(row);
            reindex();
            recalc();
        });

        // Show only the party that matches the direction.
        const direction = document.querySelector('[data-direction]');

        function syncDirection() {
            document.querySelectorAll('[data-party]').forEach((block) => {
                block.style.display = block.dataset.party === direction.value ? '' : 'none';
            });

            // A sale quotes the customer's price; an enquiry asks the transporter for its cost.
            document.querySelector('[data-lines-title]').textContent = direction.value === 'purchase' ? 'Cost Charges' : 'Sale Charges';
        }

        direction.addEventListener('change', syncDirection);
        syncDirection();
        recalc();
    })();
</script>

@include('jobs._quick-add', ['quickOnly' => ['customer', 'lane', 'cargo', 'vehicle-type', 'charge-head', 'transporter']])
@endpush