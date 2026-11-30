@extends('layouts.app')

@section('title', 'Trade lanes')

@section('content')
    <div class="page-head">
        <div>
            <h1>Trade lanes</h1>
            <p>A lane ties an origin and destination to a milestone chain, a document checklist and its compliance rules &mdash; which is how a new country is opened without a code change.</p>
        </div>
        @can('trade_lanes.create')
            <a href="{{ route('trade-lanes.create') }}" class="btn btn-accent">
                <i class="bi bi-plus-lg me-1"></i> New lane
            </a>
        @endcan
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="q">Search</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Lane name">
                </div>
                <div class="col-8 col-md-4">
                    <label class="form-label" for="mode">Mode</label>
                    <select id="mode" name="mode" class="form-select" data-autosubmit>
                        <option value="">All modes</option>
                        @foreach (\App\Models\Job::OPERATION_TYPES as $value => $label)
                            <option value="{{ $value }}" @selected(request('mode') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Lane</th>
                        <th class="d-none d-lg-table-cell">Route</th>
                        <th>Mode</th>
                        <th class="d-none d-md-table-cell">Milestone chain</th>
                        <th class="text-center d-none d-md-table-cell">Transit</th>
                        <th class="text-center">Jobs</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lanes as $lane)
                        <tr>
                            <td>
                                <span class="fw-650">{{ $lane->name }}</span>
                                @if ($lane->code)
                                    <div class="text-muted-2 num" style="font-size: .74rem;">{{ $lane->code }}</div>
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $lane->routeLabel() }}
                            </td>
                            <td>
                                <span class="badge-soft badge-grey">
                                    {{ \App\Models\Job::OPERATION_TYPES[$lane->operation_type] ?? $lane->operation_type }}
                                </span>
                                <div class="text-muted-2" style="font-size: .72rem;">{{ ucfirst($lane->shipment_type) }}</div>
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $lane->milestoneTemplate?->name ?? 'Mode default' }}
                                <div>
                                    @if ($lane->documentChecklistTemplate)
                                        <i class="bi bi-file-earmark-check"></i> {{ $lane->documentChecklistTemplate->name }}
                                    @else
                                        <span class="badge-soft badge-amber">No document checklist</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-center num d-none d-md-table-cell">
                                {{ $lane->transit_days ? $lane->transit_days . 'd' : '—' }}
                            </td>
                            <td class="text-center num">{{ $lane->jobs_count }}</td>
                            <td>
                                <span class="badge-soft badge-{{ $lane->is_active ? 'green' : 'grey' }}">
                                    {{ $lane->is_active ? 'Active' : 'Inactive' }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    @can('trade_lanes.edit')
                                        <a href="{{ route('trade-lanes.edit', $lane) }}" class="icon-btn" aria-label="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                    @endcan
                                    @can('trade_lanes.delete')
                                        <form method="POST" action="{{ route('trade-lanes.destroy', $lane) }}"
                                              data-confirm="Delete the lane &quot;{{ $lane->name }}&quot;?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="icon-btn text-danger" aria-label="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <i class="bi bi-signpost-split"></i>
                                    <p>No trade lanes configured.</p>
                                    @can('trade_lanes.create')
                                        <a href="{{ route('trade-lanes.create') }}" class="btn btn-sm btn-primary">Create the first lane</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($lanes->total() > 0)
            <div class="card-body pt-3">{{ $lanes->links() }}</div>
        @endif
    </div>
@endsection
