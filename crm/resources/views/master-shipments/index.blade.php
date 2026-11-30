@extends('layouts.app')

@section('title', 'Master [Sea/Air/Rail]')

@section('content')
    <div class="page-head">
        <div>
            <h1>Master <span class="text-muted-2" style="font-size: .6em; font-weight: 500;">[Sea/Air/Rail]</span></h1>
            <p>The carrier's master bill (MBL / MAWB) and the house shipments of different shippers that travel under it.</p>
        </div>
        <div class="d-flex gap-2">
            {{-- Opened from the Sea / Air / Rail area of Global Master Data. --}}
            <a href="{{ route('masters.index') }}" class="btn btn-outline-secondary"><i class="bi bi-grid me-1"></i> All masters</a>
            @can('jobs.create')
                <a href="{{ route('master-shipments.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i> New master</a>
            @endcan
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <form method="GET" class="d-flex flex-wrap gap-2 align-items-center">
                <label class="visually-hidden" for="f-q">Search</label>
                <input id="f-q" name="q" value="{{ request('q') }}" class="form-control form-control-sm" style="max-width: 220px;" placeholder="Master no or vessel">
                <label class="visually-hidden" for="f-mode">Mode</label>
                <select id="f-mode" name="mode" class="form-select form-select-sm" style="max-width: 140px;" data-autosubmit>
                    <option value="">All modes</option>
                    @foreach (\App\Models\MasterShipment::MODES as $key => $label)<option value="{{ $key }}" @selected(request('mode') === $key)>{{ $label }}</option>@endforeach
                </select>
                <label class="visually-hidden" for="f-status">Status</label>
                <select id="f-status" name="status" class="form-select form-select-sm" style="max-width: 150px;" data-autosubmit>
                    <option value="">All statuses</option>
                    @foreach (\App\Models\MasterShipment::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
                </select>
                <button class="btn btn-sm btn-outline-secondary" type="submit">Search</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Master no</th><th class="d-none d-md-table-cell">Carrier / vessel</th><th class="d-none d-lg-table-cell">Route</th><th>ETD / ETA</th><th class="text-center">Houses</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($rows as $m)
                        <tr>
                            <td><a href="{{ route('master-shipments.show', $m) }}" class="table-link fw-650 num">{{ $m->master_no }}</a><div class="text-muted-2" style="font-size: .74rem;">{{ \App\Models\MasterShipment::MODES[$m->mode] }}</div></td>
                            <td class="d-none d-md-table-cell">{{ $m->carrier_name ?: '-' }}<div class="text-muted-2" style="font-size: .74rem;">{{ trim($m->vessel_name . ' ' . $m->voyage_no) }}</div></td>
                            <td class="d-none d-lg-table-cell">{{ $m->portOfLoading?->name ?: '-' }} &rarr; {{ $m->portOfDischarge?->name ?: '-' }}</td>
                            <td class="num">{{ $m->etd ? \App\Support\Format::date($m->etd) : '-' }}<div class="text-muted-2" style="font-size: .74rem;">{{ $m->eta ? \App\Support\Format::date($m->eta) : '-' }}</div></td>
                            <td class="text-center num">{{ $m->jobs_count }}</td>
                            <td><span class="badge-soft badge-{{ ['open' => 'blue', 'departed' => 'amber', 'arrived' => 'green', 'closed' => 'grey'][$m->status] ?? 'grey' }}">{{ $m->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">No master shipments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($rows->hasPages())<div class="card-footer">{{ $rows->links() }}</div>@endif
    </div>
@endsection
