@extends('layouts.app')

@section('title', 'Billing')

@section('content')
    <div class="page-head">
        <div>
            <h1>Billing</h1>
            <p>Tax invoices, proformas and credit notes, numbered per entity per financial year.</p>
        </div>
        <div class="d-flex gap-2">
            @include('partials.excel-button', ['permission' => 'invoices.export'])
            <a href="{{ route('invoices.ageing') }}" class="btn btn-outline-secondary">
                <i class="bi bi-hourglass me-1"></i> Ageing
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="stat-card tone-red">
                <div class="stat-label">Outstanding</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($stats['outstanding']) }}</div>
                <div class="stat-meta">Issued and not yet settled</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-green">
                <div class="stat-label">Billed this month</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($stats['issuedMonth']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-amber">
                <div class="stat-label">Drafts</div>
                <div class="stat-value num">{{ number_format($stats['draft']) }}</div>
                <div class="stat-meta">Awaiting issue</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label" for="q">Search</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control"
                           placeholder="Invoice no, job no or customer">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (['draft' => 'Draft', 'issued' => 'Issued', 'part_paid' => 'Part paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="type">Type</label>
                    <select id="type" name="type" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (['tax' => 'Tax invoice', 'proforma' => 'Proforma', 'credit_note' => 'Credit note', 'debit_note' => 'Debit note'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="bill_type">Bill type</label>
                    <select id="bill_type" name="bill_type" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected(request('bill_type') == $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-8 col-md-3">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th class="d-none d-lg-table-cell">Job</th>
                        <th class="d-none d-md-table-cell">Date</th>
                        <th class="text-end">Total</th>
                        <th class="text-end d-none d-md-table-cell">Balance</th>
                        <th class="d-none d-lg-table-cell">Ageing</th>
                        <th>Status</th>
                        @if ($canStatement)<th class="text-end"><span class="visually-hidden">Job statement</span></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td>
                                <a href="{{ route('invoices.show', $invoice) }}" class="table-link num">
                                    {{ $invoice->isIssued() || $invoice->status === 'cancelled' ? $invoice->invoice_no : 'Draft' }}
                                </a>
                                <div class="text-muted-2" style="font-size: .74rem;">
                                    {{ ['tax' => 'Tax invoice', 'proforma' => 'Proforma', 'credit_note' => 'Credit note', 'debit_note' => 'Debit note'][$invoice->type] ?? $invoice->type }}@if ($invoice->category) · {{ $invoice->category->name }}@endif
                                    @if ($invoice->is_zero_rated) &middot; zero-rated @endif
                                </div>
                            </td>
                            <td>{{ $invoice->customer?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell num" style="font-size: .82rem;">
                                @if ($invoice->job)
                                    <a href="{{ route('jobs.show', $invoice->job) }}" class="table-link">{{ $invoice->job->job_no }}</a>
                                    {{-- More than one tax invoice on the same job: worth a check that it is not billed twice. --}}
                                    @if (($checks[$invoice->job_id]['invoices'] ?? 0) > 1)
                                        <div><span class="badge-soft badge-red" style="font-size: .7rem;"
                                                   title="This job has {{ $checks[$invoice->job_id]['invoices'] }} tax invoices. Check it is not billed twice.">
                                            {{ $checks[$invoice->job_id]['invoices'] }} invoices on job
                                        </span></div>
                                    @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell num">@shortdate($invoice->invoice_date)</td>
                            <td class="text-end num fw-650">@money($invoice->grand_total)</td>
                            <td class="text-end num d-none d-md-table-cell">@money($invoice->balanceDue())</td>
                            <td class="d-none d-lg-table-cell">
                                @if ($invoice->balanceDue() > 0)
                                    @php $bucket = $invoice->ageingBucket(); @endphp
                                    <span class="badge-soft badge-{{ match ($bucket) {
                                        'Not due' => 'grey', '0-30' => 'blue', '31-60' => 'amber', default => 'red',
                                    } }}">{{ $bucket }}</span>
                                @else
                                    <span class="text-muted-2">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($invoice->status) }}">
                                    {{ ucfirst(str_replace('_', ' ', $invoice->status)) }}
                                </span>
                            </td>
                            @if ($canStatement)
                                <td class="text-end">
                                    @if ($invoice->job_id)
                                        <a href="{{ route('jobs.statement', $invoice->job_id) }}" class="btn btn-sm btn-outline-primary text-nowrap"
                                           title="Whole job: cost sheet, costs, trucks, all invoices, receipts and vendor bills">
                                            <i class="bi bi-journal-text"></i><span class="d-none d-md-inline ms-1">Job statement</span>
                                        </a>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <i class="bi bi-file-earmark-ruled"></i>
                                    <p>No invoices yet. Raise one from a job with an approved cost sheet.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($invoices->total() > 0)
            <div class="card-body pt-3">{{ $invoices->links() }}</div>
        @endif
    </div>
@endsection
