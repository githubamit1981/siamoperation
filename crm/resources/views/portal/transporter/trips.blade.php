@extends('layouts.portal')

@section('title', 'My trips')

@section('content')
    <div class="page-head"><div><h1>My trips</h1><p>Every vehicle of yours that the company has booked.</p></div></div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-6"><label class="form-label" for="q">Search</label><input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Vehicle or LR number"></div>
                <div class="col-8 col-md-4"><label class="form-label" for="show">Show</label><select id="show" name="show" class="form-select" data-autosubmit><option value="">All</option><option value="active" @selected(request('show') === 'active')>In progress</option></select></div>
                <div class="col-4 col-md-2 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i> Find</button></div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Vehicle</th><th>Job</th><th class="d-none d-md-table-cell">Route</th><th>Latest step</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($trips as $trip)
                        <tr>
                            <td class="num fw-650">{{ $trip->displayVehicleNo() }}@if ($trip->lr_no)<div class="text-muted-2" style="font-size: .74rem;">LR {{ $trip->lr_no }}</div>@endif</td>
                            <td class="num">{{ $trip->job?->job_no }}</td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .82rem;">{{ $trip->job?->loadingPoint?->name ?? '—' }} → {{ $trip->job?->deliveryPoint?->name ?? '—' }}</td>
                            <td>{{ $trip->currentMilestone()?->name ?? 'Not started' }}</td>
                            <td><span class="badge-soft badge-{{ \App\Support\Format::statusTone($trip->status) }}">{{ ucfirst(str_replace('_', ' ', $trip->status)) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted-2 py-5">No trips found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body pt-3">{{ $trips->links() }}</div>
    </div>
@endsection
