@extends('layouts.portal')

@section('title', 'Statement')

@section('content')
    <div class="page-head">
        <div><h1>Statement</h1><p>{{ $customer?->name }} &mdash; what has been billed and what you have paid.</p></div>
        <div class="d-flex gap-2 no-print">
            <a data-download data-share href="{{ route('portal.statement', ['from' => $from, 'to' => $to, 'export' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel</a>
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i> Print / save as PDF</button>
        </div>
    </div>

    <form method="GET" class="card mb-3 no-print"><div class="card-body py-3 row g-2 align-items-end">
        <div class="col-6 col-md-3"><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from }}" class="form-control"></div>
        <div class="col-6 col-md-3"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}" class="form-control"></div>
        <div class="col-6 col-md-2 d-grid"><button class="btn btn-primary">Show</button></div>
    </div></form>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="stat-card tone-amber"><div class="stat-label">Opening balance, {{ \Illuminate\Support\Carbon::parse($from)->format('d M Y') }}</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($opening) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">Billed in the period</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($billed) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-green"><div class="stat-label">Paid in the period</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($received) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-{{ $outstanding > 0 ? 'red' : 'green' }}"><div class="stat-label">Outstanding now</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($outstanding) }}</div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header"><h2>Invoices</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Invoice</th><th>Date</th><th class="text-end">Amount</th><th class="text-end">Balance</th></tr></thead>
                        <tbody>
                            @forelse ($invoices as $invoice)
                                <tr>
                                    <td class="num">{{ $invoice->invoice_no }}</td>
                                    <td class="num">@shortdate($invoice->invoice_date)</td>
                                    <td class="text-end num">@money($invoice->signed('grand_total_inr'))</td>
                                    <td class="text-end num fw-650">@money($invoice->signedBalance())</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted-2 py-4">No invoices.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header"><h2>Payments received</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Receipt</th><th>Date</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            @forelse ($receipts as $receipt)
                                <tr>
                                    <td class="num">{{ $receipt->receipt_no }}<div class="text-muted-2" style="font-size: .72rem;">{{ $receipt->mode }}</div></td>
                                    <td class="num">@shortdate($receipt->receipt_date)</td>
                                    <td class="text-end num fw-650">@money($receipt->amount)</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted-2 py-4">No payments recorded.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
