@extends('layouts.app')

@section('title', 'Licences')

@php $badge = ['active' => ['badge-green', 'Active'], 'expiring' => ['badge-amber', 'Expiring'], 'expired' => ['badge-red', 'Expired'], 'closed' => ['badge-grey', 'Closed']]; @endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Licences</h1>
            <p>Advance Authorisation and EPCG licences: what may be imported duty-free, what must be exported in return, and until when.</p>
        </div>
        @can('licences.create')
            <a href="{{ route('licences.create') }}" class="btn btn-accent"><i class="bi bi-plus-lg me-1"></i> New licence</a>
        @endcan
    </div>

    <div class="row g-3 mb-3">
        <div class="col-4"><div class="stat-card tone-red"><div class="stat-label">Expired, not closed</div><div class="stat-value num">{{ $alerts['expired'] }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-amber"><div class="stat-label">Expiring in 60 days</div><div class="stat-value num">{{ $alerts['expiring'] }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-red"><div class="stat-label">Over the import limit</div><div class="stat-value num">{{ $alerts['over_limit'] }}</div></div></div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Licence</th><th class="d-none d-md-table-cell">Holder</th><th class="text-end d-none d-lg-table-cell">Imported / limit</th><th class="text-end d-none d-lg-table-cell">Exported / obligation</th><th>Valid to</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php $l = $row['licence']; $u = $row['use']; @endphp
                        <tr>
                            <td><a href="{{ route('licences.show', $l) }}" class="table-link fw-650 num">{{ $l->licence_no }}</a><div class="text-muted-2" style="font-size: .74rem;">{{ $l->typeLabel() }}</div></td>
                            <td class="d-none d-md-table-cell">{{ $l->customer?->name }}</td>
                            <td class="text-end num d-none d-lg-table-cell">@money($u['imports_inr']) / {{ $l->import_limit_inr !== null ? \App\Support\Format::money($l->import_limit_inr) : '-' }}</td>
                            <td class="text-end num d-none d-lg-table-cell">@money($u['exports_inr']) / {{ $l->export_obligation_inr !== null ? \App\Support\Format::money($l->export_obligation_inr) : '-' }}</td>
                            <td class="num">{{ $l->valid_to ? \App\Support\Format::date($l->valid_to) : '-' }}</td>
                            <td><span class="badge-soft {{ $badge[$row['status']][0] }}">{{ $badge[$row['status']][1] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">No licences yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
