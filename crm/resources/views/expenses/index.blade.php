@extends('layouts.app')

@section('title', 'Expenses')

@section('content')
    <div class="page-head">
        <div>
            <h1>Expenses &amp; cost booking</h1>
            <p>Operation books the cost, Finance approves it. Only approved cost reaches the cost sheet.</p>
        </div>
        @include('partials.excel-button', ['permission' => 'expenses.export'])
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="stat-card tone-amber">
                <div class="stat-label">Awaiting approval</div>
                <div class="stat-value num">{{ number_format($stats['pending']) }}</div>
                <div class="stat-meta">₹ {{ \App\Support\Format::compactMoney($stats['draftValue']) }} unapproved</div>
            </div>
        </div>
        <div class="col-12 col-lg-4">
            <div class="stat-card tone-green">
                <div class="stat-label">Approved cost, this month</div>
                <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($stats['approvedValue']) }}</div>
                <div class="stat-meta">Feeding the cost sheets</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="q">Job number</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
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
                        <th>Job</th>
                        <th>Charge head</th>
                        <th class="d-none d-lg-table-cell">Vendor</th>
                        <th class="d-none d-md-table-cell">Vehicle</th>
                        <th class="text-end">Basic</th>
                        <th class="text-end d-none d-md-table-cell">Total</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($expenses as $expense)
                        <tr>
                            <td>
                                <a href="{{ route('jobs.show', $expense->job_id) }}" class="table-link num">{{ $expense->job?->job_no }}</a>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ $expense->job?->customer?->name }}</div>
                            </td>
                            <td>
                                {{ $expense->chargeHead?->name ?? '—' }}
                                @if ($expense->lr_register_id)<div><span class="badge-soft badge-blue" title="Trip freight from the truck's Cost and Sell">From LR {{ $expense->lrRegister?->lr_no }}</span></div>@endif
                                @if ($expense->is_provisional)
                                    <div><span class="badge-soft badge-amber">Provisional</span></div>
                                @endif
                            </td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .82rem;">
                                {{ $expense->vendor?->name ?? '—' }}
                            </td>
                            <td class="d-none d-md-table-cell num" style="font-size: .82rem;">
                                {{ $expense->jobVehicle?->vehicle_no ?? '—' }}
                            </td>
                            <td class="text-end num">₹ @money($expense->basic_amount)</td>
                            <td class="text-end num fw-650 d-none d-md-table-cell">₹ @money($expense->total_amount)</td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($expense->status) }}">
                                    {{ ucfirst($expense->status) }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    @can('expenses.approve')
                                        @if ($expense->status === 'submitted')
                                            <form method="POST" action="{{ route('expenses.approve', $expense) }}">
                                                @csrf @method('PATCH')
                                                <button class="icon-btn text-success" type="submit" title="Approve">
                                                    <i class="bi bi-check-lg"></i>
                                                </button>
                                            </form>
                                            <button class="icon-btn text-danger" type="button" title="Reject"
                                                    data-bs-toggle="modal" data-bs-target="#reject-{{ $expense->id }}">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        @endif
                                    @endcan
                                    @can('expenses.edit')
                                        @if ($expense->status === 'draft')
                                            <form method="POST" action="{{ route('expenses.submit', $expense) }}">
                                                @csrf @method('PATCH')
                                                <button class="btn btn-sm btn-outline-secondary" type="submit">Submit</button>
                                            </form>
                                        @endif
                                        @if ($expense->status !== 'approved')
                                            <a href="{{ route('expenses.edit', $expense) }}" class="icon-btn" title="Edit">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                        @endif
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8">
                                <div class="empty-state">
                                    <i class="bi bi-cash-stack"></i>
                                    <p>No expenses booked. Add them from a job.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($expenses->hasPages())
            <div class="card-body pt-3">{{ $expenses->links() }}</div>
        @endif
    </div>

    @can('expenses.approve')
        @foreach ($expenses->where('status', 'submitted') as $expense)
            <div class="modal fade" id="reject-{{ $expense->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('expenses.reject', $expense) }}">
                        @csrf @method('PATCH')
                        <div class="modal-header">
                            <h5 class="modal-title">Reject this expense</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="text-muted-2 mb-2" style="font-size: .84rem;">
                                {{ $expense->chargeHead?->name }} &middot; ₹ @money($expense->total_amount)
                                on {{ $expense->job?->job_no }}
                            </div>
                            <label class="form-label" for="reason-{{ $expense->id }}">Reason</label>
                            <textarea id="reason-{{ $expense->id }}" name="reason" rows="3" class="form-control" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-accent">Reject</button>
                        </div>
                    </form>
                </div>
            </div>
        @endforeach
    @endcan
@endsection
