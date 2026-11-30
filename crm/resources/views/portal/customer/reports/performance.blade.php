@extends('layouts.portal')

@section('title', 'Delivery performance')

@section('content')
    <div class="page-head"><div><h1>Delivery performance</h1><p>Promised against actual delivery for every unit delivered between the two dates.</p></div><a href="{{ route('portal.reports') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a></div>

    @include('portal.customer.reports._period', ['route' => 'portal.reports.performance'])

    <div class="row g-3 mb-3">
        <div class="col-4"><div class="stat-card tone-blue"><div class="stat-label">Delivered</div><div class="stat-value num">{{ $summary['delivered'] }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-{{ ($summary['on_time_pct'] ?? 100) >= 90 ? 'green' : 'amber' }}"><div class="stat-label">On time</div><div class="stat-value num">{{ $summary['on_time_pct'] !== null ? $summary['on_time_pct'] . '%' : '—' }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-blue"><div class="stat-label">Average transit</div><div class="stat-value num">{{ $summary['avg_transit'] !== null ? round($summary['avg_transit'], 1) . ' days' : '—' }}</div></div></div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Unit</th><th class="d-none d-md-table-cell">Route</th><th>Promised</th><th>Delivered</th><th class="text-center d-none d-md-table-cell">Transit days</th><th>On time</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td><span class="fw-650 num">{{ $r['unit_no'] }}</span><div class="text-muted-2" style="font-size:.74rem;">{{ $r['job_no'] }}</div></td>
                            <td class="d-none d-md-table-cell" style="font-size:.84rem;">{{ $r['route'] ?: '—' }}</td>
                            <td class="num">{{ $r['promised'] ? $r['promised']->format('d M Y') : '—' }}</td>
                            <td class="num">{{ $r['delivered'] ? $r['delivered']->format('d M Y') : '—' }}</td>
                            <td class="text-center num d-none d-md-table-cell">{{ $r['transit_days'] ?? '—' }}</td>
                            <td>
                                @if ($r['on_time'] === null)<span class="text-muted-2">—</span>
                                @elseif ($r['on_time'])<span class="badge-soft badge-green">On time</span>
                                @else<span class="badge-soft badge-red">{{ $r['days_late'] }} {{ \Illuminate\Support\Str::plural('day', $r['days_late']) }} late</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">Nothing was delivered in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
