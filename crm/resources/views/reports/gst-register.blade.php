@extends('layouts.app')

@section('title', 'GST output register')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>GST output register</h1>
            <p>Every issued invoice from {{ \App\Support\Format::date($from) }} to {{ \App\Support\Format::date($to) }},
               with its taxable value and tax split.</p>
        </div>
        <div class="d-flex gap-2">
            @can('reports.export')
                <a data-download data-share href="{{ route('reports.gst-register', array_merge(request()->query(), ['export' => 'csv'])) }}"
                   class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i> CSV
                </a>
                <a data-download data-share href="{{ route('reports.gst-register', array_merge(request()->query(), ['export' => 'xlsx'])) }}"
                   class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-excel me-1"></i> Excel
                </a>
            @endcan
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Reports
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-blue">
                <div class="stat-label">Taxable value</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals->taxable ?? 0) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-amber">
                <div class="stat-label">CGST + SGST</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney(($totals->cgst ?? 0) + ($totals->sgst ?? 0)) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-green">
                <div class="stat-label">IGST</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals->igst ?? 0) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Invoice total</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals->total ?? 0) }}</div>
            </div>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="from">From</label>
                    <input id="from" type="date" name="from" value="{{ $from }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="to">To</label>
                    <input id="to" type="date" name="to" value="{{ $to }}" class="form-control">
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="billing_entity_id">Billing entity</label>
                    <select id="billing_entity_id" name="billing_entity_id" class="form-select" data-autosubmit>
                        <option value="">All entities</option>
                        @foreach ($entities as $entity)
                            <option value="{{ $entity->id }}" @selected(request('billing_entity_id') == $entity->id)>
                                {{ $entity->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button>
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.gst-register', 'routeName' => 'reports.gst-register'])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th class="d-none d-lg-table-cell">GSTIN</th>
                        <th class="text-center d-none d-md-table-cell">PoS</th>
                        <th class="text-end">Taxable</th>
                        <th class="text-end">CGST</th>
                        <th class="text-end">SGST</th>
                        <th class="text-end">IGST</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td>
                                <a href="{{ route('invoices.show', $invoice) }}" class="table-link num">{{ $invoice->invoice_no }}</a>
                                @if ($invoice->is_zero_rated)
                                    <div><span class="badge-soft badge-purple">Zero-rated</span></div>
                                @elseif ($invoice->type === 'credit_note')
                                    <div><span class="badge-soft badge-red">Credit note</span></div>
                                @endif
                            </td>
                            <td class="num">@shortdate($invoice->invoice_date)</td>
                            <td>{{ $invoice->customer?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell num" style="font-size: .78rem;">
                                {{ $invoice->customer?->gstin ?? '—' }}
                            </td>
                            <td class="text-center num d-none d-md-table-cell">{{ $invoice->place_of_supply ?? '—' }}</td>
                            <td class="text-end num">@money($invoice->signed('basic_total'))</td>
                            <td class="text-end num">@money($invoice->signed('cgst_total'))</td>
                            <td class="text-end num">@money($invoice->signed('sgst_total'))</td>
                            <td class="text-end num">@money($invoice->signed('igst_total'))</td>
                            <td class="text-end num fw-650">@money($invoice->signed('grand_total'))</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10">
                                <div class="empty-state">
                                    <i class="bi bi-percent"></i>
                                    <p>No issued invoices in this period.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($invoices->isNotEmpty())
                    <tfoot>
                        <tr style="background: var(--surface-2);">
                            <td colspan="5" class="fw-650 text-end">Period total</td>
                            <td class="text-end num fw-650">@money($totals->taxable ?? 0)</td>
                            <td class="text-end num fw-650">@money($totals->cgst ?? 0)</td>
                            <td class="text-end num fw-650">@money($totals->sgst ?? 0)</td>
                            <td class="text-end num fw-650">@money($totals->igst ?? 0)</td>
                            <td class="text-end num fw-650">@money($totals->total ?? 0)</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if ($invoices->total() > 0)
            <div class="card-body pt-3 no-print">{{ $invoices->links() }}</div>
        @endif
    </div>

    <div class="alert alert-info mt-3 d-flex gap-2 align-items-start no-print">
        <i class="bi bi-info-circle mt-1"></i>
        <div>
            This register is the source for a GSTR-1 filing but is not itself a return.
            Live e-Invoice IRN and QR generation through a GSP is a separately priced add-on,
            and the tax logic needs the client's chartered accountant to sign it off before go-live.
        </div>
    </div>
@endsection
