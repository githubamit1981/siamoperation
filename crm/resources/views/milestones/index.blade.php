@extends('layouts.app')

@section('title', 'Milestone updates')

@section('content')
    <div class="page-head">
        <div>
            <h1>Milestone updates</h1>
            <p>Pick a vehicle and record where it has reached. Oldest updates first.</p>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="d-flex gap-2">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control"
                       placeholder="Search vehicle number" inputmode="search">
                <button class="btn btn-primary" type="submit"><i class="bi bi-search"></i></button>
            </form>
        </div>
    </div>

    <div class="row g-2">
        @forelse ($vehicles as $vehicle)
            @php
                $current = $vehicle->currentMilestone();
                $next = $vehicle->nextMilestone();
                $waiting = $vehicle->daysAtCurrentMilestone();
                $progress = $vehicle->progressPercent();
            @endphp
            <div class="col-12 col-md-6 col-xl-4">
                <a href="{{ route('milestones.vehicle', $vehicle) }}" class="card h-100 text-reset d-block"
                   style="transition: box-shadow .16s ease;">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="num fw-650" style="font-size: 1rem;">{{ $vehicle->displayVehicleNo() }}</div>
                                <div class="text-muted-2" style="font-size: .76rem;">
                                    {{ $vehicle->job?->job_no }} &middot; {{ $vehicle->job?->customer?->name }}
                                </div>
                            </div>
                            @if ($waiting !== null && $waiting >= 3)
                                <span class="badge-soft badge-{{ $waiting >= 7 ? 'red' : 'amber' }} num">{{ $waiting }}d</span>
                            @endif
                        </div>

                        <div class="progress progress-slim mb-2">
                            <div class="progress-bar" style="width: {{ $progress }}%"></div>
                        </div>

                        <div style="font-size: .8rem;">
                            <div class="text-muted-2">Done: <span style="color: var(--text);">{{ $current?->name ?? 'nothing yet' }}</span></div>
                            <div class="text-muted-2">Next: <span class="fw-650" style="color: var(--siam-red);">{{ $next?->name ?? 'chain complete' }}</span></div>
                        </div>
                    </div>
                </a>
            </div>
        @empty
            <div class="col-12">
                <div class="card">
                    <div class="empty-state">
                        <i class="bi bi-geo-alt"></i>
                        <p>Nothing awaiting a milestone update.</p>
                    </div>
                </div>
            </div>
        @endforelse
    </div>

    @if ($vehicles->total() > 0)
        <div class="mt-3">{{ $vehicles->links() }}</div>
    @endif
@endsection
