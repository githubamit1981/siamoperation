@extends('layouts.app')

@section('title', 'Bill ' . $bill->bill_no)

@section('content')
    <div class="page-head">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <h1 class="mb-0 num">{{ $bill->bill_no }}</h1>
                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($bill->status) }}">
                    {{ ucfirst(str_replace('_', ' ', $bill->status)) }}
                </span>
                @if ($bill->isOverdue())
                    <span class="badge-soft badge-red">Overdue</span>
                @endif
                {{-- An MSME vendor (Udyam number on file) must be paid within 45 days of the bill date. --}}
                @if ($bill->vendor?->udyam_no && in_array($bill->status, ['submitted', 'approved', 'part_paid'], true) && ($payBy = \App\Services\Payables\MsmePayments::payBy($bill)))
                    <span class="badge-soft badge-{{ $payBy->lt(today()) ? 'red' : ($payBy->diffInDays(today()) <= 7 ? 'amber' : 'blue') }}" title="MSME vendor {{ $bill->vendor->udyam_no }}: pay within 45 days of the bill date (MSMED Act)">
                        <i class="bi bi-building-exclamation me-1"></i>MSME · pay by @shortdate($payBy){{ $payBy->lt(today()) ? ' · late' : '' }}
                    </span>
                @endif
            </div>
            <p>
                {{ $bill->vendor?->name }} &middot; @shortdate($bill->bill_date)
                @if ($bill->job) &middot; <a href="{{ route('jobs.show', $bill->job) }}" class="table-link">{{ $bill->job->job_no }}</a> @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            @can('vendor_bills.approve')
                @if ($bill->status === 'submitted')
                    <form method="POST" action="{{ route('vendor-bills.approve', $bill) }}">
                        @csrf @method('PATCH')
                        <button type="submit" class="btn btn-accent">
                            <i class="bi bi-check-lg me-1"></i> Approve for payment
                        </button>
                    </form>
                @endif
            @endcan
            @can('vendor_bills.edit')
                @unless (in_array($bill->status, ['paid', 'part_paid'], true))
                    <a href="{{ route('vendor-bills.edit', $bill) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-pencil me-1"></i> Edit
                    </a>
                @endunless
            @endcan
            <a href="{{ route('vendor-bills.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-blue">
                <div class="stat-label">Bill total</div>
                <div class="stat-value num">₹ @money($bill->total_amount)</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-amber">
                <div class="stat-label">TDS withheld</div>
                <div class="stat-value num">₹ @money($bill->tds_amount)</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-green">
                <div class="stat-label">Paid</div>
                <div class="stat-value num">₹ @money($bill->paid_amount)</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Balance</div>
                <div class="stat-value num">₹ @money($bill->balanceDue())</div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header"><h2>Breakup</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            <tr><td class="text-muted-2">Basic</td><td class="text-end num">@money($bill->basic_amount)</td></tr>
                            <tr><td class="text-muted-2">CGST</td><td class="text-end num">@money($bill->cgst_amount)</td></tr>
                            <tr><td class="text-muted-2">SGST</td><td class="text-end num">@money($bill->sgst_amount)</td></tr>
                            <tr><td class="text-muted-2">IGST</td><td class="text-end num">@money($bill->igst_amount)</td></tr>
                            <tr><td class="text-muted-2 fw-650">Total</td><td class="text-end num fw-650">@money($bill->total_amount)</td></tr>
                            <tr><td class="text-muted-2">Less TDS</td><td class="text-end num">@money($bill->tds_amount)</td></tr>
                            <tr><td class="text-muted-2">Less debit note</td><td class="text-end num">@money($bill->debit_note_amount)</td></tr>
                            <tr><td class="text-muted-2 fw-650">Payable</td><td class="text-end num fw-650">@money($bill->payable_amount)</td></tr>
                        </tbody>
                    </table>
                </div>
                @if ($bill->attachment_path)
                    <div class="card-body pt-3">
                        <span class="badge-soft badge-green">
                            <i class="bi bi-paperclip"></i> Scanned bill on file
                        </span>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card mb-3">
                <div class="card-header"><h2>Expense lines on this bill</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @forelse ($expenses as $expense)
                                <tr>
                                    <td>
                                        {{ $expense->chargeHead?->name }}
                                        @if ($expense->jobVehicle)
                                            <div class="text-muted-2 num" style="font-size: .72rem;">
                                                {{ $expense->jobVehicle->vehicle_no }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-end num fw-650">@money($expense->total_amount)</td>
                                </tr>
                            @empty
                                <tr><td class="text-center text-muted-2 py-3">No expense lines linked.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2>Payments</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @forelse ($payments as $payment)
                                <tr>
                                    <td>
                                        <span class="num fw-650">{{ $payment->payment_no }}</span>
                                        <div class="text-muted-2" style="font-size: .74rem;">
                                            @shortdate($payment->payment_date) &middot; {{ $payment->mode }}
                                            @if ($payment->reference_no) &middot; {{ $payment->reference_no }} @endif
                                        </div>
                                    </td>
                                    <td class="text-end num fw-650">
                                        @money($payment->allocations->where('vendor_bill_id', $bill->id)->sum('amount'))
                                    </td>
                                    <td class="text-end">
                                        @include('partials.email-menu', ['context' => 'vendor_payment', 'model' => $payment, 'size' => 'btn-sm', 'label' => 'Advice'])
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="text-center text-muted-2 py-3">Nothing paid yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @can('vendor_payments.create')
                    @if ($bill->balanceDue() > 0 && in_array($bill->status, ['approved', 'part_paid'], true))
                        <div class="card-body pt-3">
                            <form method="POST" action="{{ route('vendor-bills.pay') }}" class="row g-2">
                                @csrf
                                <input type="hidden" name="vendor_id" value="{{ $bill->vendor_id }}">
                                <input type="hidden" name="allocations[{{ $bill->id }}]" id="alloc-field"
                                       value="{{ $bill->balanceDue() }}">
                                <div class="col-6">
                                    <label class="form-label" for="payment_date">Payment date</label>
                                    <input id="payment_date" type="date" name="payment_date"
                                           value="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="amount">Amount</label>
                                    <input id="amount" type="number" step="0.01" min="0.01" name="amount"
                                           value="{{ $bill->balanceDue() }}" max="{{ $bill->balanceDue() }}"
                                           class="form-control form-control-sm text-end" required
                                           oninput="document.getElementById('alloc-field').value = this.value">
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="mode">Mode</label>
                                    <select id="mode" name="mode" class="form-select form-select-sm">
                                        @foreach (['NEFT', 'RTGS', 'IMPS', 'Cheque', 'Cash'] as $mode)
                                            <option value="{{ $mode }}">{{ $mode }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="reference_no">UTR / reference</label>
                                    <input id="reference_no" type="text" name="reference_no" class="form-control form-control-sm">
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-sm btn-primary w-100">
                                        <i class="bi bi-cash me-1"></i> Record payment
                                    </button>
                                </div>
                            </form>
                        </div>
                    @endif
                @endcan
            </div>
        </div>
    </div>
@endsection
