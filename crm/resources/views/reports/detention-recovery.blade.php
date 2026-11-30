@extends('layouts.app')

@section('title', 'Detention recovery')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Detention recovery</h1>
            <p>Detention by customer. "Not yet invoiced" is billable detention on jobs that have no issued tax invoice.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button"><i class="bi bi-printer me-1"></i> Print</button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="from">Unloaded from</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="to">To</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" class="form-control">
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button>
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.detention-recovery', 'routeName' => 'reports.detention-recovery'])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th class="text-center">Vehicles</th>
                        <th class="text-center d-none d-md-table-cell">Days</th>
                        <th class="text-end">Billable</th>
                        <th class="text-end d-none d-lg-table-cell">Payable</th>
                        <th class="text-end">Margin</th>
                        <th class="text-end">Not yet invoiced</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>
                            <td class="fw-650">{{ $row['customer'] }}</td>
                            <td class="text-center num">{{ $row['vehicles'] }}</td>
                            <td class="text-center num d-none d-md-table-cell">{{ $row['days'] }}</td>
                            <td class="text-end num">₹ @money($row['billable'])</td>
                            <td class="text-end num d-none d-lg-table-cell">₹ @money($row['payable'])</td>
                            <td class="text-end num {{ $row['margin'] < 0 ? 'text-danger' : 'text-success' }}">₹ @money($row['margin'])</td>
                            <td class="text-end num fw-650 {{ $row['pending'] > 0 ? 'text-danger' : '' }}">₹ @money($row['pending'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted-2 py-5">No detention has been calculated for this period.</td></tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr style="background: var(--surface-2);">
                            <td class="fw-650">Total</td>
                            <td class="text-center num fw-650">{{ $rows->sum('vehicles') }}</td>
                            <td class="text-center num fw-650 d-none d-md-table-cell">{{ $rows->sum('days') }}</td>
                            <td class="text-end num fw-650">₹ @money($rows->sum('billable'))</td>
                            <td class="text-end num fw-650 d-none d-lg-table-cell">₹ @money($rows->sum('payable'))</td>
                            <td class="text-end num fw-650">₹ @money($rows->sum('margin'))</td>
                            <td class="text-end num fw-650">₹ @money($rows->sum('pending'))</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
