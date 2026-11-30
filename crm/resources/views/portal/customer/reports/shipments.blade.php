@extends('layouts.portal')

@section('title', 'Shipment register')

@section('content')
    <div class="page-head"><div><h1>Shipment register</h1><p>Every shipment booked between the two dates.</p></div><a href="{{ route('portal.reports') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a></div>

    @include('portal.customer.reports._period', ['route' => 'portal.reports.shipments'])

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Job</th><th>Date</th><th class="d-none d-md-table-cell">Route</th><th class="d-none d-lg-table-cell">Consignee</th><th class="text-center">Units</th><th class="d-none d-md-table-cell">Weight</th><th>Stage</th><th class="d-none d-md-table-cell">Delivered</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td><a href="{{ route('portal.job', $r['job']->id) }}" class="table-link num">{{ $r['job_no'] }}</a><div class="text-muted-2" style="font-size:.74rem;">{{ $r['mode'] }}, {{ strtolower($r['direction']) }}@if ($r['order_no']) &middot; {{ $r['order_no'] }}@endif</div></td>
                            <td class="num">@shortdate($r['date'])</td>
                            <td class="d-none d-md-table-cell" style="font-size:.84rem;">{{ $r['from'] ?? '—' }} → {{ $r['to'] ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell" style="font-size:.84rem;">{{ $r['consignee'] ?? '—' }}</td>
                            <td class="text-center num">{{ $r['units'] }}</td>
                            <td class="d-none d-md-table-cell num">{{ $r['weight'] ?? '—' }}</td>
                            <td>{{ $r['stage'] }}</td>
                            <td class="d-none d-md-table-cell num">{{ $r['delivered'] ? $r['delivered']->format('d M Y') : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted-2 py-5">No shipments in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
