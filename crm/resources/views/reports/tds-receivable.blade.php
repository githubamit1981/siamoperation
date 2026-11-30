@extends('layouts.app')

@section('title', 'TDS receivable')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>TDS receivable</h1>
            <p>Tax deducted by customers when they paid, {{ \App\Support\Format::date($from) }} to {{ \App\Support\Format::date($to) }}. It settled part of each invoice but was not money received; claim it back and match it to Form 26AS.</p>
        </div>
        <div class="d-flex gap-2">
            @can('reports.export')
            <a data-download data-share href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel</a>
            @endcan
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button"><i class="bi bi-printer me-1"></i> Print</button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-3"><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from }}" class="form-control"></div>
                <div class="col-6 col-md-3"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}" class="form-control"></div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button></div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4"><div class="stat-card tone-blue"><div class="stat-label">TDS to claim</div><div class="stat-value num">₹ @money($rows->sum(fn ($a) => (float) $a->tds_amount))</div></div></div>
        <div class="col-6 col-lg-4"><div class="stat-card tone-green"><div class="stat-label">Deductions</div><div class="stat-value num">{{ $rows->count() }}</div></div></div>
        <div class="col-12 col-lg-4"><div class="stat-card tone-amber"><div class="stat-label">Customers</div><div class="stat-value num">{{ $byCustomer->count() }}</div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h2>By customer</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Customer</th><th class="text-end">Deductions</th><th class="text-end">TDS</th></tr></thead>
                        <tbody>
                            @forelse ($byCustomer as $customer)
                                <tr>
                                    <td>{{ $customer['name'] }}<div class="text-muted-2 num" style="font-size: .74rem;">{{ $customer['pan'] ?: 'PAN not on file' }}</div></td>
                                    <td class="text-end num">{{ $customer['count'] }}</td>
                                    <td class="text-end num fw-650">@money($customer['total'])</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted-2 py-4">No TDS was deducted in this period.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h2>Every deduction</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Received</th><th>Customer</th><th>Invoice</th><th class="text-end">TDS</th></tr></thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    <td class="num">@shortdate($row->receipt->receipt_date)<div class="text-muted-2" style="font-size: .74rem;"><a href="{{ route('receipts.show', $row->receipt) }}" class="table-link">{{ $row->receipt->receipt_no }}</a></div></td>
                                    <td>{{ $row->receipt->customer?->name }}</td>
                                    <td class="num">{{ $row->invoice?->invoice_no }}</td>
                                    <td class="text-end num fw-650">@money($row->tds_amount)</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted-2 py-4">Nothing to show.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
