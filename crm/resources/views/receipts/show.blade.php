@extends('layouts.app')

@section('title', $receipt->receipt_no)

@section('content')
    <div class="page-head">
        <div>
            <h1 class="num">{{ $receipt->receipt_no }}</h1>
            <p>
                {{ $receipt->customer?->name }} &middot; @shortdate($receipt->receipt_date)
                @if ($receipt->mode) &middot; {{ $receipt->mode }} @endif
                @if ($receipt->reference_no) &middot; {{ $receipt->reference_no }} @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            @include('partials.email-menu', ['context' => 'receipt', 'model' => $receipt])
            <a href="{{ route('receipts.ledger', $receipt->customer_id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-journal-text me-1"></i> Customer ledger
            </a>
            <a href="{{ route('receipts.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>

    @php
        $allocated = (float) $receipt->allocations->sum('amount');
        $tdsDeducted = (float) $receipt->allocations->sum('tds_amount');
        $unallocated = (float) $receipt->amount - $allocated;
    @endphp

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-green">
                <div class="stat-label">Amount received</div>
                <div class="stat-value num">₹ @money($receipt->amount)</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-blue">
                <div class="stat-label">Allocated</div>
                <div class="stat-value num">₹ @money($allocated)</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-amber">
                <div class="stat-label">On account</div>
                <div class="stat-value num">₹ @money($unallocated)</div>
                <div class="stat-meta">Unapplied balance</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Applied to</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th class="d-none d-md-table-cell">Date</th>
                        <th class="text-end">Invoice total</th>
                        <th class="text-end">Cash applied</th>
                        <th class="text-end">TDS deducted</th>
                        <th class="text-end d-none d-md-table-cell">Balance after</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($receipt->allocations as $allocation)
                        <tr>
                            <td>
                                <a href="{{ route('invoices.show', $allocation->invoice) }}" class="table-link num">
                                    {{ $allocation->invoice?->invoice_no }}
                                </a>
                            </td>
                            <td class="d-none d-md-table-cell num">@shortdate($allocation->invoice?->invoice_date)</td>
                            <td class="text-end num">@money($allocation->invoice?->grand_total)</td>
                            <td class="text-end num fw-650">@money($allocation->amount)</td>
                            <td class="text-end num">{{ (float) $allocation->tds_amount > 0 ? \App\Support\Format::money($allocation->tds_amount) : '-' }}</td>
                            <td class="text-end num d-none d-md-table-cell">@money($allocation->invoice?->balanceDue())</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <div class="empty-state">
                                    <i class="bi bi-wallet2"></i>
                                    <p>Held entirely on account against this customer.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($receipt->remarks)
        <div class="card mt-3">
            <div class="card-header"><h2>Remarks</h2></div>
            <div class="card-body" style="white-space: pre-wrap;">{{ $receipt->remarks }}</div>
        </div>
    @endif
@endsection
