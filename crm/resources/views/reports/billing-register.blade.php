@extends('layouts.app')

@section('title', 'Billing register')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Billing register</h1>
            <p>Invoices raised between {{ \App\Support\Format::date($from) }} and {{ \App\Support\Format::date($to) }}.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Reports
            </a>
        </div>
    </div>

    @php
        $raised = $invoices->sum('grand_total_inr');
        $collected = $invoices->sum('paid_amount');
    @endphp

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-blue">
                <div class="stat-label">Raised (this page)</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($raised) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-green">
                <div class="stat-label">Collected</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($collected) }}</div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="stat-card tone-red">
                <div class="stat-label">Outstanding</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($raised - $collected) }}</div>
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
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button>
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.billing-register', 'routeName' => 'reports.billing-register'])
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
                        <th class="d-none d-lg-table-cell">Job</th>
                        <th class="d-none d-md-table-cell">Entity</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Balance</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}" class="table-link num">{{ $invoice->invoice_no }}</a></td>
                            <td class="num">@shortdate($invoice->invoice_date)</td>
                            <td>{{ $invoice->customer?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell num" style="font-size: .82rem;">{{ $invoice->job?->job_no ?? '—' }}</td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $invoice->billingEntity?->short_code ?? '—' }}
                            </td>
                            <td class="text-end num fw-650">@money($invoice->grand_total_inr)</td>
                            <td class="text-end num">@money($invoice->paid_amount)</td>
                            <td class="text-end num {{ $invoice->balanceDue() > 0 ? 'text-danger fw-650' : '' }}">
                                @money($invoice->balanceDue())
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($invoice->status) }}">
                                    {{ ucfirst(str_replace('_', ' ', $invoice->status)) }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <i class="bi bi-journal-text"></i>
                                    <p>No invoices in this period.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($invoices->total() > 0)
            <div class="card-body pt-3 no-print">{{ $invoices->links() }}</div>
        @endif
    </div>
@endsection
