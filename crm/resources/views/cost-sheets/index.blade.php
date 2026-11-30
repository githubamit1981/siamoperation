@extends('layouts.app')

@section('title', 'Cost sheets')

@section('content')
    <div class="page-head">
        <div>
            <h1>Cost sheets</h1>
            <p>Revenue against cost per job, with the Grand Total the client's own sheet computes.</p>
        </div>
        <a href="{{ route('cost-sheets.profitability') }}" class="btn btn-outline-secondary">
            <i class="bi bi-graph-up me-1"></i> Profitability
        </a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-green">
                <div class="stat-label">Revenue</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($stats['revenue']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Cost</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($stats['cost']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-blue">
                <div class="stat-label">Margin</div>
                <div class="stat-value num {{ $stats['margin'] < 0 ? 'text-danger' : '' }}">
                    ₹ {{ \App\Support\Format::compactMoney($stats['margin']) }}
                </div>
                <div class="stat-meta">
                    {{ $stats['revenue'] > 0 ? round($stats['margin'] / $stats['revenue'] * 100, 1) : 0 }}% of revenue
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('cost-sheets.index', ['only' => 'loss']) }}" class="stat-card tone-amber d-block text-reset">
                <div class="stat-label">Loss-making jobs</div>
                <div class="stat-value num">{{ number_format($stats['lossMaking']) }}</div>
                <div class="stat-meta">Exception report</div>
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="q">Job number</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (['draft' => 'Draft', 'approved' => 'Approved', 'locked' => 'Locked'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="only">Show</label>
                    <select id="only" name="only" class="form-select" data-autosubmit>
                        <option value="">All sheets</option>
                        <option value="loss" @selected(request('only') === 'loss')>Loss-making only</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <p class="text-muted-2 mb-2" style="font-size: .82rem;">
        <i class="bi bi-info-circle me-1"></i>
        Revenue, cost and margin are the cost sheet as last built. The checks under each status show what needs a look.
        @if ($canStatement) <strong>Statement</strong> opens the whole job (every cost, truck, invoice, receipt and vendor bill), with Excel and PDF. @endif
    </p>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th>Customer</th>
                        <th class="d-none d-lg-table-cell">Lane</th>
                        <th class="text-center d-none d-md-table-cell">Rev</th>
                        <th class="text-end">Revenue</th>
                        <th class="text-end">Cost</th>
                        <th class="text-end">Margin</th>
                        <th class="text-end d-none d-md-table-cell">%</th>
                        @if ($canStatement)<th class="text-end d-none d-lg-table-cell">Invoiced</th>@endif
                        <th>Status and checks</th>
                        @if ($canStatement)<th class="text-end"><span class="visually-hidden">Statement</span></th>@endif
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sheets as $sheet)
                        @php
                            $c = $checks[$sheet->job_id] ?? null;
                            $invoiced = $c['invoiced'] ?? 0;
                            $toInvoice = round((float) $sheet->revenue_total_inr - $invoiced, 2);
                            $staleSheet = $behind[$sheet->id] ?? false;
                        @endphp
                        <tr>
                            <td>
                                <a href="{{ route('cost-sheets.show', $sheet) }}" class="table-link num">
                                    {{ $sheet->job?->job_no }}
                                </a>
                            </td>
                            <td>{{ $sheet->job?->customer?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $sheet->job?->tradeLane?->name ?? '—' }}
                            </td>
                            <td class="text-center num d-none d-md-table-cell">{{ $sheet->revision }}</td>
                            <td class="text-end num">₹ @money($sheet->revenue_total_inr)</td>
                            <td class="text-end num">₹ @money($sheet->cost_total_inr)</td>
                            <td class="text-end num fw-650 {{ $sheet->grand_total_inr < 0 ? 'text-danger' : 'text-success' }}">
                                ₹ @money($sheet->grand_total_inr)
                            </td>
                            <td class="text-end num d-none d-md-table-cell {{ $sheet->margin_percent < 0 ? 'text-danger' : '' }}">
                                {{ number_format((float) $sheet->margin_percent, 1) }}%
                            </td>
                            @if ($canStatement)
                            {{-- Invoiced before GST against the sheet's revenue: what is left to bill, or billed above it. --}}
                            <td class="text-end num d-none d-lg-table-cell">
                                ₹ @money($invoiced)
                                <div style="font-size: .74rem;">
                                    @if ($invoiced == 0 && $sheet->revenue_total_inr > 0)
                                        <span class="text-muted-2">Not invoiced yet</span>
                                    @elseif ($toInvoice > 1)
                                        <span class="text-warning-emphasis">₹ @money($toInvoice) to invoice</span>
                                    @elseif ($toInvoice < -1)
                                        <span class="text-danger">₹ @money(-$toInvoice) above sheet</span>
                                    @else
                                        <span class="text-success">Fully invoiced</span>
                                    @endif
                                </div>
                            </td>
                            @endif
                            <td>
                                <span class="badge-soft badge-{{ $sheet->status === 'locked' ? 'purple' : \App\Support\Format::statusTone($sheet->status) }}">
                                    {{ ucfirst($sheet->status) }}
                                </span>
                                <div class="d-flex flex-wrap gap-1 mt-1" style="font-size: .72rem;">
                                    @if ($canStatement && ($loss = $billing[$sheet->id] ?? null))
                                        @if (! $loss['blocked'])
                                            <span class="badge-soft badge-green" title="Admin approved billing this job at a loss">
                                                <i class="bi bi-shield-check"></i> Loss billing approved
                                            </span>
                                        @elseif ($loss['pending'])
                                            <span class="badge-soft badge-amber" title="Asked by {{ $loss['pending']->requester?->name }}: {{ $loss['pending']->request_note }}">
                                                <i class="bi bi-hourglass-split"></i> Waiting Admin approval
                                            </span>
                                        @else
                                            <span class="badge-soft badge-red" title="Negative margin: a tax invoice needs Admin approval">
                                                <i class="bi bi-shield-exclamation"></i> Billing needs Admin approval
                                            </span>
                                        @endif
                                    @endif
                                    @if ($staleSheet)
                                        <span class="badge-soft badge-amber" title="Costs, trucks or detention on the job changed after this sheet was built. Rebuild it to bring the figures up to date.">
                                            <i class="bi bi-exclamation-triangle"></i> Costs changed, rebuild
                                        </span>
                                    @endif
                                    @if (($c['cost_waiting'] ?? 0) > 0)
                                        <span class="badge-soft badge-amber" title="Costs booked on the job but not yet approved; they are not in this sheet.">
                                            ₹ @money($c['cost_waiting']) cost awaiting approval
                                        </span>
                                    @endif
                                    @if ($canStatement && ($c['invoices'] ?? 0) > 1)
                                        <span class="badge-soft badge-red" title="More than one tax invoice on this job. Check it is not billed twice.">
                                            {{ $c['invoices'] }} invoices on job
                                        </span>
                                    @endif
                                    @if ($canStatement && ($c['to_collect'] ?? 0) > 0)
                                        <span class="badge-soft badge-blue" title="Invoiced and not yet received.">₹ @money($c['to_collect']) to collect</span>
                                    @endif
                                </div>
                            </td>
                            @if ($canStatement)
                                <td class="text-end">
                                    <a href="{{ route('jobs.statement', $sheet->job_id) }}" class="btn btn-sm btn-outline-primary text-nowrap"
                                       title="Whole job: costs, trucks, invoices, receipts and vendor bills">
                                        <i class="bi bi-journal-text"></i><span class="d-none d-md-inline ms-1">Statement</span>
                                    </a>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11">
                                <div class="empty-state">
                                    <i class="bi bi-calculator"></i>
                                    <p>No cost sheets yet. Build one from a job.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($sheets->total() > 0)
            <div class="card-body pt-3">{{ $sheets->links() }}</div>
        @endif
    </div>
@endsection
