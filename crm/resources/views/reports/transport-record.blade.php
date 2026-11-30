@extends('layouts.app')

@section('title', 'Transport record')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Transport record</h1>
            <p>The client's live transport sheet, rebuilt column for column from system data.</p>
        </div>
        <div class="d-flex gap-2">
            @can('reports.export')
                <a data-download data-share href="{{ route('reports.transport-record', array_merge(request()->query(), ['export' => 'csv'])) }}"
                   class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-spreadsheet me-1"></i> CSV
                </a>
                <a data-download data-share href="{{ route('reports.transport-record', array_merge(request()->query(), ['export' => 'xlsx'])) }}"
                   class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-excel me-1"></i> Excel
                </a>
            @endcan
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Reports
            </a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="from">Job date from</label>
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
            @include('partials.saved-filters', ['area' => 'reports.transport-record', 'routeName' => 'reports.transport-record'])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Sr</th>
                        <th>Load point</th>
                        <th>Destination</th>
                        <th>Vehicle no</th>
                        <th>Transport</th>
                        <th>Reporting</th>
                        <th>Loading</th>
                        <th>Unloading</th>
                        <th>LR no</th>
                        <th class="text-end">Detention cost</th>
                        <th class="text-end">Detention billed</th>
                        <th class="text-end">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $index => $vehicle)
                        @php $ms = $vehicle->milestones->keyBy('code'); @endphp
                        <tr>
                            <td class="num">{{ $rows->firstItem() + $index }}</td>
                            <td>{{ $vehicle->job?->loadingPoint?->name ?? '—' }}</td>
                            <td>{{ $vehicle->job?->deliveryPoint?->name ?? '—' }}</td>
                            <td class="num fw-650">{{ $vehicle->displayVehicleNo() }}</td>
                            <td>{{ $vehicle->transporter?->name ?? '—' }}</td>
                            {{-- get(): a container or consignment's chain has no "reporting" step. --}}
                            <td class="num">@shortdate($ms->get('reporting')?->actual_date)</td>
                            <td class="num">@shortdate($ms->get('loading')?->actual_date)</td>
                            <td class="num">@shortdate($ms->get('unloading')?->actual_date)</td>
                            <td class="num">{{ $vehicle->lr_no ?? '—' }}</td>
                            <td class="text-end num">{{ $vehicle->detention ? '₹ ' . \App\Support\Format::money($vehicle->detention->payable_total) : '—' }}</td>
                            <td class="text-end num">{{ $vehicle->detention ? '₹ ' . \App\Support\Format::money($vehicle->detention->billable_total) : '—' }}</td>
                            <td class="text-end num fw-650 {{ ($vehicle->detention?->detention_margin ?? 0) < 0 ? 'text-danger' : '' }}">
                                {{ $vehicle->detention ? '₹ ' . \App\Support\Format::money($vehicle->detention->detention_margin) : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12">
                                <div class="empty-state">
                                    <i class="bi bi-truck"></i>
                                    <p>No vehicles match these filters.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($rows->total() > 0)
            <div class="card-body pt-3 no-print">{{ $rows->links() }}</div>
        @endif
    </div>
@endsection
