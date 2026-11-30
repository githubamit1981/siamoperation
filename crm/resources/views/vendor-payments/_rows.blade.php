{{-- Vendor bills as rows to decide on: the bill, payable by (overdue, due soon, MSME), total, TDS, net to pay, paid,
     balance, status (not ready and why, waiting approval, ready to pay, part paid, paid), and the action that fits:
     Approve (Admin), Record payment (approved bills only), TDS (before anything is paid).
     Needs $bills, $payables (VendorPayables); optional $showJob (a job column), $backToJob (job id), $backToPayments (URL),
     $lrPaid (bill id => already paid on the LRs of the trucks whose freight is on the bill: advance, and balance once paid). --}}
@php
    $showJob ??= false;
    $backToJob ??= null;
    $backToPayments ??= null;
    $lrPaid ??= [];
    $canApproveBill = auth()->user()->can('vendor_bills.approve');
    $canPayBill = auth()->user()->can('vendor_payments.create');
    $canTds = auth()->user()->can('vendor_bills.edit');
    $cols = $showJob ? 9 : 8;
    $fmt = fn ($v) => \App\Support\Format::money($v);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
@endphp
<table class="table table-stack mb-0 align-middle">
    <caption class="visually-hidden">Vendor bills, what is still to pay and what to do next</caption>
    <thead>
        <tr>
            <th scope="col">Bill</th>
            @if ($showJob)<th scope="col">Job</th>@endif
            <th scope="col">Payable by</th>
            <th scope="col" class="text-end">Bill total</th>
            <th scope="col" class="text-end">TDS</th>
            <th scope="col" class="text-end">Net to pay</th>
            <th scope="col" class="text-end">Balance</th>
            <th scope="col">Status</th>
            <th scope="col"><span class="visually-hidden">Actions</span></th>
        </tr>
    </thead>
    <tbody>
        @foreach ($bills as $vb)
            @php
                $state = $payables->state($vb);
                $due = max(0, round($vb->balanceDue(), 2));
                $overdue = $payables->overdue($vb);
                $soon = $payables->dueSoon($vb);
                $msmeBy = $payables->msmePayBy($vb);
                $tdsOpen = $canTds && (float) $vb->paid_amount <= 0 && ! in_array($vb->status, ['paid', 'rejected'], true);
                $payOpen = $canPayBill && $due > 0 && in_array($state['key'], ['ready', 'part_paid'], true);
            @endphp
            <tr>
                <td class="stack-full">
                    <a href="{{ route('vendor-bills.show', $vb) }}" class="table-link fw-650">{{ $vb->bill_no }}</a>
                    <span class="sub-line">{{ $vb->vendor?->name }} · @shortdate($vb->bill_date)</span>
                </td>
                @if ($showJob)
                    <td data-label="Job">
                        @if ($vb->job)
                            <a href="{{ route('jobs.show', $vb->job) }}#tab-costs" class="table-link">{{ $vb->job->job_no }}</a>
                            <span class="sub-line">{{ $vb->job->customer?->name }}</span>
                        @else
                            <span class="text-muted-2">No job</span>
                        @endif
                    </td>
                @endif
                <td data-label="Payable by" class="text-nowrap">
                    @if ($vb->due_date)
                        <span class="{{ $overdue ? 'text-danger fw-650' : ($soon ? 'text-wait fw-650' : '') }}">@shortdate($vb->due_date)</span>
                        @if ($overdue)<span class="sub-line text-danger">Overdue {{ (int) $vb->due_date->diffInDays(today()) }} d</span>
                        @elseif ($soon)<span class="sub-line text-wait">Due soon</span>@endif
                    @else
                        <span class="text-muted-2">Not set</span>
                    @endif
                    @if ($msmeBy)
                        <span class="badge-soft badge-{{ $msmeBy->lt(today()) ? 'red' : ($msmeBy->lte(today()->addDays(7)) ? 'amber' : 'blue') }} mt-1 d-inline-block"
                              title="MSME vendor {{ $vb->vendor->udyam_no }}: pay within 45 days of the bill date (MSMED Act)">MSME · by @shortdate($msmeBy)</span>
                    @endif
                </td>
                <td class="text-end num" data-label="Bill total">₹ {{ $fmt($vb->total_amount) }}</td>
                <td class="text-end num" data-label="TDS">
                    ₹ {{ $fmt($vb->tds_amount) }}
                    <span class="sub-line">{{ $vb->tds_percent !== null ? $pct($vb->tds_percent) . '%' : ((float) $vb->tds_amount > 0 ? 'typed' : 'none') }}</span>
                </td>
                <td class="text-end num" data-label="Net to pay">
                    ₹ {{ $fmt($vb->payable_amount) }}
                    @if ((float) $vb->paid_amount > 0)<span class="sub-line">₹ {{ $fmt($vb->paid_amount) }} paid</span>@endif
                    @if (($lrPaid[$vb->id] ?? 0) > 0)<span class="sub-line text-wait" title="Paid to the transporter on the truck's LR (trip advance, and balance once paid). The bill does not take it off: pay only what is left.">₹ {{ $fmt($lrPaid[$vb->id]) }} already paid on LR</span>@endif
                </td>
                <td class="text-end num fw-650 {{ $due > 0 ? 'text-wait' : 'text-success' }}" data-label="Balance">{{ $due > 0 ? '₹ ' . $fmt($due) : 'Nil' }}</td>
                <td data-label="Status">
                    <span class="badge-soft badge-{{ $state['tone'] }}">{{ $state['label'] }}</span>
                    @foreach ($state['blockers'] as $blocker)
                        <span class="sub-line"><i class="bi bi-dot" aria-hidden="true"></i>{{ $blocker }}</span>
                    @endforeach
                </td>
                <td class="text-end">
                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                        @if ($state['key'] === 'waiting' && $canApproveBill)
                            <form method="POST" action="{{ route('vendor-bills.approve', $vb) }}">
                                @csrf @method('PATCH')
                                <button type="submit" class="btn btn-sm btn-success text-nowrap"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Approve</button>
                            </form>
                        @endif
                        @if ($payOpen)
                            <button type="button" class="btn btn-sm btn-primary text-nowrap" data-bs-toggle="collapse" data-bs-target="#vp-pay-{{ $vb->id }}"
                                    aria-expanded="false" aria-controls="vp-pay-{{ $vb->id }}"><i class="bi bi-cash me-1" aria-hidden="true"></i> Pay</button>
                        @endif
                        @if ($tdsOpen)
                            <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" data-bs-toggle="collapse" data-bs-target="#vp-tds-{{ $vb->id }}"
                                    aria-expanded="false" aria-controls="vp-tds-{{ $vb->id }}" title="Change the TDS on this bill">TDS</button>
                        @endif
                    </div>
                </td>
            </tr>
            @if ($payOpen)
                <tr class="collapse" id="vp-pay-{{ $vb->id }}">
                    <td colspan="{{ $cols }}" class="stack-full" style="background: var(--surface-2);">
                        <form method="POST" action="{{ route('vendor-bills.pay') }}" class="row g-2 align-items-end">
                            @csrf
                            <input type="hidden" name="vendor_id" value="{{ $vb->vendor_id }}">
                            @if ($backToJob)<input type="hidden" name="back_to_job" value="{{ $backToJob }}">@endif
                            @if ($backToPayments)<input type="hidden" name="back_to_payments" value="{{ $backToPayments }}">@endif
                            <input type="hidden" name="remarks" value="Bill {{ $vb->bill_no }}{{ $vb->job ? ', job ' . $vb->job->job_no : '' }}">
                            <input type="hidden" id="vp-alloc-{{ $vb->id }}" name="allocations[{{ $vb->id }}]" value="{{ $due }}">
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="vp-amt-{{ $vb->id }}">Amount ₹ <span class="text-danger">*</span></label>
                                <input id="vp-amt-{{ $vb->id }}" type="number" step="0.01" min="0.01" max="{{ $due }}" name="amount" value="{{ $due }}"
                                       class="form-control form-control-sm text-end" required data-pay-allocate="vp-alloc-{{ $vb->id }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="vp-date-{{ $vb->id }}">Paid on <span class="text-danger">*</span></label>
                                <input id="vp-date-{{ $vb->id }}" type="date" name="payment_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label" for="vp-mode-{{ $vb->id }}">Mode</label>
                                <select id="vp-mode-{{ $vb->id }}" name="mode" class="form-select form-select-sm">
                                    @foreach (['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash', 'Bank transfer'] as $mode)
                                        <option value="{{ $mode }}">{{ $mode }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label" for="vp-ref-{{ $vb->id }}">UTR / cheque</label>
                                <input id="vp-ref-{{ $vb->id }}" type="text" name="reference_no" maxlength="60" class="form-control form-control-sm">
                            </div>
                            <div class="col-12 col-md-2 d-grid">
                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Record payment</button>
                            </div>
                        </form>
                    </td>
                </tr>
            @endif
            @if ($tdsOpen)
                <tr class="collapse" id="vp-tds-{{ $vb->id }}">
                    <td colspan="{{ $cols }}" class="stack-full" style="background: var(--surface-2);">
                        <form method="POST" action="{{ route('vendor-bills.tds', $vb) }}" class="d-flex flex-wrap align-items-end gap-2">
                            @csrf @method('PATCH')
                            <div>
                                <label class="form-label" for="vp-tdsp-{{ $vb->id }}">TDS % on the basic ₹ {{ $fmt($vb->basic_amount) }}</label>
                                <div class="input-group input-group-sm" style="max-width: 10rem;">
                                    <input id="vp-tdsp-{{ $vb->id }}" type="number" step="0.001" min="0" max="{{ \App\Services\Payables\VendorPayables::MAX_TDS_PERCENT }}" name="tds_percent"
                                           value="{{ $vb->tds_percent !== null ? $pct($vb->tds_percent) : $pct($vb->vendor?->tds_percent ?? 0) }}" class="form-control text-end" required>
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm btn-primary">Save TDS</button>
                            <span class="form-text m-0">
                                Vendor's TDS % on record: {{ $pct($vb->vendor?->tds_percent ?? 0) }}%. Enter 0 for no TDS (for example a lower-deduction certificate).
                                TDS is rounded to the rupee.
                            </span>
                        </form>
                    </td>
                </tr>
            @endif
        @endforeach
    </tbody>
</table>

@once
    @push('scripts')
        <script>
            // A payment typed on a bill row is applied to that bill in full.
            document.addEventListener('input', (e) => {
                const id = e.target.dataset?.payAllocate;
                if (id) document.getElementById(id).value = e.target.value;
            });
        </script>
    @endpush
@endonce
