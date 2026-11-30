@extends('layouts.app')

@section('title', 'Vehicle Movement Status')

{{--
    Vehicle Movement Status, which also replaced the Milestone Updates page: the same vehicles shown as a table (to follow
    them) or as cards (to update them, easy on a phone). With no view chosen, a phone gets the cards and a wider screen the
    table. Each vehicle opens its milestone entry for anyone who may record milestones.
--}}
@php
    $showTable = $view !== 'cards';
    $showCards = $view !== 'table';
    $byScreen = $view === null;
    $canUpdate = auth()->user()->can('milestones.edit');
    $link = fn ($vehicle) => $canUpdate ? route('milestones.vehicle', $vehicle) : route('jobs.show', $vehicle->job_id);
    $with = fn (array $change) => route('vehicles.board', array_filter(array_merge(request()->only(['q', 'status', 'view', 'sort']), $change), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Vehicle Movement Status</h1>
            <p>Everything on the move, with the last milestone reached. Open a vehicle to record where it has reached.</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <div class="btn-group" role="group" aria-label="View">
                <a href="{{ $with(['view' => 'table']) }}" class="btn btn-sm {{ $view === 'table' ? 'btn-primary' : 'btn-outline-secondary' }}"><i class="bi bi-table me-1"></i> Table</a>
                <a href="{{ $with(['view' => 'cards']) }}" class="btn btn-sm {{ $view === 'cards' ? 'btn-primary' : 'btn-outline-secondary' }}"><i class="bi bi-grid-3x2-gap me-1"></i> Cards</a>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                @if ($view)<input type="hidden" name="view" value="{{ $view }}">@endif
                <div class="col-12 col-md-5">
                    <label class="form-label" for="q">Vehicle or job number</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control" inputmode="search"
                           placeholder="Any part, e.g. 5512, WB23, 2627/0001">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">On the move</option>
                        @foreach (['planned', 'placed', 'loaded', 'in_transit', 'at_border', 'delivered', 'cancelled'] as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ ucfirst(str_replace('_', ' ', $status)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="sort">Sort</label>
                    <select id="sort" name="sort" class="form-select" data-autosubmit>
                        <option value="newest" @selected($sort === 'newest')>Newest first</option>
                        <option value="stale" @selected($sort === 'stale')>Needs update first</option>
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i> Search</button>
                </div>
            </form>
        </div>
    </div>

    @if ($showTable)
        <div class="card {{ $byScreen ? 'd-none d-md-block' : '' }}" data-board-view="table">
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th class="d-none d-md-table-cell">Job / customer</th>
                            <th class="d-none d-lg-table-cell">Transporter</th>
                            <th>Last milestone</th>
                            <th class="d-none d-xl-table-cell" style="min-width: 120px;">Progress</th>
                            <th class="text-end d-none d-lg-table-cell">Detention</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($vehicles as $vehicle)
                            @php
                                $current = $vehicle->currentMilestone();
                                $waiting = $vehicle->daysAtCurrentMilestone();
                                $progress = $vehicle->progressPercent();
                            @endphp
                            <tr>
                                <td>
                                    <span class="num fw-650">{{ $vehicle->displayVehicleNo() }}</span>
                                    <div class="text-muted-2" style="font-size: .74rem;">{{ $vehicle->vehicleType?->name ?? '—' }}</div>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <a href="{{ route('jobs.show', $vehicle->job_id) }}" class="table-link num">{{ $vehicle->job?->job_no }}</a>
                                    <div class="text-muted-2" style="font-size: .74rem;">{{ $vehicle->job?->customer?->name }}</div>
                                </td>
                                <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .82rem;">
                                    {{ $vehicle->transporter?->name ?? '—' }}
                                </td>
                                <td>
                                    {{ $current?->name ?? 'Not started' }}
                                    @if ($current?->actual_date)
                                        <div class="text-muted-2" style="font-size: .74rem;">
                                            @shortdate($current->actual_date)
                                            @if ($waiting !== null && $waiting > 0)
                                                &middot; <span class="{{ $waiting >= 7 ? 'text-danger' : ($waiting >= 3 ? 'text-warning' : '') }}">{{ $waiting }}d ago</span>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td class="d-none d-xl-table-cell">
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress progress-slim flex-fill">
                                            <div class="progress-bar" style="width: {{ $progress }}%"></div>
                                        </div>
                                        <span class="num text-muted-2" style="font-size: .74rem;">{{ $progress }}%</span>
                                    </div>
                                </td>
                                <td class="text-end d-none d-lg-table-cell num">
                                    @if ($vehicle->detention)
                                        ₹ @money($vehicle->detention->billable_total)
                                    @else
                                        <span class="text-muted-2">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge-soft badge-{{ \App\Support\Format::statusTone($vehicle->status) }}">
                                        {{ ucfirst(str_replace('_', ' ', $vehicle->status)) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    @if ($canUpdate)
                                        <a href="{{ route('milestones.vehicle', $vehicle) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-geo-alt"></i><span class="d-none d-md-inline ms-1">Update</span>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">
                                    <div class="empty-state">
                                        <i class="bi bi-truck"></i>
                                        <p>No vehicles match these filters.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($showCards)
        <div class="row g-2 {{ $byScreen ? 'd-md-none' : '' }}" data-board-view="cards">
            @forelse ($vehicles as $vehicle)
                @php
                    $current = $vehicle->currentMilestone();
                    $next = $vehicle->nextMilestone();
                    $waiting = $vehicle->daysAtCurrentMilestone();
                    $progress = $vehicle->progressPercent();
                @endphp
                <div class="col-12 col-md-6 col-xl-4">
                    <a href="{{ $link($vehicle) }}" class="card h-100 text-reset d-block" style="transition: box-shadow .16s ease;">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <div class="num fw-650" style="font-size: 1rem;">{{ $vehicle->displayVehicleNo() }}</div>
                                    <div class="text-muted-2" style="font-size: .76rem;">
                                        {{ $vehicle->job?->job_no }} &middot; {{ $vehicle->job?->customer?->name }}
                                    </div>
                                </div>
                                <div class="text-end">
                                    <span class="badge-soft badge-{{ \App\Support\Format::statusTone($vehicle->status) }}">{{ ucfirst(str_replace('_', ' ', $vehicle->status)) }}</span>
                                    @if ($waiting !== null && $waiting >= 3)
                                        <div><span class="badge-soft badge-{{ $waiting >= 7 ? 'red' : 'amber' }} num mt-1">{{ $waiting }}d</span></div>
                                    @endif
                                </div>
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
                            <i class="bi bi-truck"></i>
                            <p>No vehicles match these filters.</p>
                        </div>
                    </div>
                </div>
            @endforelse
        </div>
    @endif

    @if ($vehicles->total() > 0)
        <div class="mt-3">{{ $vehicles->links() }}</div>
    @endif
@endsection
