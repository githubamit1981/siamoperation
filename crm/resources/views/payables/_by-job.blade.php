{{-- What is still to pay, job by job (see JobPayables): a header per job, then its open vendor bills (approve / pay / TDS,
     from vendor-payments._rows) and its trucks' LR advances and balances, each with a Pay form.
     Needs $groups (JobPayables::groups items), $payables (VendorPayables), $back (URL to come back to after paying). --}}
@php
    $canPay = auth()->user()->can('vendor_payments.create');
    $fmt = fn ($v) => \App\Support\Format::money($v);
@endphp
@foreach ($groups as $group)
    @php
        $job = $group['job'];
        $route = collect([$job->loadingPoint?->name, $job->deliveryPoint?->name])->filter()->implode(' → ');
    @endphp
    <div class="pbj-job {{ $loop->first ? '' : 'border-top' }}">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2" style="background: var(--surface-2);">
            <div>
                <a href="{{ route('jobs.show', $job) }}#tab-costs" class="table-link fw-650">{{ $job->job_no }}</a>
                @if ($group['overdue'])<span class="badge-soft badge-red ms-1">Overdue</span>@endif
                <span class="sub-line">
                    {{ $job->customer?->name ?? '-' }}
                    &middot; {{ \Illuminate\Support\Str::headline((string) $job->operation_type) }}{{ $job->shipment_type ? ' ' . strtolower(\Illuminate\Support\Str::headline($job->shipment_type)) : '' }}
                    @if ($route) &middot; {{ $route }} @endif
                </span>
            </div>
            <div class="text-end">
                <span class="stat-label d-block">Still to pay</span>
                <strong class="num">₹ {{ $fmt($group['owed']) }}</strong>
            </div>
        </div>

        @if ($group['bills']->isNotEmpty())
            <div class="table-wrap">
                @include('vendor-payments._rows', ['bills' => $group['bills'], 'payables' => $payables, 'showJob' => false, 'backToPayments' => $back, 'lrPaid' => $group['lr_paid']])
            </div>
        @endif

        @if ($group['lr_dues']->isNotEmpty())
            <div class="table-wrap">
                <table class="table table-stack mb-0 align-middle">
                    <caption class="visually-hidden">Transporter advances and trip balances still to pay on job {{ $job->job_no }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">LR / truck</th>
                            <th scope="col">To pay</th>
                            <th scope="col">LR date</th>
                            <th scope="col" class="text-end">Amount</th>
                            <th scope="col">Status</th>
                            <th scope="col"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($group['lr_dues'] as $due)
                            @php
                                $lr = $due['lr'];
                                $formId = 'lr-pay-' . $lr->id . '-' . $due['part'];
                                $expense = $lr->freightExpense;
                                $payOpen = $canPay && ! $due['blocked'];
                            @endphp
                            <tr>
                                <td class="stack-full">
                                    <span class="fw-650">LR {{ $lr->lr_no }}</span>
                                    <span class="sub-line">{{ $lr->vehicle_no ?: 'No vehicle' }} &middot; {{ $lr->transporter?->name ?? 'No transporter set' }}</span>
                                </td>
                                <td data-label="To pay">{{ $due['part'] === 'advance' ? 'Trip advance' : 'Trip balance' }}</td>
                                <td data-label="LR date" class="text-nowrap">@shortdate($lr->lr_date)</td>
                                <td class="text-end num fw-650 text-wait" data-label="Amount">₹ {{ $fmt($due['amount']) }}</td>
                                <td data-label="Status">
                                    @if ($due['blocked'])
                                        <span class="badge-soft badge-grey">{{ $due['blocked'] }}</span>
                                    @else
                                        <span class="badge-soft badge-blue">Ready to pay</span>
                                    @endif
                                    <span class="sub-line">Freight cost: {{ $expense ? \Illuminate\Support\Str::headline($expense->status) : 'not booked' }}</span>
                                </td>
                                <td class="text-end">
                                    @if ($payOpen)
                                        <button type="button" class="btn btn-sm btn-primary text-nowrap" data-bs-toggle="collapse" data-bs-target="#{{ $formId }}"
                                                aria-expanded="false" aria-controls="{{ $formId }}"><i class="bi bi-cash me-1" aria-hidden="true"></i> Pay</button>
                                    @endif
                                </td>
                            </tr>
                            @if ($payOpen)
                                <tr class="collapse" id="{{ $formId }}">
                                    <td colspan="6" class="stack-full" style="background: var(--surface-2);">
                                        <form method="POST" action="{{ route('lr-dues.pay', $lr) }}" class="row g-2 align-items-end">
                                            @csrf
                                            <input type="hidden" name="part" value="{{ $due['part'] }}">
                                            <input type="hidden" name="back" value="{{ $back }}">
                                            <div class="col-6 col-md-3">
                                                <label class="form-label" for="{{ $formId }}-amt">Amount ₹ <span class="text-danger">*</span></label>
                                                <input id="{{ $formId }}-amt" type="number" step="0.01" min="0.01" name="amount" value="{{ $due['amount'] }}"
                                                       class="form-control form-control-sm text-end" required
                                                       @if ($due['part'] === 'balance') readonly title="The trip balance is paid in full" @else max="{{ round((float) $lr->trip_freight - (float) $lr->tds_amount, 2) }}" @endif>
                                            </div>
                                            <div class="col-6 col-md-3">
                                                <label class="form-label" for="{{ $formId }}-date">Paid on <span class="text-danger">*</span></label>
                                                <input id="{{ $formId }}-date" type="date" name="payment_date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label" for="{{ $formId }}-mode">Mode</label>
                                                <select id="{{ $formId }}-mode" name="mode" class="form-select form-select-sm">
                                                    @foreach (['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash', 'Bank transfer'] as $mode)
                                                        <option value="{{ $mode }}">{{ $mode }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label" for="{{ $formId }}-ref">UTR / cheque</label>
                                                <input id="{{ $formId }}-ref" type="text" name="reference_no" maxlength="60" class="form-control form-control-sm">
                                            </div>
                                            <div class="col-12 col-md-2 d-grid">
                                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Record payment</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endforeach
