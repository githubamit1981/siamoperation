@extends('layouts.app')

@section('title', 'Master ' . $master->master_no)

@section('content')
    <div class="page-head">
        <div>
            <h1 class="num">{{ $master->master_no }}</h1>
            <p>{{ \App\Models\MasterShipment::MODES[$master->mode] }} master &middot; {{ $master->carrier_name ?: 'carrier not set' }} &middot; {{ trim($master->vessel_name . ' ' . $master->voyage_no) ?: 'vessel / flight not set' }}
                &middot; <span class="badge-soft badge-{{ ['open' => 'blue', 'departed' => 'amber', 'arrived' => 'green', 'closed' => 'grey'][$master->status] ?? 'grey' }}">{{ $master->statusLabel() }}</span></p>
        </div>
        <div class="d-flex gap-2">
            @can('jobs.edit')<a href="{{ route('master-shipments.edit', $master) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i> Edit</a>@endcan
            @can('jobs.delete')
                @if ($totals['houses'] === 0)
                    <form method="POST" action="{{ route('master-shipments.destroy', $master) }}" data-confirm="Delete this master?">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash me-1"></i> Delete</button></form>
                @endif
            @endcan
            <a href="{{ route('master-shipments.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> All masters</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">House shipments</div><div class="stat-value num">{{ $totals['houses'] }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-green"><div class="stat-label">Packages</div><div class="stat-value num">{{ number_format($totals['packages']) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-amber"><div class="stat-label">Gross weight</div><div class="stat-value num">{{ rtrim(rtrim(number_format($totals['weight'], 3), '0'), '.') ?: '0' }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">Volume (cbm)</div><div class="stat-value num">{{ rtrim(rtrim(number_format($totals['volume'], 3), '0'), '.') ?: '0' }}</div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h2>House shipments</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Job</th><th class="d-none d-md-table-cell">House bill</th><th class="text-end">Weight</th><th class="text-end d-none d-md-table-cell">Pkgs</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($master->jobs as $job)
                                <tr>
                                    <td><a href="{{ route('jobs.show', $job) }}" class="table-link fw-650 num">{{ $job->job_no }}</a><div class="text-muted-2" style="font-size: .74rem;">{{ $job->customer?->name }} &middot; {{ ucfirst($job->shipment_type) }}</div></td>
                                    <td class="d-none d-md-table-cell num">{{ $job->hbl_awb_cn_no ?: '-' }}</td>
                                    <td class="text-end num">{{ $job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') : '-' }}</td>
                                    <td class="text-end num d-none d-md-table-cell">{{ $job->no_of_packages ?? '-' }}</td>
                                    <td class="text-end">
                                        @can('jobs.edit')
                                            <form method="POST" action="{{ route('master-shipments.detach', [$master, $job]) }}" data-confirm="Take {{ $job->job_no }} off this master?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary" type="submit">Remove</button></form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted-2 py-4">No house shipments under this master yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            @can('jobs.edit')
                <form method="POST" action="{{ route('master-shipments.attach', $master) }}" class="card mb-3">
                    @csrf
                    <div class="card-header"><h2>Add a house shipment</h2></div>
                    <div class="card-body">
                        <label class="form-label" for="a-job">{{ \App\Models\MasterShipment::MODES[$master->mode] }} job</label>
                        <select id="a-job" name="job_id" class="form-select" required>
                            <option value="">Select</option>
                            @foreach ($eligible as $job)<option value="{{ $job->id }}">{{ $job->job_no }} &middot; {{ $job->customer?->name }}</option>@endforeach
                        </select>
                        <div class="form-text">Only {{ $master->mode }} jobs that are not already under a master are listed.</div>
                    </div>
                    <div class="card-footer text-end"><button class="btn btn-primary" type="submit">Add</button></div>
                </form>
            @endcan

            <div class="card">
                <div class="card-header"><h2>Master details</h2></div>
                <dl class="mb-0 p-3" style="font-size: .88rem;">
                    <dt>Route</dt><dd>{{ $master->portOfLoading?->name ?: '-' }} &rarr; {{ $master->portOfDischarge?->name ?: '-' }}</dd>
                    <dt>ETD / ETA</dt><dd class="num">{{ $master->etd ? \App\Support\Format::date($master->etd) : '-' }} / {{ $master->eta ? \App\Support\Format::date($master->eta) : '-' }}</dd>
                    <dt>Cut-off</dt><dd class="num">{{ $master->cut_off_on ? \App\Support\Format::date($master->cut_off_on) : '-' }}</dd>
                    @if ($master->remarks)<dt>Remarks</dt><dd>{{ $master->remarks }}</dd>@endif
                </dl>
            </div>
        </div>
    </div>
@endsection
