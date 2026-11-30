@extends('layouts.app')

@section('title', 'Detention register')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Detention register</h1>
            <p>Per-vehicle detention with the payable, billable and margin figures.</p>
        </div>
        <div class="d-flex gap-2">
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
                <div class="col-12 col-md-5">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All customers</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="from">Unloaded from</label>
                    <input id="from" type="date" name="from" value="{{ request('from') }}" class="form-control">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="to">To</label>
                    <input id="to" type="date" name="to" value="{{ request('to') }}" class="form-control">
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button>
                </div>
            </form>
            @include('partials.saved-filters', ['area' => 'reports.detention-register', 'routeName' => 'reports.detention-register'])
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Vehicle</th>
                        <th>Customer</th>
                        <th class="d-none d-lg-table-cell">Transporter</th>
                        <th class="d-none d-md-table-cell">Clock</th>
                        <th class="text-center">Days</th>
                        <th class="text-center d-none d-md-table-cell">Chargeable</th>
                        <th class="text-end">Payable</th>
                        <th class="text-end">Billable</th>
                        <th class="text-end">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr>
                            <td class="num fw-650">{{ $entry->jobVehicle?->displayVehicleNo() }}</td>
                            <td>{{ $entry->job?->customer?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $entry->jobVehicle?->transporter?->name ?? '—' }}
                            </td>
                            <td class="d-none d-md-table-cell num text-muted-2" style="font-size: .76rem;">
                                @shortdate($entry->clock_start_date) → @shortdate($entry->clock_end_date)
                            </td>
                            <td class="text-center num">{{ $entry->total_days }}</td>
                            <td class="text-center num d-none d-md-table-cell">{{ $entry->billable_chargeable_days }}</td>
                            <td class="text-end num">₹ @money($entry->payable_total)</td>
                            <td class="text-end num fw-650">₹ @money($entry->billable_total)</td>
                            <td class="text-end num fw-650 {{ $entry->detention_margin < 0 ? 'text-danger' : 'text-success' }}">
                                ₹ @money($entry->detention_margin)
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="empty-state">
                                    <i class="bi bi-hourglass"></i>
                                    <p>No detention entries for these filters.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($entries->isNotEmpty())
                    <tfoot>
                        <tr style="background: var(--surface-2);">
                            <td colspan="6" class="fw-650 text-end">Page total</td>
                            <td class="text-end num fw-650">₹ @money($entries->sum('payable_total'))</td>
                            <td class="text-end num fw-650">₹ @money($entries->sum('billable_total'))</td>
                            <td class="text-end num fw-650">₹ @money($entries->sum('detention_margin'))</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        @if ($entries->total() > 0)
            <div class="card-body pt-3 no-print">{{ $entries->links() }}</div>
        @endif
    </div>
@endsection
