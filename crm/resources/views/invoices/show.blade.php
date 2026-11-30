@extends('layouts.app')

@section('title', $invoice->invoice_no)

@section('content')
    @php
        $typeLabels = ['tax' => 'Tax invoice', 'proforma' => 'Proforma', 'credit_note' => 'Credit note', 'debit_note' => 'Debit note'];
        $isDraft = ! $invoice->isIssued() && $invoice->status !== 'cancelled';
    @endphp

    <div class="page-head">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <h1 class="mb-0 num">{{ $isDraft ? 'Draft' : $invoice->invoice_no }}</h1>
                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($invoice->status) }}">
                    {{ ucfirst(str_replace('_', ' ', $invoice->status)) }}
                </span>
                <span class="badge-soft badge-grey">{{ $typeLabels[$invoice->type] ?? $invoice->type }}</span>
                @if ($invoice->is_zero_rated)
                    <span class="badge-soft badge-purple">Zero-rated export</span>
                @endif
                @if ($invoice->is_lut)
                    <span class="badge-soft badge-blue">LUT</span>
                @endif
            </div>
            <p>
                {{ $invoice->customer?->name }}
                &middot; @shortdate($invoice->invoice_date)
                @if ($invoice->job)
                    &middot; <a href="{{ route('jobs.show', $invoice->job) }}" class="table-link">{{ $invoice->job->job_no }}</a>
                @endif
            </p>
            {{-- Raised by the customer on their portal; reminders are paused while it is open. --}}
            @if ($invoice->dispute_status)
                <div class="alert alert-{{ $invoice->isDisputed() ? 'warning' : 'secondary' }} py-2 mb-0 mt-2" style="font-size:.86rem;">
                    <i class="bi bi-exclamation-diamond me-1"></i>
                    <strong>{{ \App\Models\Invoice::DISPUTE_STATUSES[$invoice->dispute_status] }}</strong> by the customer on @shortdate($invoice->disputed_at): {{ $invoice->dispute_reason }}
                    @if ($invoice->dispute_resolution)<div class="mt-1"><strong>Resolution:</strong> {{ $invoice->dispute_resolution }}</div>@endif
                    @if ($invoice->isDisputed())
                        @can('customer_portal.view') <a href="{{ route('customer-portal.disputes') }}" class="ms-1">Resolve it</a>@endcan
                    @endif
                </div>
            @endif
        </div>
        <div class="d-flex gap-2 no-print">
            @if ($invoice->job_id)
                @can('cost_sheets.view')
                    <a href="{{ route('jobs.statement', $invoice->job_id) }}" class="btn btn-outline-primary">
                        <i class="bi bi-journal-text me-1"></i> Job statement
                    </a>
                @endcan
            @endif
            @if ($isDraft)
                {{-- A draft can be viewed, printed and saved for checking; each copy is marked DRAFT. --}}
                <a href="{{ route('invoices.print', $invoice) }}" target="_blank" class="btn btn-outline-secondary" title="Open the draft as it will print, marked DRAFT">
                    <i class="bi bi-eye me-1"></i> View draft
                </a>
                <a href="{{ route('invoices.print', ['invoice' => $invoice, 'print' => 1]) }}" target="_blank" class="btn btn-outline-secondary">
                    <i class="bi bi-printer me-1"></i> Print draft
                </a>
                <a data-download href="{{ route('invoices.pdf', $invoice) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-pdf me-1"></i> Draft PDF
                </a>
                @can('invoices.create')
                    {{-- To the customer for checking before it is issued; the attached PDF is marked DRAFT. --}}
                    <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#invoice-email-modal">
                        <i class="bi bi-envelope me-1"></i> Email draft
                    </button>
                @endcan
            @else
                <a href="{{ route('invoices.print', $invoice) }}" target="_blank" class="btn btn-outline-secondary">
                    <i class="bi bi-printer me-1"></i> Print
                </a>
                <a data-download href="{{ route('invoices.pdf', $invoice) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-pdf me-1"></i> PDF
                </a>
                @if ($invoice->isIssued())
                    @can('invoices.create')
                        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#invoice-email-modal">
                            <i class="bi bi-envelope me-1"></i> Email
                        </button>
                    @endcan
                    @if ($invoice->type === 'tax')
                        @include('partials.email-menu', ['context' => 'invoice', 'model' => $invoice, 'label' => 'Remind'])
                    @endif
                @endif
            @endif
            @can('invoices.create')
                {{-- A draft proforma becomes the tax invoice itself: same charges, the tax invoice number on issue. --}}
                @if ($isDraft && $invoice->type === 'proforma')
                    <form method="POST" action="{{ route('invoices.to-tax', $invoice) }}"
                          data-confirm="Change this proforma into a tax invoice draft? Its charges stay; issuing it then takes the tax invoice number.">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i> Change to tax invoice
                        </button>
                    </form>
                @elseif ($invoice->type === 'proforma' && $invoice->isIssued())
                    {{-- An issued proforma keeps its PI number: the tax invoice is a new draft with the same charges. --}}
                    <form method="POST" action="{{ route('invoices.make-tax', $invoice) }}"
                          data-confirm="Make a tax invoice draft with this proforma's charges? The proforma stays as it is.">
                        @csrf
                        <button type="submit" class="btn btn-outline-primary">
                            <i class="bi bi-receipt me-1" aria-hidden="true"></i> Make tax invoice from this PI
                        </button>
                    </form>
                @endif
            @endcan
            @can('invoices.finalise')
                @if ($isDraft)
                    <form method="POST" action="{{ route('invoices.issue', $invoice) }}"
                          data-confirm="Issue this invoice? It takes the next number in the series and cannot be edited afterwards.">
                        @csrf
                        <button type="submit" class="btn btn-accent">
                            <i class="bi bi-check2-circle me-1"></i> Issue invoice
                        </button>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    @if ($isDraft)
        <div class="alert alert-info d-flex gap-2 align-items-start no-print">
            <i class="bi bi-info-circle mt-1"></i>
            <div>
                This is a draft. Check the tax breakup below, then issue it &mdash; issuing takes the next
                number from {{ $invoice->billingEntity?->name }}'s series and freezes the document.
            </div>
        </div>
        {{-- A tax invoice on a loss-making job is issued only once Admin has approved billing it. --}}
        @if ($invoice->type === 'tax' && $invoice->job)
            <div class="no-print">@include('invoices._loss-approval', ['job' => $invoice->job])</div>
        @endif
    @endif

    @if ($invoice->status === 'cancelled')
        <div class="alert alert-danger d-flex gap-2 align-items-start">
            <i class="bi bi-x-octagon mt-1"></i>
            <div><strong>Cancelled.</strong> {{ $invoice->cancellation_reason }}</div>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-blue">
                <div class="stat-label">Basic</div>
                <div class="stat-value num">@money($invoice->basic_total)</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-amber">
                <div class="stat-label">Tax</div>
                <div class="stat-value num">@money($invoice->cgst_total + $invoice->sgst_total + $invoice->igst_total)</div>
                <div class="stat-meta">
                    @if ($invoice->igst_total > 0) IGST @else CGST + SGST @endif
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-green">
                <div class="stat-label">Invoice total</div>
                <div class="stat-value num">@money($invoice->grand_total)</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Balance due</div>
                <div class="stat-value num">@money($invoice->balanceDue())</div>
                <div class="stat-meta">{{ $invoice->ageingBucket() }}</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">
            <h2>Lines</h2>
            <span class="text-muted-2" style="font-size: .76rem;">
                Place of supply {{ $invoice->place_of_supply ?? 'not determined' }}
            </span>
        </div>
        @php
            // A proforma's charges can be taken off (not the last one): a draft by anyone who makes invoices, an issued one by Admin.
            $canRemoveLines = $invoice->type === 'proforma' && $invoice->status !== 'cancelled' && $invoice->lines->count() > 1
                && ($invoice->isIssued() ? auth()->user()->isAdmin() : auth()->user()->can('invoices.create'));
        @endphp
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Narration</th>
                        <th class="d-none d-md-table-cell">HSN/SAC</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Rate</th>
                        <th class="text-end">Basic</th>
                        <th class="text-end d-none d-lg-table-cell">CGST</th>
                        <th class="text-end d-none d-lg-table-cell">SGST</th>
                        <th class="text-end d-none d-lg-table-cell">IGST</th>
                        <th class="text-end">Total</th>
                        @if ($canRemoveLines)<th class="no-print"><span class="visually-hidden">Remove</span></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($invoice->lines as $line)
                        <tr>
                            <td>
                                <span class="fw-650">{{ $line->narration_text }}</span>
                                @if ($line->is_rcm)
                                    <div><span class="badge-soft badge-purple">Reverse charge</span></div>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell num">{{ $line->hsn_sac_code ?? '—' }}</td>
                            <td class="text-end num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</td>
                            <td class="text-end num">@money($line->rate)</td>
                            <td class="text-end num">@money($line->basic_amount)</td>
                            <td class="text-end num d-none d-lg-table-cell">
                                @if ($line->cgst_amount > 0)
                                    @money($line->cgst_amount)
                                    <div class="text-muted-2" style="font-size: .7rem;">{{ rtrim(rtrim(number_format((float) $line->cgst_percent, 2), '0'), '.') }}%</div>
                                @else — @endif
                            </td>
                            <td class="text-end num d-none d-lg-table-cell">
                                @if ($line->sgst_amount > 0)
                                    @money($line->sgst_amount)
                                    <div class="text-muted-2" style="font-size: .7rem;">{{ rtrim(rtrim(number_format((float) $line->sgst_percent, 2), '0'), '.') }}%</div>
                                @else — @endif
                            </td>
                            <td class="text-end num d-none d-lg-table-cell">
                                @if ($line->igst_amount > 0)
                                    @money($line->igst_amount)
                                    <div class="text-muted-2" style="font-size: .7rem;">{{ rtrim(rtrim(number_format((float) $line->igst_percent, 2), '0'), '.') }}%</div>
                                @else — @endif
                            </td>
                            <td class="text-end num fw-650">@money($line->total_value)</td>
                            @if ($canRemoveLines)
                                <td class="text-end no-print">
                                    @if ($invoice->isIssued())
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#rm-line-{{ $line->id }}"
                                                aria-expanded="false" aria-controls="rm-line-{{ $line->id }}" title="Remove this charge"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Remove {{ $line->narration_text }}</span></button>
                                    @else
                                        <form method="POST" action="{{ route('invoices.remove-line', [$invoice, $line]) }}" data-confirm="Remove &quot;{{ $line->narration_text }}&quot; from this proforma?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Remove this charge"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Remove {{ $line->narration_text }}</span></button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                        @if ($canRemoveLines && $invoice->isIssued())
                            <tr class="collapse no-print" id="rm-line-{{ $line->id }}">
                                <td colspan="10" style="background: var(--surface-2);">
                                    <form method="POST" action="{{ route('invoices.remove-line', [$invoice, $line]) }}" class="d-flex flex-wrap gap-2 align-items-end">
                                        @csrf @method('DELETE')
                                        <div class="flex-grow-1">
                                            <label class="form-label" for="rm-reason-{{ $line->id }}">Why remove &quot;{{ $line->narration_text }}&quot;? <span class="text-danger">*</span></label>
                                            <input id="rm-reason-{{ $line->id }}" type="text" name="reason" maxlength="500" class="form-control form-control-sm" required>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-danger">Remove charge</button>
                                        <span class="form-text m-0 w-100">The proforma as it is now is kept under Edit history.</span>
                                    </form>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
                <tfoot>
                    <tr style="background: var(--surface-2);">
                        <td colspan="4" class="text-end fw-650">Totals</td>
                        <td class="text-end num fw-650">@money($invoice->basic_total)</td>
                        <td class="text-end num fw-650 d-none d-lg-table-cell">@money($invoice->cgst_total)</td>
                        <td class="text-end num fw-650 d-none d-lg-table-cell">@money($invoice->sgst_total)</td>
                        <td class="text-end num fw-650 d-none d-lg-table-cell">@money($invoice->igst_total)</td>
                        <td class="text-end num fw-650">@money($invoice->grand_total)</td>
                        @if ($canRemoveLines)<td class="no-print"></td>@endif
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h2>Details</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @foreach ([
                                'Bill type' => $invoice->category?->name,
                                'GST' => match (true) {
                                    $invoice->category?->gst_process === 'gta' => \App\Models\InvoiceCategory::GTA_OPTIONS[$invoice->gta_option] ?? null,
                                    $invoice->category?->gst_process === 'exempt' => 'Exempted — confirmed by ' . (\App\Models\User::find($invoice->exemption_confirmed_by)?->name ?? 'unknown'),
                                    $invoice->category?->gst_process === 'none' => 'Outside GST (reimbursement)',
                                    default => null,
                                },
                                'Ship to' => $invoice->consignee?->name,
                                'Billing entity' => $invoice->billingEntity?->name,
                                'Entity GSTIN' => $invoice->billingEntity?->gstin,
                                'Customer GSTIN' => $invoice->customer?->gstin,
                                'Tax regime' => $invoice->tax_regime,
                                'LUT number' => $invoice->lut_no,
                                'Currency' => $invoice->currency?->code,
                                'Due date' => \App\Support\Format::date($invoice->due_date),
                                'Round off' => \App\Support\Format::money($invoice->round_off),
                                'Issued' => \App\Support\Format::dt($invoice->issued_at, 'd M Y H:i'),
                            ] as $label => $value)
                                <tr>
                                    <td class="text-muted-2" style="width: 46%;">{{ $label }}</td>
                                    <td class="fw-650">{{ filled($value) ? $value : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            @if ($invoice->isIssued() && in_array($invoice->type, ['tax', 'debit_note', 'credit_note'], true))
                @include('invoices._einvoice')
            @endif

            @if ($invoice->allocations->isNotEmpty())
                <div class="card mb-3">
                    <div class="card-header"><h2>Payments received</h2></div>
                    <div class="table-wrap">
                        <table class="table">
                            <tbody>
                                @foreach ($invoice->allocations as $allocation)
                                    <tr>
                                        <td>
                                            <a href="{{ route('receipts.show', $allocation->receipt) }}" class="table-link num">
                                                {{ $allocation->receipt?->receipt_no }}
                                            </a>
                                            <div class="text-muted-2" style="font-size: .74rem;">
                                                @shortdate($allocation->receipt?->receipt_date) &middot; {{ $allocation->receipt?->mode }}
                                            </div>
                                        </td>
                                        <td class="text-end num fw-650">@money($allocation->amount)</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Charges to bill: the job's charges not on this proforma yet, ticked to add them (a draft: anyone who makes
                 invoices; an issued one: Admin, with a reason kept under Edit history). --}}
            @php
                $canTick = $invoice->type === 'proforma' && $invoice->status !== 'cancelled' && $invoice->job_id
                    && ($invoice->isIssued() ? auth()->user()->isAdmin() : auth()->user()->can('invoices.create'));
                if ($canTick) {
                    $onPi = $invoice->lines->pluck('cost_sheet_line_id')->filter()->all();
                    $toTick = ($invoice->job->costSheet?->lines()->with(['chargeHead.hsnSacCode', 'chargeHead.invoiceCategory'])->orderBy('sort_order')->get() ?? collect())
                        ->filter(fn ($l) => (float) $l->sale_amount > 0 && ! in_array($l->id, $onPi, true)
                            && (! $invoice->category || $invoice->category->fits($l->chargeHead)));
                    $billedOn = app(\App\Services\Billing\InvoiceBuilder::class)->billedOn($invoice->job);
                }
            @endphp
            @if ($canTick)
                <div class="card no-print mb-3">
                    <div class="card-header"><h2>Charges to bill</h2><span class="badge-soft badge-grey" data-tick-total>Basic ₹ 0.00</span></div>
                    @if ($toTick->isEmpty())
                        <div class="card-body text-muted-2">Every charge on the job that fits this bill type is already on this proforma.</div>
                    @else
                        <form method="POST" action="{{ route('invoices.add-lines', $invoice) }}" onsubmit="this.querySelector('button[type=submit]').disabled = true;">
                            @csrf
                            <div class="table-wrap">
                                <table class="table mb-0 align-middle">
                                    <thead><tr><th scope="col" style="width: 2.5rem;"><span class="visually-hidden">Add</span></th><th scope="col">Charge</th><th scope="col" class="text-end">Amount</th></tr></thead>
                                    <tbody>
                                        @foreach ($toTick as $line)
                                            @php $billed = $billedOn[$line->id] ?? null; @endphp
                                            <tr>
                                                <td><input type="checkbox" class="form-check-input" name="line_ids[]" value="{{ $line->id }}" id="tick-{{ $line->id }}"
                                                           data-tick-amount="{{ (float) $line->sale_amount }}" aria-label="Add {{ $line->description }}" @checked(in_array($line->id, old('line_ids', [])))></td>
                                                <td>
                                                    <label for="tick-{{ $line->id }}" class="fw-650 d-block">{{ $line->description }}</label>
                                                    <span class="sub-line">
                                                        {{ \App\Models\InvoiceCategory::forHead($line->chargeHead)?->name }}
                                                        @if ($line->chargeHead?->hsnSacCode?->code) &middot; SAC {{ $line->chargeHead->hsnSacCode->code }} @endif
                                                        &middot; {{ rtrim(rtrim(number_format((float) ($line->quantity ?: 1), 4), '0'), '.') }} &times; ₹ {{ \App\Support\Format::money($line->sale_rate ?: $line->sale_amount) }}
                                                    </span>
                                                    @if ($billed)<span class="badge-soft badge-green mt-1 d-inline-block">Billed on {{ $billed }}</span>@endif
                                                </td>
                                                <td class="text-end num fw-650">{{ \App\Support\Format::money($line->sale_amount) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="card-body d-grid gap-2">
                                @if ($invoice->isIssued())
                                    <div>
                                        <label class="form-label" for="tick-reason">Reason <span class="text-danger">*</span></label>
                                        <input id="tick-reason" type="text" name="reason" maxlength="500" value="{{ old('reason') }}" class="form-control form-control-sm" required>
                                    </div>
                                @endif
                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add ticked charges to this proforma</button>
                                <span class="form-text m-0">
                                    Tax is worked out like the other charges on this proforma.
                                    @if ($invoice->isIssued()) The proforma as it is now is kept under Edit history. @endif
                                </span>
                            </div>
                        </form>
                        <script>
                            // The basic of the ticked charges, in the card's header.
                            document.addEventListener('change', (e) => {
                                if (!e.target.matches('[data-tick-amount]')) return;
                                const total = [...document.querySelectorAll('[data-tick-amount]:checked')].reduce((s, el) => s + parseFloat(el.dataset.tickAmount), 0);
                                document.querySelector('[data-tick-total]').textContent = 'Basic ₹ ' + total.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
                            });
                        </script>
                    @endif
                </div>
            @endif

            {{-- Admin adds a new charge, not on the job yet, to a proforma (draft or issued): it goes on the job's cost sheet too. --}}
            @if ($invoice->type === 'proforma' && $invoice->status !== 'cancelled' && $invoice->job_id && auth()->user()->isAdmin())
                <div class="card no-print mb-3">
                    <div class="card-header"><h2>New charge</h2><span class="text-muted-2" style="font-size: .76rem;">Not on the job yet</span></div>
                    <div class="card-body">
                        @php
                            // Only the charges billed on this proforma's bill type, so each is taxed the right way.
                            $piHeads = \App\Models\ChargeHead::where('is_active', true)->orderBy('name')->get()
                                ->filter(fn ($h) => ! $invoice->category || $invoice->category->fits($h));
                        @endphp
                        <form method="POST" action="{{ route('invoices.add-charge', $invoice) }}" class="row g-2"
                              onsubmit="this.querySelector('button[type=submit]').disabled = true;">
                            @csrf
                            <div class="col-12">
                                <label class="form-label" for="pi-charge-head">Charge head <span class="text-danger">*</span></label>
                                <select id="pi-charge-head" name="charge_head_id" class="form-select form-select-sm" required>
                                    <option value="">Choose…</option>
                                    @foreach ($piHeads as $head)
                                        <option value="{{ $head->id }}" @selected(old('charge_head_id') == $head->id)>{{ $head->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="pi-charge-desc">Description <span class="text-danger">*</span></label>
                                <input id="pi-charge-desc" type="text" name="description" maxlength="191" value="{{ old('description') }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="pi-charge-qty">Quantity <span class="text-danger">*</span></label>
                                <input id="pi-charge-qty" type="number" step="0.0001" min="0.0001" name="quantity" value="{{ old('quantity', 1) }}" class="form-control form-control-sm text-end" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="pi-charge-rate">Rate{{ $invoice->currency?->code ? ' (' . $invoice->currency->code . ')' : '' }} <span class="text-danger">*</span></label>
                                <input id="pi-charge-rate" type="number" step="0.01" min="0.01" name="rate" value="{{ old('rate') }}" class="form-control form-control-sm text-end" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="pi-charge-reason">Reason <span class="text-danger">*</span></label>
                                <input id="pi-charge-reason" type="text" name="reason" maxlength="500" value="{{ old('reason') }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-12 d-grid">
                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add to proforma and cost sheet</button>
                            </div>
                            <div class="col-12 form-text m-0">
                                GST is worked out like the other charges on this proforma.
                                @if ($invoice->isIssued()) The proforma as it is now is kept under Edit history. @endif
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            @if ($invoice->isIssued())
                <div class="card no-print">
                    <div class="card-header"><h2>Corrections</h2></div>
                    <div class="card-body d-grid gap-2">
                        {{-- Admin may edit an issued invoice only while it is safe; otherwise, why not, and the note to use. --}}
                        @if (auth()->user()->isAdmin() && $invoice->status !== 'cancelled')
                            @php $amendBlockers = app(\App\Services\Billing\InvoiceAmendment::class)->blockers($invoice, auth()->user()); @endphp
                            @if (! $amendBlockers)
                                <a href="{{ route('invoices.amend', $invoice) }}" class="btn btn-primary">
                                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Edit invoice
                                </a>
                                <p class="text-muted-2 mb-0" style="font-size: .78rem;">Allowed now: no IRN, no payment, no credit/debit note, and its GST month is not filed. The current version is kept in the edit history.</p>
                            @else
                                <div class="border rounded p-2" style="font-size: .8rem; background: var(--surface-2);">
                                    <strong>Editing is closed for this invoice:</strong>
                                    <ul class="mb-0 ps-3">@foreach ($amendBlockers as $why)<li>{{ $why }}</li>@endforeach</ul>
                                    Correct it with a credit or debit note below.
                                </div>
                            @endif
                        @endif
                        @can('invoices.create')
                            @if ($invoice->type === 'tax')
                                <button class="btn btn-outline-secondary" type="button"
                                        data-bs-toggle="modal" data-bs-target="#credit-modal">
                                    <i class="bi bi-arrow-counterclockwise me-1"></i> Raise a credit note
                                </button>
                                <button class="btn btn-outline-secondary" type="button"
                                        data-bs-toggle="modal" data-bs-target="#debit-modal">
                                    <i class="bi bi-plus-circle me-1"></i> Raise a debit note
                                </button>
                            @endif
                        @endcan
                        @can('invoices.finalise')
                            @if ($invoice->paid_amount == 0 && $invoice->status !== 'cancelled')
                                <button class="btn btn-outline-danger" type="button"
                                        data-bs-toggle="modal" data-bs-target="#cancel-modal">
                                    <i class="bi bi-x-octagon me-1"></i> Cancel this invoice
                                </button>
                            @endif
                        @endcan
                        <p class="text-muted-2 mb-0" style="font-size: .8rem;">
                            An issued invoice is part of the statutory series, so it is never deleted. Admin may edit it only until it is
                            e-invoiced, paid, corrected by a note or its GST month filed; every earlier version is kept.
                        </p>
                    </div>
                </div>
            @elseif ($isDraft)
                @can('invoices.delete')
                    <div class="card no-print">
                        <div class="card-header"><h2>Discard</h2></div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('invoices.destroy', $invoice) }}"
                                  data-confirm="Delete this draft invoice?">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-outline-danger w-100">
                                    <i class="bi bi-trash me-1"></i> Delete draft
                                </button>
                            </form>
                        </div>
                    </div>
                @endcan
            @endif
        </div>
    </div>

    {{-- Every version of this invoice before an edit after issue: what it said, the reason and who changed it. --}}
    @if ($invoice->revisions->isNotEmpty())
        <div class="card mt-3" id="edit-history">
            <div class="card-header"><h2>Edit history</h2><span class="badge-soft badge-amber">Edited {{ $invoice->revisions->count() }} {{ \Illuminate\Support\Str::plural('time', $invoice->revisions->count()) }} after issue</span></div>
            <div class="card-body">
                @foreach ($invoice->revisions as $rev)
                    @php $old = $rev->snapshot; @endphp
                    <div class="{{ ! $loop->first ? 'border-top pt-3 mt-3' : '' }}" style="font-size: .86rem;">
                        <div class="fw-650">
                            Version {{ $rev->revision }} (before the edit) · changed by {{ $rev->changer?->name ?? '—' }} on {{ $rev->created_at->format('d M Y, H:i') }}
                        </div>
                        <div class="text-muted-2 mb-2">Reason: “{{ $rev->reason }}”</div>
                        <div class="table-wrap">
                            <table class="table table-sm mb-0">
                                <thead><tr><th>Line</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Before GST</th><th class="text-end">Total</th></tr></thead>
                                <tbody>
                                    @foreach ($old['lines'] ?? [] as $l)
                                        <tr>
                                            <td>{{ $l['narration_text'] ?? '—' }}</td>
                                            <td class="text-end num">{{ rtrim(rtrim(number_format((float) ($l['quantity'] ?? 0), 4), '0'), '.') }}</td>
                                            <td class="text-end num">₹ @money($l['rate'] ?? 0)</td>
                                            <td class="text-end num">₹ @money($l['basic_amount'] ?? 0)</td>
                                            <td class="text-end num">₹ @money($l['total_value'] ?? 0)</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr><th colspan="3">Invoice then · dated {{ \App\Support\Format::date($old['invoice']['invoice_date'] ?? null) }}</th><th class="text-end num">₹ @money($old['invoice']['basic_total'] ?? 0)</th><th class="text-end num">₹ @money($old['invoice']['grand_total'] ?? 0)</th></tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @if ($invoice->remarks)
        <div class="card mt-3">
            <div class="card-header"><h2>Remarks</h2></div>
            <div class="card-body" style="white-space: pre-wrap;">{{ $invoice->remarks }}</div>
        </div>
    @endif

    {{-- Correction dialogs --}}
    @can('invoices.create')
        @if ($invoice->isIssued() || $isDraft)
            @php
                // A draft's last send is only in the email log (emailed_at is kept for the issued invoice).
                $draftSentAt = $isDraft
                    ? \App\Models\NotificationLog::where('related_type', \App\Models\Invoice::class)->where('related_id', $invoice->id)
                        ->where('template_key', 'invoice.draft')->latest('id')->value('created_at')
                    : null;
            @endphp
            <div class="modal fade" id="invoice-email-modal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('invoices.email', $invoice) }}">
                        @csrf
                        <div class="modal-header"><h5 class="modal-title">{{ $isDraft ? 'Email draft invoice' : 'Email ' . $invoice->invoice_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                        <div class="modal-body">
                            <label class="form-label" for="inv-email-to">To</label>
                            <input id="inv-email-to" type="email" name="to" class="form-control mb-3" required value="{{ $invoice->customer?->email }}">
                            <label class="form-label" for="inv-email-note">Message (optional)</label>
                            <textarea id="inv-email-note" name="note" rows="3" class="form-control"></textarea>
                            @if ($isDraft)
                                <div class="form-text">
                                    The draft PDF is attached, marked <strong>DRAFT &mdash; not a valid tax invoice</strong>, and the customer is asked to check
                                    and confirm it. It stays a draft: issue it afterwards to give it its number.
                                    @if ($draftSentAt) Draft last emailed {{ \App\Support\Format::dt(\Illuminate\Support\Carbon::parse($draftSentAt), 'd M Y, H:i') }}.@endif
                                </div>
                            @else
                                <div class="form-text">The invoice PDF is attached.@if ($invoice->emailed_at) Last emailed {{ \App\Support\Format::dt($invoice->emailed_at, 'd M Y, H:i') }}.@endif</div>
                            @endif
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-accent">Send</button></div>
                    </form>
                </div>
            </div>
        @endif
        @if ($invoice->isIssued() && $invoice->type === 'tax')
            <div class="modal fade" id="debit-modal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <form class="modal-content" method="POST" action="{{ route('invoices.debit-note', $invoice) }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Debit note against {{ $invoice->invoice_no }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label" for="debit-reason">Reason</label>
                            <textarea id="debit-reason" name="reason" rows="2" class="form-control mb-3" required minlength="5"></textarea>

                            <div class="fw-650 mb-2">Additional charges</div>
                            @foreach (range(0, 2) as $i)
                                <div class="row g-2 mb-2">
                                    <div class="col-md-4">
                                        <select name="lines[{{ $i }}][charge_head_id]" class="form-select form-select-sm" aria-label="Charge head">
                                            <option value="">Charge head</option>
                                            @foreach (\App\Models\ChargeHead::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']) as $head)
                                                <option value="{{ $head->id }}">{{ $head->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-5"><input type="text" name="lines[{{ $i }}][description]" class="form-control form-control-sm" placeholder="Description" aria-label="Description"></div>
                                    <div class="col-md-3"><input type="number" step="0.01" min="0" name="lines[{{ $i }}][amount]" class="form-control form-control-sm" placeholder="Amount before tax" aria-label="Amount before tax"></div>
                                </div>
                            @endforeach
                            <div class="text-muted-2" style="font-size: .8rem;">
                                Tax follows the original invoice (same place of supply and export treatment) and each charge head's rate. Blank rows are ignored.
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-accent">Create debit note</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
        <div class="modal fade" id="credit-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" action="{{ route('invoices.credit-note', $invoice) }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Credit note against {{ $invoice->invoice_no }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label" for="credit-reason">Reason</label>
                        <textarea id="credit-reason" name="reason" rows="3" class="form-control" required minlength="5"></textarea>
                        <div class="form-text" style="font-size: .74rem;">
                            A draft credit note is created with the same lines; issue it to take a CN number.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-accent">Create credit note</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan

    @can('invoices.finalise')
        <div class="modal fade" id="cancel-modal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="POST" action="{{ route('invoices.cancel', $invoice) }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title">Cancel {{ $invoice->invoice_no }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <label class="form-label" for="cancel-reason">Reason</label>
                        <textarea id="cancel-reason" name="reason" rows="3" class="form-control" required minlength="5"></textarea>
                        <div class="form-text" style="font-size: .74rem;">
                            The number stays used, so the series remains gapless.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-accent">Cancel invoice</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endsection
