@extends('layouts.app')

@section('title', 'Vendor bills')

@section('content')
    <div class="page-head">
        <div>
            <h1>Vendor bills</h1>
            <p>What transporters, agents and parking vendors have billed, and what is still owed to them.</p>
        </div>
        <div class="d-flex gap-2">
            @include('partials.excel-button', ['permission' => 'vendor_bills.export'])
            <a href="{{ route('vendor-bills.ageing') }}" class="btn btn-outline-secondary">
                <i class="bi bi-hourglass me-1"></i> Ageing
            </a>
            @can('vendor_bills.create')
                <a href="{{ route('vendor-bills.create') }}" class="btn btn-accent">
                    <i class="bi bi-plus-lg me-1"></i> Capture a bill
                </a>
            @endcan
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="stat-card tone-red">
                <div class="stat-label">Payable outstanding</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($stats['outstanding']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-amber">
                <div class="stat-label">Awaiting approval</div>
                <div class="stat-value num">{{ number_format($stats['pending']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-4">
            <div class="stat-card tone-blue">
                <div class="stat-label">Past due date</div>
                <div class="stat-value num">{{ number_format($stats['overdue']) }}</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="q">Search</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control"
                           placeholder="Bill no, vendor or job">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'part_paid' => 'Part paid', 'paid' => 'Paid', 'rejected' => 'Rejected'] as $v => $l)
                            <option value="{{ $v }}" @selected(request('status') === $v)>{{ $l }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="vendor_id">Vendor</label>
                    <select id="vendor_id" name="vendor_id" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}" @selected(request('vendor_id') == $vendor->id)>{{ $vendor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Bill</th>
                        <th>Vendor</th>
                        <th class="d-none d-lg-table-cell">Job</th>
                        <th class="d-none d-md-table-cell">Due</th>
                        <th class="text-end">Payable</th>
                        <th class="text-end d-none d-md-table-cell">Balance</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($bills as $bill)
                        <tr>
                            <td>
                                <a href="{{ route('vendor-bills.show', $bill) }}" class="table-link num">{{ $bill->bill_no }}</a>
                                <div class="text-muted-2" style="font-size: .74rem;">@shortdate($bill->bill_date)</div>
                            </td>
                            <td>{{ $bill->vendor?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell num" style="font-size: .82rem;">
                                {{ $bill->job?->job_no ?? '—' }}
                            </td>
                            <td class="d-none d-md-table-cell num">
                                @shortdate($bill->due_date)
                                @if ($bill->isOverdue())
                                    <div><span class="badge-soft badge-red">Overdue</span></div>
                                @endif
                            </td>
                            <td class="text-end num fw-650">₹ @money($bill->payable_amount)</td>
                            <td class="text-end num d-none d-md-table-cell">₹ @money($bill->balanceDue())</td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($bill->status) }}">
                                    {{ ucfirst(str_replace('_', ' ', $bill->status)) }}
                                </span>
                            </td>
                            <td class="text-end">
                                @can('vendor_bills.approve')
                                    @if ($bill->status === 'submitted')
                                        <form method="POST" action="{{ route('vendor-bills.approve', $bill) }}">
                                            @csrf @method('PATCH')
                                            <button class="btn btn-sm btn-outline-secondary" type="submit">Approve</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <i class="bi bi-receipt-cutoff"></i>
                                    <p>No vendor bills captured.</p>
                                    @can('vendor_bills.create')
                                        <a href="{{ route('vendor-bills.create') }}" class="btn btn-sm btn-primary">Capture one</a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($bills->total() > 0)
            <div class="card-body pt-3">{{ $bills->links() }}</div>
        @endif
    </div>
@endsection
