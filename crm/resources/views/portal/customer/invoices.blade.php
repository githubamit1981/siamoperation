@extends('layouts.portal')

@section('title', 'Invoices')

@section('content')
    <div class="page-head">
        <div><h1>Invoices</h1><p>Every invoice and credit or debit note issued to you. Something not right? Dispute it and our accounts team will look into it.</p></div>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-accent" data-bs-toggle="modal" data-bs-target="#report-payment"><i class="bi bi-cash-coin me-1"></i> Tell us you have paid</button>
            <a href="{{ route('portal.reports.account') }}" class="btn btn-outline-secondary"><i class="bi bi-bar-chart-line me-1"></i> Account summary</a>
        </div>
    </div>

    @if ($advices->isNotEmpty())
        <div class="card mb-3">
            <div class="card-header"><h2><i class="bi bi-cash-coin me-1"></i> Payments you reported</h2><span class="text-muted-2" style="font-size:.78rem;">Our accounts team matches each one with the bank</span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Reference</th><th>Paid on</th><th>Against</th><th class="text-end">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($advices as $advice)
                            <tr>
                                <td class="num fw-650">{{ $advice->reference_no }}
                                    @if ($advice->file_path)<a data-download href="{{ route('portal.payments.file', $advice->id) }}" class="ms-1" title="Your transfer proof"><i class="bi bi-paperclip"></i></a>@endif</td>
                                <td class="num">@shortdate($advice->paid_on)</td>
                                <td class="num">{{ $advice->invoice?->invoice_no ?? 'On account' }}</td>
                                <td class="text-end num">@money($advice->amount)</td>
                                <td><span class="badge-soft badge-{{ ['submitted' => 'amber', 'confirmed' => 'green', 'rejected' => 'red'][$advice->status] }}">{{ ['submitted' => 'Being checked', 'confirmed' => 'Received', 'rejected' => 'Not matched'][$advice->status] }}</span>
                                    @if ($advice->status === 'rejected' && $advice->rejection_reason)<div class="text-muted-2" style="font-size:.72rem;">{{ $advice->rejection_reason }}</div>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="modal fade" id="report-payment" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form class="modal-content" method="POST" action="{{ route('portal.payments.store') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-header"><h5 class="modal-title">Tell us you have paid</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    @if ($errors->hasAny(['amount', 'paid_on', 'reference_no', 'file', 'invoice_id']))
                        <div class="alert alert-danger py-2" style="font-size:.84rem;">{{ $errors->first() }}</div>
                    @endif
                    <div class="mb-2">
                        <label class="form-label" for="pay-invoice">Invoice</label>
                        <select id="pay-invoice" name="invoice_id" class="form-select">
                            <option value="">On account (no single invoice)</option>
                            @foreach ($unpaid as $u)
                                <option value="{{ $u->id }}" data-balance="{{ round($u->balanceDue(), 2) }}" @selected(old('invoice_id') == $u->id)>{{ $u->invoice_no }} &middot; balance ₹ {{ \App\Support\Format::money($u->balanceDue()) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><label class="form-label" for="pay-amount">Amount paid (₹)</label><input id="pay-amount" type="number" step="0.01" min="1" name="amount" value="{{ old('amount') }}" class="form-control text-end" required></div>
                        <div class="col-6"><label class="form-label" for="pay-date">Paid on</label><input id="pay-date" type="date" name="paid_on" value="{{ old('paid_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control" required></div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-7"><label class="form-label" for="pay-ref">UTR / cheque no</label><input id="pay-ref" name="reference_no" value="{{ old('reference_no') }}" class="form-control" required maxlength="60"></div>
                        <div class="col-5"><label class="form-label" for="pay-mode">Mode</label>
                            <select id="pay-mode" name="mode" class="form-select">@foreach (\App\Models\PaymentAdvice::MODES as $m)<option @selected(old('mode') === $m)>{{ $m }}</option>@endforeach</select></div>
                    </div>
                    <div class="mb-2"><label class="form-label" for="pay-file">Transfer proof (optional)</label><input id="pay-file" type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png"><div class="form-text">PDF or picture, up to 5 MB.</div></div>
                    <div><label class="form-label" for="pay-note">Note (optional)</label><input id="pay-note" name="note" value="{{ old('note') }}" class="form-control" maxlength="500" placeholder="For example: TDS of ₹ 1,200 deducted"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary"><i class="bi bi-send me-1"></i> Send</button></div>
            </form>
        </div>
    </div>
    <script>
        document.getElementById('pay-invoice')?.addEventListener('change', e => {
            const balance = e.target.selectedOptions[0]?.dataset.balance, amount = document.getElementById('pay-amount');
            if (balance && ! amount.value) amount.value = balance;
        });
        @if ($errors->hasAny(['amount', 'paid_on', 'reference_no', 'file', 'invoice_id']))
            document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(document.getElementById('report-payment')).show());
        @endif
    </script>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Invoice</th><th>Date</th><th class="d-none d-md-table-cell">Due</th><th class="text-end">Amount</th><th class="text-end">Balance</th><th></th></tr></thead>
                <tbody>
                    @forelse ($invoices as $invoice)
                        <tr>
                            <td>
                                <span class="num fw-650">{{ $invoice->invoice_no }}</span>
                                <div class="text-muted-2" style="font-size: .74rem;">{{ ['tax' => 'Tax invoice', 'credit_note' => 'Credit note', 'debit_note' => 'Debit note'][$invoice->type] ?? $invoice->type }}@if ($invoice->job) &middot; <a href="{{ route('portal.job', $invoice->job_id) }}">{{ $invoice->job->job_no }}</a>@endif</div>
                                @if ($invoice->dispute_status)
                                    <div style="font-size:.74rem;">
                                        <span class="badge-soft badge-{{ ['open' => 'amber', 'accepted' => 'green', 'rejected' => 'red'][$invoice->dispute_status] }}">{{ \App\Models\Invoice::DISPUTE_STATUSES[$invoice->dispute_status] }}</span>
                                        @if ($invoice->dispute_resolution)<span class="text-muted-2">{{ $invoice->dispute_resolution }}</span>@endif
                                    </div>
                                @endif
                            </td>
                            <td class="num">@shortdate($invoice->invoice_date)</td>
                            <td class="d-none d-md-table-cell num {{ $invoice->due_date && $invoice->due_date->isPast() && $invoice->signedBalance() > 0 ? 'text-danger' : '' }}">@shortdate($invoice->due_date)</td>
                            <td class="text-end num">@money($invoice->signed('grand_total_inr'))</td>
                            <td class="text-end num fw-650 {{ $invoice->signedBalance() > 0 ? 'text-danger' : '' }}">@money($invoice->signedBalance())</td>
                            <td class="text-end text-nowrap">
                                <a data-download href="{{ route('portal.invoices.pdf', $invoice->id) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1"></i> PDF</a>
                                @if ($invoice->type !== 'credit_note' && ! $invoice->isDisputed() && $invoice->signedBalance() > 0)
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#dispute-{{ $invoice->id }}">Dispute</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">No invoices have been issued yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-body pt-3">{{ $invoices->links() }}</div>
    </div>

    @foreach ($invoices as $invoice)
        @if ($invoice->type !== 'credit_note' && ! $invoice->isDisputed() && $invoice->signedBalance() > 0)
            <div class="modal fade" id="dispute-{{ $invoice->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form class="modal-content" method="POST" action="{{ route('portal.invoices.dispute', $invoice->id) }}">
                        @csrf
                        <div class="modal-header"><h5 class="modal-title">Dispute invoice {{ $invoice->invoice_no }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                        <div class="modal-body">
                            <label class="form-label" for="reason-{{ $invoice->id }}">What is wrong with it?</label>
                            <textarea id="reason-{{ $invoice->id }}" name="reason" rows="4" class="form-control" required placeholder="For example: weight billed is 25 MT, LR shows 24.15 MT"></textarea>
                            <div class="form-text">Our accounts team will reply. Payment reminders for this invoice stop until it is resolved.</div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-danger">Send dispute</button></div>
                    </form>
                </div>
            </div>
        @endif
    @endforeach
@endsection
