@extends('layouts.app')

@section('title', 'Estimated vs actual cost')

@section('content')
    @php
        $only = request('only');
        $tone = fn (float $v) => $v > 0 ? 'text-danger' : ($v < 0 ? 'text-success' : '');
        $signed = fn (float $v) => ($v > 0 ? '+' : '') . '₹ ' . \App\Support\Format::money($v);
        $variance = round((float) $totals->actual - (float) $totals->estimated, 2);
    @endphp

    <div class="page-head no-print">
        <div>
            <h1>Estimated vs actual cost</h1>
            <p>Each job's up-front estimate against its approved costs before GST. Open a job to add, correct or remove its estimate lines.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('reports.export')
                <a data-download data-share href="{{ route('reports.cost-variance', array_merge(request()->query(), ['export' => 'xlsx'])) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-excel me-1"></i> Excel
                </a>
            @endcan
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button"><i class="bi bi-printer me-1"></i> Print</button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-blue">
                <div class="stat-label">Estimated</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals->estimated) }}</div>
                <div class="stat-meta">{{ number_format((int) $totals->jobs) }} {{ \Illuminate\Support\Str::plural('job', (int) $totals->jobs) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-green">
                <div class="stat-label">Actual (approved)</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals->actual) }}</div>
                <div class="stat-meta">
                    @if ((float) $totals->waiting > 0) + ₹ {{ \App\Support\Format::compactMoney($totals->waiting) }} waiting approval @else Nothing waiting approval @endif
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card {{ $variance > 0 ? 'tone-red' : 'tone-green' }}">
                <div class="stat-label">Variance</div>
                <div class="stat-value num">{{ $variance > 0 ? '+' : '' }}₹ {{ \App\Support\Format::compactMoney($variance) }}</div>
                <div class="stat-meta">{{ $variance > 0 ? 'Over' : 'Within' }} the estimate</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('reports.cost-variance', array_merge(request()->except('page', 'only'), ['only' => 'over'])) }}" class="stat-card tone-amber d-block text-reset">
                <div class="stat-label">Jobs over estimate</div>
                <div class="stat-value num">{{ number_format((int) $totals->over_count) }}</div>
                <div class="stat-meta">Show them</div>
            </a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label" for="q">Search</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Job no or customer">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="only">Show</label>
                    <select id="only" name="only" class="form-select" data-autosubmit>
                        <option value="">All jobs with an estimate</option>
                        <option value="over" @selected($only === 'over')>Over estimate</option>
                        <option value="under" @selected($only === 'under')>Within estimate</option>
                        <option value="none" @selected($only === 'none')>Costs booked, no estimate</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="from">Job date from</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="to">to</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" class="form-control">
                </div>
                <div class="col-12 d-flex gap-2">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                    @if (request()->hasAny(['q', 'only', 'customer_id', 'from', 'to']))
                        <a href="{{ route('reports.cost-variance') }}" class="btn btn-outline-secondary">Clear</a>
                    @endif
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.cost-variance', 'routeName' => 'reports.cost-variance'])
        </div>
    </div>

    @if ($only === 'none')
        <div class="alert alert-info d-flex gap-2 align-items-start">
            <i class="bi bi-info-circle mt-1"></i>
            <div>These jobs have costs booked but no estimate, so there is nothing to judge them against. Open a job and add its estimate lines on the <strong>Cost and Sell</strong> tab.</div>
        </div>
    @endif

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th class="d-none d-md-table-cell">Customer</th>
                        <th class="text-end">Estimated</th>
                        <th class="text-end">Actual</th>
                        <th class="text-end d-none d-lg-table-cell">Waiting</th>
                        <th class="text-end">Variance</th>
                        <th class="text-end d-none d-md-table-cell">%</th>
                        <th class="text-end no-print"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="num fw-650">
                                <a href="{{ route('jobs.show', $row['job']) }}#cost-estimate" class="table-link">{{ $row['job']->job_no }}</a>
                                <div class="text-muted-2 fw-normal" style="font-size: .74rem;">@shortdate($row['job']->job_date)</div>
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .82rem;">{{ $row['job']->customer?->name }}</td>
                            <td class="text-end num">
                                @if ($row['estimated'] > 0) ₹ @money($row['estimated']) @else <span class="badge-soft badge-amber">No estimate</span> @endif
                            </td>
                            <td class="text-end num">₹ @money($row['actual'])</td>
                            <td class="text-end num d-none d-lg-table-cell {{ $row['waiting'] > 0 ? 'text-warning-emphasis' : 'text-muted-2' }}">
                                {{ $row['waiting'] > 0 ? '₹ ' . \App\Support\Format::money($row['waiting']) : '—' }}
                            </td>
                            <td class="text-end num fw-650 {{ $row['estimated'] > 0 ? $tone($row['variance']) : 'text-muted-2' }}">
                                {{ $row['estimated'] > 0 ? $signed($row['variance']) : '—' }}
                                @if ($row['estimated'] > 0 && $row['waiting'] > 0)
                                    <div class="fw-normal {{ $tone($row['projected_variance']) }}" style="font-size: .72rem;" title="If the waiting costs are approved as booked">
                                        projected {{ $signed($row['projected_variance']) }}
                                    </div>
                                @endif
                            </td>
                            <td class="text-end num d-none d-md-table-cell">{{ $row['percent'] !== null ? ($row['percent'] > 0 ? '+' : '') . $row['percent'] . '%' : '—' }}</td>
                            <td class="text-end no-print">
                                <a href="{{ route('jobs.show', $row['job']) }}#cost-estimate" class="btn btn-sm btn-outline-secondary text-nowrap">
                                    <i class="bi bi-pencil"></i><span class="d-none d-md-inline ms-1">{{ $row['estimated'] > 0 ? 'Manage' : 'Add Estimate Cost' }}</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted-2 py-5">
                            {{ $only === 'none' ? 'Every job with costs has an estimate.' : 'No job matches. Estimates are entered on the job\'s Cost and Sell tab.' }}
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->total() > 0)
            <div class="card-body pt-3">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
