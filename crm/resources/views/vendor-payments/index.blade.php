@extends('layouts.app')

@section('title', 'Pay vendors')

@section('content')
    @php
        $tabs = ['' => 'All to pay', 'approval' => 'Waiting approval', 'pay' => 'Approved, to pay', 'overdue' => 'Overdue', 'msme' => 'MSME vendors'];
    @endphp
    <div class="page-head">
        <div>
            <h1>Pay vendors</h1>
            <p>Every vendor bill still to pay, across all jobs, most urgent first. Admin approves a bill once its scan is attached and its costs are approved; then it can be paid.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('vendor-bills.ageing') }}" class="btn btn-outline-secondary"><i class="bi bi-hourglass me-1" aria-hidden="true"></i> Ageing</a>
            <a href="{{ route('vendor-bills.index') }}" class="btn btn-outline-secondary"><i class="bi bi-receipt-cutoff me-1" aria-hidden="true"></i> All vendor bills</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Still owed to vendors</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals['owed']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('vendor-payments.index', ['show' => 'overdue']) }}" class="text-reset text-decoration-none">
                <div class="stat-card tone-red">
                    <div class="stat-label">Overdue · {{ $totals['overdue_count'] }} {{ \Illuminate\Support\Str::plural('bill', $totals['overdue_count']) }}</div>
                    <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals['overdue']) }}</div>
                </div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-amber">
                <div class="stat-label">Due in {{ \App\Services\Payables\VendorPayables::DUE_SOON_DAYS }} days · {{ $totals['soon_count'] }} {{ \Illuminate\Support\Str::plural('bill', $totals['soon_count']) }}</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals['soon']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('vendor-payments.index', ['show' => 'pay']) }}" class="text-reset text-decoration-none">
                <div class="stat-card tone-blue">
                    <div class="stat-label">Approved, to pay · {{ $totals['ready_count'] }} {{ \Illuminate\Support\Str::plural('bill', $totals['ready_count']) }}</div>
                    <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals['ready']) }}</div>
                </div>
            </a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label" for="show">Show</label>
                    <select id="show" name="show" class="form-select" data-autosubmit>
                        @foreach ($tabs as $value => $label)
                            <option value="{{ $value }}" @selected($show === $value)>{{ $label }}{{ $value === 'approval' ? ' (' . $totals['waiting'] . ')' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label" for="vendor_id">Vendor</label>
                    <select id="vendor_id" name="vendor_id" class="form-select" data-autosubmit>
                        <option value="">All vendors</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}" @selected(request('vendor_id') == $vendor->id)>{{ $vendor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        @if ($bills->isEmpty())
            <div class="card-body text-center text-muted-2 py-4">Nothing to pay here.</div>
        @else
            <div class="table-wrap">
                @include('vendor-payments._rows', ['bills' => $bills, 'payables' => $payables, 'showJob' => true, 'backToPayments' => request()->fullUrl()])
            </div>
            @if ($bills->hasPages())
                <div class="card-body pt-3">{{ $bills->links() }}</div>
            @endif
        @endif
    </div>
@endsection
