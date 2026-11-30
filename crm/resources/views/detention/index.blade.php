@extends('layouts.app')

@section('title', 'Detention')

@section('content')
    <div class="page-head">
        <div>
            <h1>Detention</h1>
            <p>Calculated from recorded milestone dates &mdash; the clock runs from the lane's detention start milestone to unloading, counting both end days.</p>
        </div>
        <a href="{{ route('detention.alerts') }}" class="btn btn-accent"><i class="bi bi-bell me-1"></i> Detention alerts</a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-blue">
                <div class="stat-label">Vehicles calculated</div>
                <div class="stat-value num">{{ number_format($vehicleCount) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-green">
                <div class="stat-label">Billable to customers</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totalBillable) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Payable to transporters</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totalPayable) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-amber">
                <div class="stat-label">Detention margin</div>
                <div class="stat-value num {{ $totalMargin < 0 ? 'text-danger' : '' }}">
                    ₹ {{ \App\Support\Format::compactMoney($totalMargin) }}
                </div>
                <div class="stat-meta">
                    {{ $totalBillable > 0 ? round($totalMargin / $totalBillable * 100, 1) : 0 }}% of billable
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label" for="q">Vehicle number</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="only">Show</label>
                    <select id="only" name="only" class="form-select" data-autosubmit>
                        <option value="">All entries</option>
                        <option value="margin_negative" @selected(request('only') === 'margin_negative')>Negative margin only</option>
                        <option value="overridden" @selected(request('only') === 'overridden')>Manually overridden only</option>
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
                        <th>Vehicle</th>
                        <th class="d-none d-lg-table-cell">Job / customer</th>
                        <th class="d-none d-md-table-cell">Clock</th>
                        <th class="text-center">Days</th>
                        <th class="text-center d-none d-md-table-cell">Free</th>
                        <th class="text-end">Payable</th>
                        <th class="text-end">Billable</th>
                        <th class="text-end">Margin</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <td>
                                <span class="num fw-650">{{ $entry->jobVehicle?->displayVehicleNo() }}</span>
                                @if ($entry->is_overridden)
                                    <div><span class="badge-soft badge-purple">Overridden</span></div>
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell">
                                <a href="{{ route('jobs.show', $entry->job_id) }}" class="table-link num">{{ $entry->job?->job_no }}</a>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $entry->job?->customer?->name }}</div>
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .76rem;">
                                @shortdate($entry->clock_start_date) → @shortdate($entry->clock_end_date)
                            </td>
                            <td class="text-center num fw-650">{{ $entry->total_days }}</td>
                            <td class="text-center num d-none d-md-table-cell">{{ $entry->billable_free_days }}</td>
                            <td class="text-end num">₹ @money($entry->payable_total)</td>
                            <td class="text-end num fw-650">₹ @money($entry->billable_total)</td>
                            <td class="text-end num fw-650 {{ $entry->detention_margin < 0 ? 'text-danger' : 'text-success' }}">
                                ₹ @money($entry->detention_margin)
                            </td>
                            <td class="text-end">
                                <a href="{{ route('detention.show', $entry) }}" class="btn btn-sm btn-outline-secondary">Open</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <i class="bi bi-hourglass"></i>
                                    <p>No detention calculated yet. A vehicle needs both its detention start and unloading dates recorded.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($entries->total() > 0)
            <div class="card-body pt-3">{{ $entries->links() }}</div>
        @endif
    </div>
@endsection
