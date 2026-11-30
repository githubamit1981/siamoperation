@extends('layouts.app')

@section('title', 'Record a receipt')

@section('content')
    <div class="page-head">
        <div>
            <h1>Record a receipt</h1>
            <p>Pick the customer to load their open invoices, then allocate the money across them.</p>
        </div>
        <a href="{{ route('receipts.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> Back
        </a>
    </div>

    {{-- Step 1: choose the customer, which reloads with their open invoices. --}}
    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="customer_pick">Customer</label>
                    <select id="customer_pick" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">Select a customer…</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected($selectedCustomerId == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($advice)<input type="hidden" name="payment_advice_id" value="{{ $advice->id }}">@endif
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit">Load invoices</button>
                </div>
            </form>
        </div>
    </div>

    @if ($selectedCustomerId)
        <form method="POST" action="{{ route('receipts.store') }}" novalidate>
            @csrf
            <input type="hidden" name="customer_id" value="{{ $selectedCustomerId }}">
            @if ($advice)
                <input type="hidden" name="payment_advice_id" value="{{ $advice->id }}">
                <div class="alert alert-info py-2" style="font-size:.86rem;"><i class="bi bi-cash-coin me-1"></i> From the payment {{ $advice->customer?->name }} reported on the portal: ₹ @money($advice->amount), {{ $advice->reference_no }}, paid {{ $advice->paid_on?->format('d M Y') }}. Saving this receipt confirms it and tells the customer.</div>
            @endif

            <div class="row g-3">
                <div class="col-lg-5">
                    <div class="form-section">
                        <h6><i class="bi bi-wallet2"></i> Receipt</h6>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="receipt_date">Date <span class="text-danger">*</span></label>
                                <input id="receipt_date" type="date" name="receipt_date"
                                       value="{{ old('receipt_date', $advice?->paid_on?->toDateString() ?? now()->toDateString()) }}" class="form-control" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="amount">Amount <span class="text-danger">*</span></label>
                                <input id="amount" type="number" step="0.01" min="0.01" name="amount"
                                       value="{{ old('amount', $advice?->amount) }}" class="form-control text-end" required data-total>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="mode">Mode</label>
                                <select id="mode" name="mode" class="form-select">
                                    @foreach (['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash', 'Bank transfer'] as $mode)
                                        <option value="{{ $mode }}" @selected(old('mode', $advice?->mode) === $mode)>{{ $mode }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="reference_no">UTR / reference</label>
                                <input id="reference_no" type="text" name="reference_no"
                                       value="{{ old('reference_no', $advice?->reference_no) }}" class="form-control">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="billing_entity_id">Received by</label>
                                <select id="billing_entity_id" name="billing_entity_id" class="form-select">
                                    <option value="">Not specified</option>
                                    @foreach ($entities as $entity)
                                        <option value="{{ $entity->id }}" @selected(old('billing_entity_id') == $entity->id)>{{ $entity->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="currency_id">Currency</label>
                                <select id="currency_id" name="currency_id" class="form-select">
                                    @foreach ($currencies as $currency)
                                        <option value="{{ $currency->id }}"
                                                @selected(old('currency_id', $currencies->firstWhere('code', 'INR')?->id) == $currency->id)>
                                            {{ $currency->code }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="exchange_rate">Ex. rate <span class="text-danger">*</span></label>
                                <input id="exchange_rate" type="number" step="0.000001" name="exchange_rate"
                                       value="{{ old('exchange_rate', 1) }}" class="form-control text-end" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="remarks">Remarks</label>
                                <textarea id="remarks" name="remarks" rows="2" class="form-control">{{ old('remarks') }}</textarea>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <h6><i class="bi bi-check2-square"></i> Allocation</h6>
                        <table class="table mb-0">
                            <tbody>
                                <tr><td class="text-muted-2">Receipt amount</td><td class="text-end num" id="sum-receipt">0.00</td></tr>
                                <tr><td class="text-muted-2">Allocated</td><td class="text-end num" id="sum-allocated">0.00</td></tr>
                                <tr>
                                    <td class="text-muted-2 fw-650">Unallocated</td>
                                    <td class="text-end num fw-650" id="sum-unallocated">0.00</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="form-text mt-2" style="font-size: .74rem;">
                            Money left unallocated is recorded as an on-account balance against the customer.
                            <strong>TDS deducted</strong> is not money received: enter it against the invoice it was cut from, and it will settle that part of the invoice and be listed under Reports &rsaquo; TDS receivable.
                        </div>
                    </div>
                </div>

                <div class="col-lg-7">
                    <div class="card">
                        <div class="card-header">
                            <h2>Open invoices</h2>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="auto-allocate">
                                Allocate oldest first
                            </button>
                        </div>
                        <div class="table-wrap">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Invoice</th>
                                        <th class="d-none d-md-table-cell">Date</th>
                                        <th>Ageing</th>
                                        <th class="text-end">Balance</th>
                                        <th class="text-end" style="width: 120px;">Cash received</th>
                                        <th class="text-end" style="width: 120px;" title="Tax the customer deducted at source and paid to the tax department. It settles this much of the invoice but is not money in the bank.">TDS deducted</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($openInvoices as $invoice)
                                        <tr>
                                            <td>
                                                <a href="{{ route('invoices.show', $invoice) }}" class="table-link num">{{ $invoice->invoice_no }}</a>
                                            </td>
                                            <td class="d-none d-md-table-cell num">@shortdate($invoice->invoice_date)</td>
                                            <td>
                                                @php $bucket = $invoice->ageingBucket(); @endphp
                                                <span class="badge-soft badge-{{ match ($bucket) {
                                                    'Not due' => 'grey', '0-30' => 'blue', '31-60' => 'amber', default => 'red',
                                                } }}">{{ $bucket }}</span>
                                            </td>
                                            <td class="text-end num fw-650" data-balance="{{ $invoice->balanceDue() }}">
                                                @money($invoice->balanceDue())
                                            </td>
                                            <td>
                                                <input type="number" step="0.01" min="0" max="{{ $invoice->balanceDue() }}"
                                                       name="allocations[{{ $invoice->id }}]" value="{{ old('allocations.' . $invoice->id, $advice && $advice->invoice_id === $invoice->id ? min((float) $advice->amount, $invoice->balanceDue()) : null) }}"
                                                       class="form-control form-control-sm text-end" data-alloc placeholder="0.00">
                                            </td>
                                            <td>
                                                <input type="number" step="0.01" min="0" max="{{ $invoice->balanceDue() }}"
                                                       name="tds[{{ $invoice->id }}]" value="{{ old('tds.' . $invoice->id) }}"
                                                       class="form-control form-control-sm text-end" placeholder="0.00">
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6">
                                                <div class="empty-state">
                                                    <i class="bi bi-check-circle"></i>
                                                    <p>This customer has no open invoices. The receipt will be held on account.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2 justify-content-end mt-3">
                <a href="{{ route('receipts.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg me-1"></i> Record receipt
                </button>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
<script>
    (function () {
        const total = document.querySelector('[data-total]');
        if (!total) return;

        const allocs = Array.from(document.querySelectorAll('[data-alloc]'));
        const money = (n) => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function recalc() {
            const receipt = parseFloat(total.value) || 0;
            const allocated = allocs.reduce((sum, el) => sum + (parseFloat(el.value) || 0), 0);
            const unallocated = receipt - allocated;

            document.getElementById('sum-receipt').textContent = money(receipt);
            document.getElementById('sum-allocated').textContent = money(allocated);

            const cell = document.getElementById('sum-unallocated');
            cell.textContent = money(unallocated);
            cell.classList.toggle('text-danger', unallocated < -0.001);
        }

        total.addEventListener('input', recalc);
        allocs.forEach((el) => el.addEventListener('input', recalc));

        // Spread the receipt across invoices oldest first, capped at each balance.
        document.getElementById('auto-allocate')?.addEventListener('click', () => {
            let remaining = parseFloat(total.value) || 0;

            allocs.forEach((el) => {
                const balance = parseFloat(el.closest('tr').querySelector('[data-balance]').dataset.balance) || 0;
                const apply = Math.min(remaining, balance);
                el.value = apply > 0 ? apply.toFixed(2) : '';
                remaining = Math.max(0, remaining - apply);
            });

            recalc();
        });

        recalc();
    })();
</script>
@endpush
