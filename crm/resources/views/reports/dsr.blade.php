@extends('layouts.app')

@section('title', 'Daily Status Report')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Daily Status Report</h1>
            <p>Where every vehicle stands against its milestone chain, as at {{ \App\Support\Format::dt(now(), 'd M Y H:i') }}.</p>
        </div>
        <div class="d-flex gap-2">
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
                <div class="col-12 col-md-5">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-8 col-md-5 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="include_delivered" value="1"
                               id="include_delivered" @checked(request()->boolean('include_delivered')) data-autosubmit>
                        <label class="form-check-label" for="include_delivered">Include delivered vehicles</label>
                    </div>
                </div>
                <div class="col-4 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.dsr', 'routeName' => 'reports.dsr'])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Job</th>
                        <th class="d-none d-md-table-cell">Project</th>
                        <th>Vehicle</th>
                        <th>Route</th>
                        <th>Current milestone</th>
                        <th class="d-none d-lg-table-cell">Next step</th>
                        <th class="text-center">DC days</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($vehicles as $vehicle)
                        <tr>
                            <td>
                                <span class="num fw-650">{{ $vehicle->job?->job_no }}</span>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $vehicle->job?->customer?->name }}</div>
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $vehicle->job?->project?->name ?? '—' }}
                            </td>
                            <td class="num fw-650">{{ $vehicle->displayVehicleNo() }}</td>
                            <td class="text-muted-2" style="font-size: .78rem;">
                                {{ $vehicle->job?->loadingPoint?->name ?? '—' }}
                                <i class="bi bi-arrow-right mx-1" style="font-size: .68rem;"></i>
                                {{ $vehicle->job?->deliveryPoint?->name ?? '—' }}
                            </td>
                            <td>
                                @php $current = $vehicle->currentMilestone(); @endphp
                                {{ $current?->name ?? 'Not started' }}
                                @if ($current?->actual_date)
                                    <div class="text-muted-2 num" style="font-size: .74rem;">@shortdate($current->actual_date)</div>
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $vehicle->nextMilestone()?->name ?? 'Complete' }}
                            </td>
                            <td class="text-center num">
                                {{ $vehicle->detention?->total_days ?? '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-calendar-check"></i>
                                    <p>Nothing in transit to report.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($vehicles->total() > 0)
            <div class="card-body pt-3 no-print">{{ $vehicles->links() }}</div>
        @endif
    </div>
@endsection
