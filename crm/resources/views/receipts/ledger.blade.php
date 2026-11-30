@extends('layouts.app')

@section('title', $customer->name . ' — ledger')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>{{ $customer->name }}</h1>
            <p>Outstanding statement &middot; credit limit ₹ {{ \App\Support\Format::compactMoney($customer->credit_limit) }},
               {{ $customer->credit_days }} days</p>
        </div>
        <div class="d-flex gap-2">
            @include('partials.email-menu', ['context' => 'customer', 'model' => $customer, 'label' => 'Email statement'])
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('receipts.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-blue">
                <div class="stat-label">Billed</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($billed) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-green">
                <div class="stat-label">Collected</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($collected) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-red">
                <div class="stat-label">Outstanding</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($outstanding) }}</div>
                @if ($customer->credit_limit > 0 && $outstanding > $customer->credit_limit)
                    <div class="stat-meta text-danger">Over the credit limit</div>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h2>Invoices</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Invoice</th>
                                <th class="d-none d-md-table-cell">Job</th>
                                <th>Date</th>
                                <th class="text-end">Total</th>
                                <th class="text-end">Paid</th>
                                <th class="text-end">Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($invoices as $invoice)
                                <tr>
                                    <td><a href="{{ route('invoices.show', $invoice) }}" class="table-link num">{{ $invoice->invoice_no }}</a></td>
                                    <td class="d-none d-md-table-cell num" style="font-size: .8rem;">{{ $invoice->job?->job_no ?? '—' }}</td>
                                    <td class="num">@shortdate($invoice->invoice_date)</td>
                                    <td class="text-end num">@money($invoice->grand_total_inr)</td>
                                    <td class="text-end num">@money($invoice->paid_amount)</td>
                                    <td class="text-end num fw-650 {{ $invoice->balanceDue() > 0 ? 'text-danger' : '' }}">
                                        @money($invoice->balanceDue())
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted-2 py-4">No invoices.</td></tr>
                            @endforelse
                        </tbody>
                        @if ($invoices->isNotEmpty())
                            <tfoot>
                                <tr style="background: var(--surface-2);">
                                    <td colspan="3" class="fw-650">Total</td>
                                    <td class="text-end num fw-650">@money($billed)</td>
                                    <td class="text-end num fw-650">@money($collected)</td>
                                    <td class="text-end num fw-650">@money($outstanding)</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h2>Receipts</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Receipt</th><th>Date</th><th class="text-end">Amount</th></tr>
                        </thead>
                        <tbody>
                            @forelse ($receipts as $receipt)
                                <tr>
                                    <td>
                                        <a href="{{ route('receipts.show', $receipt) }}" class="table-link num">{{ $receipt->receipt_no }}</a>
                                        <div class="text-muted-2" style="font-size: .72rem;">{{ $receipt->mode }}</div>
                                    </td>
                                    <td class="num">@shortdate($receipt->receipt_date)</td>
                                    <td class="text-end num fw-650">@money($receipt->amount)</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted-2 py-4">No receipts.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
