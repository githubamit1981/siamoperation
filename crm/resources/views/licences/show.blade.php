@extends('layouts.app')

@section('title', 'Licence ' . $licence->licence_no)

@php $badge = ['active' => ['badge-green', 'Active'], 'expiring' => ['badge-amber', 'Expiring'], 'expired' => ['badge-red', 'Expired'], 'closed' => ['badge-grey', 'Closed']]; @endphp

@section('content')
    <div class="page-head">
        <div>
            <h1 class="num">{{ $licence->licence_no }}</h1>
            <p>{{ $licence->typeLabel() }} &middot; {{ $licence->customer?->name }} &middot; <span class="badge-soft {{ $badge[$status][0] }}">{{ $badge[$status][1] }}</span>@if ($licence->valid_to) &middot; valid to @shortdate($licence->valid_to)@endif</p>
        </div>
        <div class="d-flex gap-2">
            @can('licences.edit')<a href="{{ route('licences.edit', $licence) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i> Edit</a>@endcan
            @can('licences.delete')
                @if ($jobs->isEmpty())
                    <form method="POST" action="{{ route('licences.destroy', $licence) }}" data-confirm="Delete this licence?">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash me-1"></i> Delete</button></form>
                @endif
            @endcan
            <a href="{{ route('licences.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> All licences</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">Imported</div><div class="stat-value num">₹ @money($use['imports_inr'])</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-{{ ($use['import_remaining'] ?? 0) < 0 ? 'red' : 'green' }}"><div class="stat-label">Import limit left</div><div class="stat-value num">{{ $use['import_remaining'] !== null ? '₹ ' . \App\Support\Format::money($use['import_remaining']) : '-' }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">Exported</div><div class="stat-value num">₹ @money($use['exports_inr'])</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-amber"><div class="stat-label">Obligation met</div><div class="stat-value num">{{ $use['export_percent'] !== null ? $use['export_percent'] . '%' : '-' }}</div>@if ($use['export_remaining'] !== null)<div class="stat-meta">₹ @money($use['export_remaining']) to go</div>@endif</div></div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Jobs under this licence</h2></div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Job</th><th>Direction</th><th class="text-end">Value (₹)</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($jobs as $job)
                        <tr>
                            <td><a href="{{ route('jobs.show', $job) }}" class="table-link fw-650 num">{{ $job->job_no }}</a></td>
                            <td>{{ ucfirst($job->shipment_type) }}</td>
                            <td class="text-end num">@money((float) $job->invoice_value * (float) ($job->exchange_rate ?: 1))</td>
                            <td>{{ $job->statusLabel() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted-2 py-4">No jobs linked yet. Link a job from its own page.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
