@extends('layouts.app')

@section('title', $closed ? 'Closed jobs' : 'Open jobs')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>{{ $closed ? 'Closed' : 'Open' }} jobs register</h1>
            <p>{{ number_format($jobs->total()) }} job{{ $jobs->total() === 1 ? '' : 's' }}.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('reports.jobs-register', ['register' => $closed ? 'open' : 'closed']) }}"
               class="btn btn-outline-secondary">
                Show {{ $closed ? 'open' : 'closed' }} jobs
            </a>
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Reports
            </a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="register" value="{{ $closed ? 'closed' : 'open' }}">
                <div class="col-12 col-md-3">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="trade_lane_id">Lane</label>
                    <select id="trade_lane_id" name="trade_lane_id" class="form-select" data-autosubmit>
                        <option value="">All lanes</option>
                        @foreach ($lanes as $lane)
                            <option value="{{ $lane->id }}" @selected(request('trade_lane_id') == $lane->id)>{{ $lane->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2"><label class="form-label" for="from">Booked from</label><input id="from" type="date" name="from" value="{{ request('from') }}" class="form-control"></div>
                <div class="col-6 col-md-2"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}" class="form-control"></div>
                <div class="col-12 col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button></div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.jobs-register', 'routeName' => 'reports.jobs-register'])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job no</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th class="d-none d-lg-table-cell">Lane</th>
                        <th>Mode</th>
                        <th class="text-center">Vehicles</th>
                        <th class="text-center d-none d-md-table-cell">Progress</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($jobs as $job)
                        <tr>
                            <td><a href="{{ route('jobs.show', $job) }}" class="table-link num">{{ $job->job_no }}</a></td>
                            <td class="num">@shortdate($job->job_date)</td>
                            <td>{{ $job->customer?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $job->tradeLane?->name ?? '—' }}
                            </td>
                            <td><span class="badge-soft badge-grey">{{ $job->modeLabel() }}</span></td>
                            <td class="text-center num">{{ $job->vehicles->count() }}</td>
                            <td class="text-center num d-none d-md-table-cell">{{ $job->progressPercent() }}%</td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($job->status) }}">
                                    {{ $job->statusLabel() }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <i class="bi bi-folder2-open"></i>
                                    <p>No {{ $closed ? 'closed' : 'open' }} jobs.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($jobs->total() > 0)
            <div class="card-body pt-3 no-print">{{ $jobs->links() }}</div>
        @endif
    </div>
@endsection
