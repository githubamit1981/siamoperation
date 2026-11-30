@extends('layouts.portal')

@section('title', 'Home')

@section('content')
    <div class="page-head">
        <div><h1>Welcome, {{ explode(' ', auth()->user()->name)[0] }}</h1><p>{{ auth()->user()->vendor?->name }} &mdash; your trips and payments with Example Logistics.</p></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-4"><a href="{{ route('portal.trips', ['show' => 'active']) }}" class="stat-card tone-amber d-block text-reset"><div class="stat-label">Trips in progress</div><div class="stat-value num">{{ $activeTrips }}</div></a></div>
        <div class="col-6 col-lg-4"><a href="{{ route('portal.trips') }}" class="stat-card tone-green d-block text-reset"><div class="stat-label">Trips completed</div><div class="stat-value num">{{ $completed }}</div></a></div>
        <div class="col-12 col-lg-4"><a href="{{ route('portal.bills') }}" class="stat-card tone-blue d-block text-reset"><div class="stat-label">Approved, awaiting payment</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($unpaid) }}</div></a></div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Latest trips</h2><a href="{{ route('portal.trips') }}" class="btn btn-sm btn-outline-secondary">All trips</a></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Vehicle</th><th>Job</th><th>Latest step</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($recent as $trip)
                        <tr>
                            <td class="num fw-650">{{ $trip->displayVehicleNo() }}</td>
                            <td class="num">{{ $trip->job?->job_no }}</td>
                            <td>{{ $trip->currentMilestone()?->name ?? 'Not started' }}</td>
                            <td><span class="badge-soft badge-{{ \App\Support\Format::statusTone($trip->status) }}">{{ ucfirst(str_replace('_', ' ', $trip->status)) }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted-2 py-4">No trips assigned yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
