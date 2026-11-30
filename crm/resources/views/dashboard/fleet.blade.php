{{-- Vehicles that have stopped moving, and vehicle/driver paperwork about to lapse --}}
<div class="card h-100">
    <div class="card-header">
        <h2><i class="bi bi-truck me-1"></i> On the road</h2>
        <span class="text-muted-2" style="font-size: .76rem;">Held up 3+ days, and paperwork due</span>
    </div>

    @if ($stuckVehicles->isEmpty() && $paperwork->isEmpty())
        <div class="card-body text-muted-2 d-flex gap-2 align-items-center"><i class="bi bi-check-circle text-success"></i> No vehicle is held up and no paperwork is due.</div>
    @endif

    @if ($stuckVehicles->isNotEmpty())
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Vehicle</th>
                        <th class="d-none d-md-table-cell">Job</th>
                        <th class="d-none d-sm-table-cell">Stopped at</th>
                        <th class="text-end">Waiting</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($stuckVehicles as $vehicle)
                        <tr>
                            <td class="num fw-650">{{ $vehicle->displayVehicleNo() }}</td>
                            <td class="d-none d-md-table-cell">
                                <a href="{{ route('jobs.show', $vehicle->job_id) }}" class="table-link num">{{ $vehicle->job?->job_no }}</a>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $vehicle->job?->customer?->name ?? '-' }}</div>
                            </td>
                            <td class="d-none d-sm-table-cell">{{ $vehicle->currentMilestone()?->name ?? 'Not started' }}</td>
                            <td class="text-end"><span class="badge-soft badge-{{ $vehicle->stuck_days >= 7 ? 'red' : 'amber' }} num">{{ $vehicle->stuck_days }}d</span></td>
                            <td class="text-end">
                                @can('milestones.edit')
                                    <a href="{{ route('milestones.vehicle', $vehicle) }}" class="btn btn-sm btn-outline-secondary">Update</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($paperwork->isNotEmpty())
        <div class="dash-sub">Vehicle and driver paperwork</div>
        <div class="list-group list-group-flush">
            @foreach ($paperwork as $item)
                <a href="{{ route('fleet.expiry', ['days' => 30]) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                    <span class="num fw-650">{{ $item['who'] }}</span>
                    <span class="text-muted-2">{{ $item['what'] }}</span>
                    <span class="ms-auto badge-soft badge-{{ $item['days'] < 0 ? 'red' : ($item['days'] <= 15 ? 'amber' : 'grey') }}">
                        {{ $item['days'] < 0 ? 'expired ' . abs($item['days']) . 'd ago' : ($item['days'] === 0 ? 'expires today' : 'in ' . $item['days'] . 'd') }}
                    </span>
                </a>
            @endforeach
        </div>
    @endif
</div>
