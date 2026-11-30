@extends('layouts.app')

@section('title', 'Payments by job')

@section('content')
    @php
        $tabs = ['' => 'Everything to pay', 'approval' => 'Bills waiting approval', 'pay' => 'Approved bills and LR dues', 'overdue' => 'Overdue bills', 'lr' => 'LR advances and balances'];
    @endphp
    <div class="page-head">
        <div>
            <h1>Payments by job</h1>
            <p>Everything still to pay, job by job, most urgent first: vendor bills to approve and pay, and each truck's transporter advance and trip balance.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('vendor-payments.index') }}" class="btn btn-outline-secondary"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i> Pay vendors</a>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label" for="show">Show</label>
                    <select id="show" name="show" class="form-select" data-autosubmit>
                        @foreach ($tabs as $value => $label)
                            <option value="{{ $value }}" @selected($show === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label" for="vendor_id">Vendor / transporter</label>
                    <select id="vendor_id" name="vendor_id" class="form-select" data-autosubmit>
                        <option value="">All</option>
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
        <div class="card-header">
            <h2>{{ $groups->total() }} {{ \Illuminate\Support\Str::plural('job', $groups->total()) }}</h2>
            <span class="num fw-650">₹ {{ \App\Support\Format::money($owed) }} to pay</span>
        </div>
        @if ($groups->isEmpty())
            <div class="card-body text-center text-muted-2 py-4">Nothing to pay.</div>
        @else
            @include('payables._by-job', ['groups' => $groups, 'payables' => $payables, 'back' => request()->fullUrl()])
            @if ($groups->hasPages())
                <div class="card-body pt-3">{{ $groups->links() }}</div>
            @endif
        @endif
    </div>
@endsection
