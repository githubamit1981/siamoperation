@extends('layouts.portal')

@section('title', 'My shipments')

@php use App\Support\CustomerView; @endphp

@section('content')
    <div class="page-head">
        <div><h1>My shipments</h1><p>Every shipment booked for you, and where each truck, container or wagon is.</p></div>
        <a data-download data-share href="{{ route('portal.jobs', request()->query() + ['export' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Download Excel</a>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4"><label class="form-label" for="q">Search</label><input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Job, order, LR, vehicle / container, SB or BE no"></div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="show">Show</label>
                    <select id="show" name="show" class="form-select">
                        <option value="">All</option>
                        <option value="open" @selected(request('show') === 'open')>In progress</option>
                        <option value="done" @selected(request('show') === 'done')>Delivered</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="mode">Mode</label>
                    <select id="mode" name="mode" class="form-select">
                        <option value="">All</option>
                        @foreach (['road' => 'Road', 'sea' => 'Sea', 'air' => 'Air', 'rail' => 'Rail'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('mode') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-1"><label class="form-label" for="from">From</label><input id="from" type="date" name="from" value="{{ request('from') }}" class="form-control"></div>
                <div class="col-6 col-md-1"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}" class="form-control"></div>
                <div class="col-12 col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i> Find</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Shipment</th><th>Date</th><th class="d-none d-md-table-cell">Route</th><th class="text-center">Units</th><th class="d-none d-lg-table-cell">Latest</th><th>Stage</th></tr></thead>
                <tbody>
                    @forelse ($jobs as $job)
                        @php
                            $units = $job->vehicles->where('status', '!=', 'cancelled');
                            $latest = $units->map(fn ($u) => CustomerView::lastStep($u))->filter()->sortBy(fn ($m) => $m->actual_date)->last();
                            $late = $units->filter(fn ($u) => CustomerView::isDelayed($u))->count();
                        @endphp
                        <tr>
                            <td><a href="{{ route('portal.job', $job->id) }}" class="table-link num">{{ $job->job_no }}</a>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $job->modeLabel() }}, {{ $job->shipment_type }}@if ($job->customer_order_no) &middot; order {{ $job->customer_order_no }}@endif</div></td>
                            <td class="num">@shortdate($job->job_date)</td>
                            <td class="d-none d-md-table-cell" style="font-size: .84rem;">{{ $job->loadingPoint?->name ?? '—' }} → {{ $job->deliveryPoint?->name ?? '—' }}</td>
                            <td class="text-center num">{{ $units->count() }}</td>
                            <td class="d-none d-lg-table-cell" style="font-size:.84rem;">{{ $latest?->name ?? '—' }}@if ($latest) <span class="text-muted-2 num">{{ $latest->actual_date->format('d M') }}</span>@endif
                                @if ($late)<div class="text-danger" style="font-size:.74rem;"><i class="bi bi-hourglass-split"></i> {{ $late }} behind schedule</div>@endif</td>
                            <td><span class="badge-soft badge-{{ CustomerView::stageTone($job) }}">{{ CustomerView::stageLabel($job) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">No shipments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body pt-3">{{ $jobs->links() }}</div>
    </div>
@endsection
