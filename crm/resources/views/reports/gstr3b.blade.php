@extends('layouts.app')

@section('title', 'GSTR-3B summary')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>GSTR-3B summary</h1>
            <p>{{ \App\Support\Format::date($from) }} to {{ \App\Support\Format::date($to) }} &middot; {{ $summary['invoices'] }} issued {{ \Illuminate\Support\Str::plural('document', $summary['invoices']) }}.</p>
        </div>
        <div class="d-flex gap-2">
            @can('reports.export')
                <a data-download data-share href="{{ route('reports.gstr3b', array_merge(request()->query(), ['export' => 'csv'])) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i> CSV
                </a>
                <a data-download data-share href="{{ route('reports.gstr3b', array_merge(request()->query(), ['export' => 'xlsx'])) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-excel me-1"></i> Excel
                </a>
            @endcan
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button"><i class="bi bi-printer me-1"></i> Print</button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="alert alert-warning d-flex gap-2 align-items-start" role="note">
        <i class="bi bi-exclamation-triangle mt-1"></i>
        <div>
            <strong>A working summary, not a return.</strong>
            It adds up what has been booked. Your CA must confirm the treatment of reverse charge, blocked credits, place of supply and the set-off between IGST, CGST and SGST before anything is filed.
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
                    <label class="form-label" for="billing_entity_id">Company</label>
                    <select id="billing_entity_id" name="billing_entity_id" class="form-select" data-autosubmit>
                        <option value="">All companies</option>
                        @foreach ($entities as $entity)
                            <option value="{{ $entity->id }}" @selected(request('billing_entity_id') == $entity->id)>{{ $entity->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button>
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.gstr3b', 'routeName' => 'reports.gstr3b'])
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h2>Outward supplies (table 3.1)</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Nature of supply</th><th class="text-end">Taxable value</th><th class="text-end">IGST</th><th class="text-end">CGST</th><th class="text-end">SGST</th></tr>
                </thead>
                <tbody>
                    @foreach ($summary['outward'] as $row)
                        <tr>
                            <td>{{ $row['label'] }}</td>
                            <td class="text-end num">@money($row['taxable'])</td>
                            <td class="text-end num">@money($row['igst'])</td>
                            <td class="text-end num">@money($row['cgst'])</td>
                            <td class="text-end num">@money($row['sgst'])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-body pt-2 text-muted-2" style="font-size: .8rem;">Credit notes are deducted and debit notes added, at the exchange rate on each line.</div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h2>Input tax credit (table 4A)</h2></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-6 fw-normal text-muted-2">IGST</dt><dd class="col-6 text-end num">₹ @money($summary['itc']['igst'])</dd>
                        <dt class="col-6 fw-normal text-muted-2">CGST</dt><dd class="col-6 text-end num">₹ @money($summary['itc']['cgst'])</dd>
                        <dt class="col-6 fw-normal text-muted-2">SGST</dt><dd class="col-6 text-end num">₹ @money($summary['itc']['sgst'])</dd>
                    </dl>
                    <div class="text-muted-2 mt-2" style="font-size: .8rem;">From {{ $summary['itc']['bills'] }} approved {{ \Illuminate\Support\Str::plural('expense', $summary['itc']['bills']) }} in the period that carry tax. Eligibility is not tested.</div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h2>Reverse charge on purchases (3.1d)</h2></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-6 fw-normal text-muted-2">Taxable value</dt><dd class="col-6 text-end num">₹ @money($summary['rcm_inward']['taxable'])</dd>
                        <dt class="col-6 fw-normal text-muted-2">Tax payable</dt><dd class="col-6 text-end num">₹ @money($summary['rcm_inward']['tax'])</dd>
                    </dl>
                    <div class="text-muted-2 mt-2" style="font-size: .8rem;">From {{ $summary['rcm_inward']['entries'] }} approved {{ \Illuminate\Support\Str::plural('expense', $summary['rcm_inward']['entries']) }} marked reverse charge.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header"><h2>Indicative net output tax</h2></div>
        <div class="card-body">
            <div class="row text-center">
                @foreach (['igst' => 'IGST', 'cgst' => 'CGST', 'sgst' => 'SGST'] as $key => $label)
                    <div class="col-4">
                        <div class="text-muted-2" style="font-size: .8rem;">{{ $label }}</div>
                        <div class="fs-5 fw-650 num {{ $summary['liability'][$key] < 0 ? 'text-success' : '' }}">₹ @money($summary['liability'][$key])</div>
                    </div>
                @endforeach
            </div>
            <div class="text-muted-2 mt-3" style="font-size: .8rem;">Ordinary taxable outward supplies less credit, head by head. A bracketed figure is credit carried forward. It ignores cross-head set-off and blocked credits.</div>
        </div>
    </div>
@endsection
