@extends('layouts.app')

@section('title', 'Transporter performance')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>{{ $group === 'lane' ? 'Lane' : 'Transporter' }} performance</h1>
            <p>Trips booked from {{ \App\Support\Format::date($from) }} to {{ \App\Support\Format::date($to) }}. Cancelled vehicles are left out.</p>
        </div>
        <div class="d-flex gap-2">
            @can('reports.export')
                <a data-download data-share href="{{ route('reports.performance', array_merge(request()->query(), ['export' => 'csv'])) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i> CSV
                </a>
                <a data-download data-share href="{{ route('reports.performance', array_merge(request()->query(), ['export' => 'xlsx'])) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-excel me-1"></i> Excel
                </a>
            @endcan
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button"><i class="bi bi-printer me-1"></i> Print</button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label class="form-label" for="group">Group by</label>
                    <select id="group" name="group" class="form-select" data-autosubmit>
                        <option value="transporter" @selected($group === 'transporter')>Transporter</option>
                        <option value="lane" @selected($group === 'lane')>Trade lane</option>
                    </select>
                </div>
                <div class="col-6 col-md-3"><label class="form-label" for="from">Jobs from</label><input id="from" type="date" name="from" value="{{ $from }}" class="form-control"></div>
                <div class="col-6 col-md-3"><label class="form-label" for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}" class="form-control"></div>
                <div class="col-12 col-md-3 d-grid"><button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button></div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.performance', 'routeName' => 'reports.performance'])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ $group === 'lane' ? 'Lane' : 'Transporter' }}</th>
                        <th class="text-center">Trips</th>
                        <th class="text-center d-none d-md-table-cell">Vehicles</th>
                        <th class="text-center d-none d-md-table-cell" title="Trips per distinct vehicle registration">Trips / vehicle</th>
                        <th class="text-center">Delivered</th>
                        <th class="text-center d-none d-lg-table-cell">Avg days in transit</th>
                        <th class="text-center d-none d-lg-table-cell">Avg detention days</th>
                        <th class="text-end">Detention payable</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="fw-650">{{ $row['name'] }}</td>
                            <td class="text-center num">{{ $row['trips'] }}</td>
                            <td class="text-center num d-none d-md-table-cell">{{ $row['vehicles'] }}</td>
                            <td class="text-center num d-none d-md-table-cell">{{ $row['utilisation'] ?? '—' }}</td>
                            <td class="text-center num">{{ $row['delivered'] }}</td>
                            <td class="text-center num d-none d-lg-table-cell">{{ $row['avg_transit'] ?? '—' }}</td>
                            <td class="text-center num d-none d-lg-table-cell">{{ $row['avg_detention_days'] ?? '—' }}</td>
                            <td class="text-end num">₹ @money($row['detention_payable'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted-2 py-5">No trips in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
