@extends('layouts.app')

@section('title', 'Templates')

@section('content')
    <div class="page-head">
        <div>
            <h1>Templates</h1>
            <p>The milestone chain a vehicle moves through and the document checklist a job is held to. Trade lanes pick from these, so a new route needs no code.</p>
        </div>
        <a href="{{ route('trade-lanes.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-signpost-split me-1"></i> Trade lanes
        </a>
    </div>

    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h2 class="h6 mb-0"><i class="bi bi-flag me-1"></i> Milestone chains</h2>
            @can('trade_lanes.create')
                <a href="{{ route('templates.milestones.create') }}" class="btn btn-sm btn-accent"><i class="bi bi-plus-lg me-1"></i> New chain</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Chain</th><th>Mode</th><th>Direction</th><th class="text-center">Steps</th><th class="text-center">Lanes</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($milestones as $t)
                        <tr>
                            <td class="fw-650">{{ $t->name }} @if ($t->is_default) <span class="badge-soft badge-blue ms-1">Default</span> @endif</td>
                            <td>{{ \App\Models\Job::OPERATION_TYPES[$t->operation_type] ?? $t->operation_type }}</td>
                            <td>{{ ucfirst($t->shipment_type) }}</td>
                            <td class="text-center num">{{ $t->items_count }}</td>
                            <td class="text-center num">{{ $laneUse['milestone'][$t->id] ?? 0 }}</td>
                            <td><span class="badge-soft {{ $t->is_active ? 'badge-green' : 'badge-grey' }}">{{ $t->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="text-end">
                                @can('trade_lanes.edit')
                                    <a href="{{ route('templates.milestones.edit', $t) }}" class="icon-btn" aria-label="Edit {{ $t->name }}"><i class="bi bi-pencil"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted-2 py-4">No milestone chains yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h2 class="h6 mb-0"><i class="bi bi-ui-checks me-1"></i> Document checklists</h2>
            @can('trade_lanes.create')
                <a href="{{ route('templates.checklists.create') }}" class="btn btn-sm btn-accent"><i class="bi bi-plus-lg me-1"></i> New checklist</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Checklist</th><th>Mode</th><th>Direction</th><th class="text-center">Documents</th><th class="text-center">Lanes</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($checklists as $t)
                        <tr>
                            <td class="fw-650">{{ $t->name }}</td>
                            <td>{{ $t->operation_type ? (\App\Models\Job::OPERATION_TYPES[$t->operation_type] ?? $t->operation_type) : 'Any' }}</td>
                            <td>{{ ucfirst($t->shipment_type) }}</td>
                            <td class="text-center num">{{ $t->items_count }}</td>
                            <td class="text-center num">{{ $laneUse['checklist'][$t->id] ?? 0 }}</td>
                            <td><span class="badge-soft {{ $t->is_active ? 'badge-green' : 'badge-grey' }}">{{ $t->is_active ? 'Active' : 'Inactive' }}</span></td>
                            <td class="text-end">
                                @can('trade_lanes.edit')
                                    <a href="{{ route('templates.checklists.edit', $t) }}" class="icon-btn" aria-label="Edit {{ $t->name }}"><i class="bi bi-pencil"></i></a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted-2 py-4">No checklists yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
