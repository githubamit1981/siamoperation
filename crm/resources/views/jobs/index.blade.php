@extends('layouts.app')

@section('title', 'Jobs')

@section('content')
    <div class="page-head">
        <div>
            <h1>Jobs &amp; Bookings</h1>
            <p>{{ number_format($jobs->total()) }} job{{ $jobs->total() === 1 ? '' : 's' }} matching your filters.</p>
        </div>
        <div class="d-flex gap-2">
            @include('partials.excel-button', ['permission' => 'jobs.export'])
            @can('jobs.create')
                <a href="{{ route('jobs.create') }}" class="btn btn-accent">
                    <i class="bi bi-plus-lg me-1"></i> New job
                </a>
            @endcan
        </div>
    </div>

    {{-- My work today: one click to the jobs waiting on each kind of work, with how many. --}}
    @if ($workQueues)
        <div class="card mb-3">
            <div class="card-body py-2">
                <h2 class="fw-650 mb-2" style="font-size: .9rem;"><i class="bi bi-list-check me-1" aria-hidden="true"></i> My work today</h2>
                <div class="d-flex flex-wrap gap-2" role="group" aria-label="Work queues">
                    @foreach ($workQueues as $key => $queue)
                        @php $active = request('work') === $key; @endphp
                        <a href="{{ $active ? route('jobs.index') : route('jobs.index', ['work' => $key]) }}"
                           class="btn btn-sm {{ $active ? 'btn-primary' : 'btn-outline-secondary' }}"
                           @if ($active) aria-current="true" title="Show all jobs again" @endif>
                            <i class="bi bi-{{ $queue['icon'] }} me-1" aria-hidden="true"></i>{{ $queue['label'] }}
                            <span class="badge-soft badge-{{ $queue['count'] ? $queue['tone'] : 'grey' }} ms-1">{{ $queue['count'] }}</span>
                            @if ($active)<i class="bi bi-x-lg ms-1" aria-hidden="true"></i>@endif
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                @if (request('work'))<input type="hidden" name="work" value="{{ request('work') }}">@endif
                <div class="col-12 col-md-6">
                    <label class="form-label" for="q">Search</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control"
                           placeholder="Job no, vehicle, S.B. no, customer">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        <option value="open" @selected(request('status') === 'open')>Open only</option>
                        @foreach (\App\Models\Job::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="mode">Mode</label>
                    <select id="mode" name="mode" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach ($modes as $value => $label)
                            <option value="{{ $value }}" @selected(request('mode') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="shipment_type">Type</label>
                    <select id="shipment_type" name="shipment_type" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        <option value="export" @selected(request('shipment_type') === 'export')>Export</option>
                        <option value="import" @selected(request('shipment_type') === 'import')>Import</option>
                        <option value="domestic" @selected(request('shipment_type') === 'domestic')>Domestic</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select">
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected((string) request('customer_id') === (string) $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label" for="trade_lane_id">Trade lane</label>
                    <select id="trade_lane_id" name="trade_lane_id" class="form-select">
                        <option value="">All lanes</option>
                        @foreach ($lanes as $lane)
                            <option value="{{ $lane->id }}" @selected((string) request('trade_lane_id') === (string) $lane->id)>{{ $lane->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="from">Job date from</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="to">To</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" class="form-control">
                </div>
                <div class="col-12 col-md-2 d-grid d-md-flex gap-2">
                    <button class="btn btn-primary flex-fill" type="submit">
                        <i class="bi bi-funnel me-1"></i> Filter
                    </button>
                    @if (request()->hasAny(['q', 'status', 'mode', 'shipment_type', 'customer_id', 'trade_lane_id', 'from', 'to']))
                        <a href="{{ route('jobs.index') }}" class="btn btn-outline-secondary">Clear</a>
                    @endif
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'jobs', 'routeName' => 'jobs.index', 'savedFilters' => $savedFilters])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job no</th>
                        <th>Customer</th>
                        <th class="d-none d-lg-table-cell">Lane</th>
                        <th class="d-none d-md-table-cell">Mode</th>
                        <th class="text-center d-none d-sm-table-cell">Vehicles</th>
                        <th class="d-none d-xl-table-cell" style="min-width: 130px;">Progress</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($jobs as $job)
                        @php $progress = $job->progressPercent(); @endphp
                        <tr>
                            <td>
                                <a href="{{ route('jobs.show', $job) }}" class="table-link num">{{ $job->job_no }}</a>
                                <div class="mt-1">@include('partials.mode-tag')</div>
                                <div class="text-muted-2" style="font-size: .74rem;">@shortdate($job->job_date)</div>
                            </td>
                            <td>
                                {{ $job->customer?->name ?? '-' }}
                            </td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $job->tradeLane?->name ?? '-' }}
                            </td>
                            <td class="d-none d-md-table-cell">
                                @include('partials.mode-tag', ['withDirection' => false])
                            </td>
                            <td class="text-center num d-none d-sm-table-cell">{{ $job->vehicles->count() }}</td>
                            <td class="d-none d-xl-table-cell">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress progress-slim flex-fill">
                                        <div class="progress-bar" style="width: {{ $progress }}%"></div>
                                    </div>
                                    <span class="num text-muted-2" style="font-size: .74rem;">{{ $progress }}%</span>
                                </div>
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($job->status) }}">
                                    {{ $job->statusLabel() }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button class="icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end">
                                        <a class="dropdown-item" href="{{ route('jobs.show', $job) }}">
                                            <i class="bi bi-eye me-2"></i> Open
                                        </a>
                                        @can('jobs.edit')
                                            @unless ($job->isClosed())
                                                <a class="dropdown-item" href="{{ route('jobs.edit', $job) }}">
                                                    <i class="bi bi-pencil me-2"></i> Edit
                                                </a>
                                            @endunless
                                        @endcan
                                        @if ($job->operation_type === 'road')
                                            @can('lr.create')
                                                @unless ($job->isClosed())
                                                    <a class="dropdown-item" href="{{ route('lr.create', ['job_id' => $job->id]) }}">
                                                        <i class="bi bi-receipt me-2"></i> Add LR
                                                    </a>
                                                @endunless
                                            @endcan
                                        @else
                                            @can('vehicles.create')
                                                <a class="dropdown-item" href="{{ route('vehicles.create', $job) }}">
                                                    <i class="bi bi-truck me-2"></i> Add vehicle
                                                </a>
                                            @endcan
                                        @endif
                                        @can('jobs.delete')
                                            <hr class="dropdown-divider">
                                            <form method="POST" action="{{ route('jobs.destroy', $job) }}"
                                                  data-confirm="Delete job {{ $job->job_no }}?">
                                                @csrf @method('DELETE')
                                                <button class="dropdown-item text-danger" type="submit">
                                                    <i class="bi bi-trash me-2"></i> Delete
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <i class="bi bi-briefcase"></i>
                                    <p>No jobs match these filters.</p>
                                    @can('jobs.create')
                                        <a href="{{ route('jobs.create') }}" class="btn btn-sm btn-primary">Book a job</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($jobs->total() > 0)
            <div class="card-body pt-3">{{ $jobs->links() }}</div>
        @endif
    </div>
@endsection
