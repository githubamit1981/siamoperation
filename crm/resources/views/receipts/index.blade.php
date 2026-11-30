@extends('layouts.app')

@section('title', 'Receipts')

@section('content')
    <div class="page-head">
        <div>
            <h1>Receipts</h1>
            <p>Money in from customers, allocated against open invoices.</p>
        </div>
        <div class="d-flex gap-2">
            @include('partials.excel-button', ['permission' => 'receipts.export'])
            @can('receipts.create')
                <a href="{{ route('receipts.create') }}" class="btn btn-accent">
                    <i class="bi bi-plus-lg me-1"></i> Record a receipt
                </a>
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="stat-card tone-green">
                <div class="stat-label">Collected this month</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($monthTotal) }}</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="q">Reference / UTR</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div class="col-8 col-md-5">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-3 d-grid">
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
                        <th>Receipt</th>
                        <th>Customer</th>
                        <th class="d-none d-md-table-cell">Date</th>
                        <th class="d-none d-lg-table-cell">Mode</th>
                        <th class="d-none d-lg-table-cell">Reference</th>
                        <th class="text-end">Amount</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($receipts as $receipt)
                        <tr>
                            <td><a href="{{ route('receipts.show', $receipt) }}" class="table-link num">{{ $receipt->receipt_no }}</a></td>
                            <td>{{ $receipt->customer?->name ?? '—' }}</td>
                            <td class="d-none d-md-table-cell num">@shortdate($receipt->receipt_date)</td>
                            <td class="d-none d-lg-table-cell">
                                @if ($receipt->mode)
                                    <span class="badge-soft badge-grey">{{ $receipt->mode }}</span>
                                @else — @endif
                            </td>
                            <td class="d-none d-lg-table-cell num" style="font-size: .82rem;">{{ $receipt->reference_no ?? '—' }}</td>
                            <td class="text-end num fw-650">₹ @money($receipt->amount)</td>
                            <td class="text-end">
                                <a href="{{ route('receipts.ledger', $receipt->customer_id) }}"
                                   class="btn btn-sm btn-outline-secondary">Ledger</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-wallet2"></i>
                                    <p>No receipts recorded.</p>
                                    @can('receipts.create')
                                        <a href="{{ route('receipts.create') }}" class="btn btn-sm btn-primary">Record the first one</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($receipts->total() > 0)
            <div class="card-body pt-3">{{ $receipts->links() }}</div>
        @endif
    </div>
@endsection
