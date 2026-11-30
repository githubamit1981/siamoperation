@extends('layouts.app')

@section('title', 'Transporter payments')

@php
    $rupees = fn ($v) => $v === null ? '—' : '₹ ' . number_format((float) $v, 2);
    $unpaid = $byTransporter->sum('unpaid');
    $margin = $all->sum(fn ($r) => (float) $r['margin']);
@endphp

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Transporter payments</h1>
            <p>Every truck's freight, advance, TDS and balance, with its sell and margin, {{ \App\Support\Format::date($from) }} to {{ \App\Support\Format::date($to) }} (by LR date).
               The figures come from each truck's Cost and Sell page and its LR (hamali, surcharge, risk and statistical charges); the sell is the quoted rate until one is entered there. Margin = sell − freight − LR charges.</p>
        </div>
        <div class="d-flex gap-2">
            @can('reports.export')
                <a data-download data-share href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel</a>
                <a data-download data-share href="{{ request()->fullUrlWithQuery(['export' => 'csv', 'page' => null]) }}" class="btn btn-outline-secondary"><i class="bi bi-filetype-csv me-1"></i> CSV</a>
            @endcan
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-2"><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ $from }}" class="form-control"></div>
                <div class="col-6 col-md-2"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}" class="form-control"></div>
                <div class="col-md-3">
                    <label class="form-label" for="transporter_id">Transporter</label>
                    <select id="transporter_id" name="transporter_id" class="form-select">
                        <option value="">All transporters</option>
                        @foreach ($transporters as $transporter)
                            <option value="{{ $transporter->id }}" @selected(request('transporter_id') == $transporter->id)>{{ $transporter->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select">
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2"><label class="form-label" for="job">Job no</label><input id="job" type="search" name="job" value="{{ request('job') }}" class="form-control" placeholder="e.g. SLRE2627"></div>
                <div class="col-md-8 d-flex flex-wrap gap-3">
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="unpaid" name="unpaid" value="1" @checked(request()->boolean('unpaid'))><label class="form-check-label" for="unpaid">Balance not paid yet</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="negative" name="negative" value="1" @checked(request()->boolean('negative'))><label class="form-check-label" for="negative">Margin below zero</label></div>
                </div>
                <div class="col-md-4 d-flex gap-2 justify-content-md-end">
                    <a href="{{ route('reports.transporter-payments') }}" class="btn btn-outline-secondary">Clear</a>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">Trucks</div><div class="stat-value num">{{ $all->count() }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-amber"><div class="stat-label">Freight</div><div class="stat-value num">{{ $rupees($all->sum(fn ($r) => (float) $r['freight'])) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-red"><div class="stat-label">Balance still to pay</div><div class="stat-value num">{{ $rupees($unpaid) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-green"><div class="stat-label">Margin</div><div class="stat-value num {{ $margin < 0 ? 'text-danger' : '' }}">{{ $rupees($margin) }}</div></div></div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h2>Owed to each transporter</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Transporter</th><th class="text-end">Trucks</th><th class="text-end">Freight</th><th class="text-end d-none d-md-table-cell">LR charges</th><th class="text-end d-none d-md-table-cell">Advance paid</th>
                        <th class="text-end d-none d-lg-table-cell">TDS</th><th class="text-end d-none d-lg-table-cell">Debit</th><th class="text-end">Balance unpaid</th><th class="text-end">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($byTransporter as $t)
                        <tr>
                            <td class="fw-650">{{ $t['name'] }}</td>
                            <td class="text-end num">{{ $t['trucks'] }}</td>
                            <td class="text-end num">{{ $rupees($t['freight']) }}</td>
                            <td class="text-end num d-none d-md-table-cell">{{ $t['charges'] ? $rupees($t['charges']) : '—' }}</td>
                            <td class="text-end num d-none d-md-table-cell">{{ $rupees($t['advance']) }}</td>
                            <td class="text-end num d-none d-lg-table-cell">{{ $rupees($t['tds']) }}</td>
                            <td class="text-end num d-none d-lg-table-cell">{{ $rupees($t['debit']) }}</td>
                            <td class="text-end num fw-650">{{ $rupees($t['unpaid']) }}</td>
                            <td class="text-end num {{ $t['margin'] < 0 ? 'text-danger' : '' }}">{{ $rupees($t['margin']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted-2 py-4">No trucks in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Every truck</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>LR / truck</th><th>Job</th><th class="d-none d-md-table-cell">Transporter</th><th class="text-end d-none d-lg-table-cell">Weight</th>
                        <th class="text-end">Freight</th><th class="text-end d-none d-lg-table-cell">LR charges</th><th class="text-end d-none d-xl-table-cell">Advance</th><th class="text-end d-none d-xl-table-cell">TDS</th>
                        <th class="text-end d-none d-md-table-cell">Balance</th><th class="text-end">Sell</th><th class="text-end">Margin</th><th class="d-none d-lg-table-cell">Expense</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td><a href="{{ route('lr.show', $r['lr']) }}" class="table-link num fw-650">{{ $r['lr']->lr_no }}</a>
                                <div class="text-muted-2 num" style="font-size:.74rem;">@shortdate($r['lr']->lr_date) · {{ $r['lr']->vehicle_no ?? '—' }}</div></td>
                            <td>@if ($r['job'])<a href="{{ route('jobs.show', $r['job']) }}#tab-money" class="table-link num">{{ $r['job']->job_no }}</a>@endif
                                <div class="text-muted-2" style="font-size:.74rem;">{{ $r['customer'] }}</div></td>
                            <td class="d-none d-md-table-cell" style="font-size:.84rem;">{{ $r['transporter'] }}@if ($r['vendor_bill_no'])<div class="text-muted-2" style="font-size:.72rem;">Bill {{ $r['vendor_bill_no'] }}</div>@endif</td>
                            <td class="text-end num d-none d-lg-table-cell">{{ $r['weight_mt'] ? rtrim(rtrim(number_format($r['weight_mt'], 3), '0'), '.') . ' MT' : '—' }}</td>
                            <td class="text-end num">{{ $rupees($r['freight']) }}</td>
                            <td class="text-end num d-none d-lg-table-cell" title="Hamali, surcharge, risk and statistical charges on the LR">{{ $r['charges'] ? $rupees($r['charges']) : '—' }}</td>
                            <td class="text-end num d-none d-xl-table-cell">{{ $r['advance'] ? $rupees($r['advance']) : '—' }}</td>
                            <td class="text-end num d-none d-xl-table-cell">{{ $r['tds'] ? $rupees($r['tds']) : '—' }}</td>
                            <td class="text-end num d-none d-md-table-cell">{{ $rupees($r['balance']) }}@if ($r['balance_paid_on'])<div class="text-success" style="font-size:.72rem;">paid @shortdate($r['balance_paid_on'])</div>@endif</td>
                            <td class="text-end num">{{ $rupees($r['sell']) }}@if ($r['sell_source'] === 'quoted')<div class="text-muted-2" style="font-size:.72rem;">as quoted</div>@endif</td>
                            <td class="text-end num fw-650 {{ $r['margin'] !== null && $r['margin'] < 0 ? 'text-danger' : '' }}">{{ $rupees($r['margin']) }}</td>
                            <td class="d-none d-lg-table-cell"><span class="badge-soft badge-{{ ['Approved' => 'green', 'Waiting approval' => 'amber', 'Sent back' => 'red'][$r['expense']] ?? 'grey' }}">{{ $r['expense'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="12" class="text-center text-muted-2 py-4">No trucks match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())
            <div class="card-body border-top">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
