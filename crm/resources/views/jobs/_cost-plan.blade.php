{{-- The cost plan (variables from jobs._cost-and-sell): one row per cost as the vendor's bill shows it, oldest first, in the
     columns of the cost sheet the office keeps (charge, vendor, bill no. and date, rate, qty, basic, GST % and GST, total,
     bill scan, payable by). A row with no bill number is a planned cost until the bill comes. Rows are added and changed
     here in one step; approve, send back, submit, attach and delete work as before. Amounts are in ₹. --}}
@php
    $plan = app(\App\Services\Jobs\CostPlan::class);
    $planRows = $expenses->sortBy('id')->values();
    $planHeads = \App\Models\ChargeHead::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']);
    $planVendors = \App\Models\Vendor::where('is_active', true)->orderBy('name')->get(['id', 'name', 'payment_terms_days']);
    $canAddRow = auth()->user()->can('expenses.create');
    $planOpenRow = old('_cost_plan_row');
    $amounts = fn ($e) => [
        'basic' => round((float) $e->basic_amount * $inr($e), 2),
        'gst' => round(((float) $e->cgst_amount + (float) $e->sgst_amount + (float) $e->igst_amount) * $inr($e), 2),
        'total' => round((float) $e->total_amount * $inr($e), 2),
    ];
    $live = $planRows->where('status', '!=', 'rejected');
    $sumOf = fn ($rows) => ['basic' => $rows->sum(fn ($e) => $amounts($e)['basic']), 'gst' => $rows->sum(fn ($e) => $amounts($e)['gst']), 'total' => $rows->sum(fn ($e) => $amounts($e)['total'])];
    $plannedRows = $live->filter(fn ($e) => ! $e->vendor_bill_id && ! $e->lr_register_id);
    $actualRows = $live->reject(fn ($e) => ! $e->vendor_bill_id && ! $e->lr_register_id);
    $planned = $sumOf($plannedRows);
    $actual = $sumOf($actualRows);
    $cols = 14;
@endphp
<details class="card sec mb-3" id="cost-plan" data-remember="cs-expenses" open>
    <summary>
        <h2>Cost plan</h2>
        <span class="sec-meta">
            {{ $planRows->count() }} {{ \Illuminate\Support\Str::plural('row', $planRows->count()) }}
            @if ($waitingCosts->isNotEmpty()) · {{ $waitingCosts->count() }} to approve @endif
            @if ($plannedRows->isNotEmpty()) · {{ $plannedRows->count() }} awaiting bill @endif
        </span>
        <span class="sec-actions">
            @if ($canApproveCost && $waitingCosts->count() > 1)
                <form method="POST" action="{{ route('job-costs.approve-all', $job) }}" data-confirm="Approve all {{ $waitingCosts->count() }} costs waiting approval on this job?">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-check2-all me-1" aria-hidden="true"></i> Approve all ({{ $waitingCosts->count() }})</button>
                </form>
            @endif
            @can('expenses.export')
                @if ($planRows->isNotEmpty())
                    <a data-download data-share href="{{ route('cost-plan.export', $job) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i> Excel</a>
                @endif
            @endcan
            @if ($canAddRow)
                <a href="{{ route('expenses.create', $job) }}" class="btn btn-sm btn-outline-secondary" title="The full form: vehicle, currency, basis, reverse charge"><i class="bi bi-ui-checks me-1" aria-hidden="true"></i> Full form</a>
            @endif
        </span>
    </summary>
    <div class="card-body py-2 text-muted-2" style="font-size: .8rem;">
        Every cost of this job, as the vendor's bill shows it. A row without a bill number is <strong>planned</strong> until the bill comes;
        entering the bill number and date makes the vendor bill, which then appears under Vendor payments.
    </div>
    <div class="table-wrap">
        <table class="table table-stack mb-0 cost-plan">
            <caption class="visually-hidden">The job's costs as the vendors' bills show them</caption>
            <thead>
                <tr>
                    <th scope="col">Charge head</th>
                    <th scope="col">Vendor</th>
                    <th scope="col">Bill no.</th>
                    <th scope="col">Bill date</th>
                    <th scope="col" class="text-end">Rate</th>
                    <th scope="col" class="text-end">Qty</th>
                    <th scope="col" class="text-end">Basic</th>
                    <th scope="col" class="text-end">GST %</th>
                    <th scope="col" class="text-end">GST</th>
                    <th scope="col" class="text-end">Total</th>
                    <th scope="col">Bill</th>
                    <th scope="col">Payable by</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($planRows as $expense)
                    @php
                        $a = $amounts($expense);
                        [$t, $label] = $expenseStatus[$expense->status] ?? ['grey', ucfirst($expense->status)];
                        $bill = $expense->vendorBill;
                        $isPlanned = ! $bill && ! $expense->lr_register_id;
                        $open = in_array($expense->status, ['draft', 'rejected', 'submitted'], true);
                        $editHere = $open && $canEditCost && $plan->editable($expense);
                        $gstPct = \App\Services\Jobs\CostPlan::gstPercent($expense);
                        $roundOff = round((float) $expense->round_off * $inr($expense), 2);
                        $hasScan = $expense->attachments->isNotEmpty() || filled($bill?->attachment_path);
                        $due = $bill?->due_date;
                        $owing = $bill && $bill->balanceDue() > 0.5;
                        $dueTone = match (true) {
                            ! $due => '',
                            ! $owing => 'text-success',
                            $due->isPast() && ! $due->isToday() => 'text-danger fw-650',
                            $due->lte(today()->addDays(\App\Services\Jobs\CostPlan::DUE_SOON_DAYS)) => 'text-wait fw-650',
                            default => '',
                        };
                    @endphp
                    <tr>
                        <td class="stack-full" data-label="Charge head">
                            <span class="fw-650">{{ $expense->chargeHead?->name ?? '—' }}</span>
                            @if ($isPlanned) <span class="badge-soft badge-amber ms-1" title="No vendor bill yet: a planned cost">Planned</span>
                            @elseif ($expense->is_provisional) <span class="badge-soft badge-amber ms-1" title="An estimate until the actual bill comes">provisional</span>@endif
                            @if ($expense->narration_text)<span class="sub-line">{{ $expense->narration_text }}</span>@endif
                            @if ($expense->jobVehicle)<span class="sub-line">{{ $expense->jobVehicle->vehicle_no }}</span>@endif
                            @if ($expense->status === 'rejected' && $expense->rejection_reason)
                                <span class="sub-line text-danger">Sent back{{ $expense->approver ? ' by ' . $expense->approver->name : '' }}: “{{ $expense->rejection_reason }}”</span>
                            @endif
                        </td>
                        <td data-label="Vendor">{{ $expense->vendor?->name ?? '—' }}</td>
                        <td data-label="Bill no." class="num">
                            @if ($bill)
                                @if ($canSeeBills)<a href="{{ route('vendor-bills.show', $bill) }}" class="table-link">{{ $bill->bill_no }}</a>@else{{ $bill->bill_no }}@endif
                            @elseif ($expense->lr_register_id)
                                <span class="badge-soft badge-blue" title="Trip freight, paid to the transporter on the truck's Cost and Sell">LR {{ $expense->lrRegister?->lr_no }}</span>
                            @else
                                <span class="text-wait">Awaiting bill</span>
                            @endif
                        </td>
                        <td data-label="Bill date" class="num text-nowrap">@if ($bill) @shortdate($bill->bill_date) @else — @endif</td>
                        <td class="text-end num" data-label="Rate">@money($expense->rate)</td>
                        <td class="text-end num" data-label="Qty">{{ rtrim(rtrim(number_format((float) $expense->quantity, 2), '0'), '.') }}</td>
                        <td class="text-end num" data-label="Basic">@money($a['basic'])</td>
                        <td class="text-end num" data-label="GST %" title="{{ (float) $expense->igst_percent > 0 ? 'IGST' : ((float) $expense->cgst_percent > 0 ? 'CGST ' . (float) $expense->cgst_percent . '% + SGST ' . (float) $expense->sgst_percent . '%' : 'No GST') }}">{{ rtrim(rtrim(number_format($gstPct, 2), '0'), '.') }}%</td>
                        <td class="text-end num" data-label="GST">@money($a['gst'])</td>
                        <td class="text-end num fw-650" data-label="Total">
                            @money($a['total'])
                            @if (abs($roundOff) >= 0.01)<span class="sub-line fw-normal" title="Rounded to the rupee">round-off {{ $roundOff > 0 ? '+' : '−' }}{{ $money(abs($roundOff)) }}</span>@endif
                        </td>
                        <td data-label="Bill">
                            @forelse ($expense->attachments as $file)
                                <a data-download href="{{ route('expense-attachments.open', $file) }}" target="_blank" rel="noopener" class="table-link d-block text-nowrap" title="{{ $file->original_name }}"><i class="bi bi-paperclip" aria-hidden="true"></i> {{ \Illuminate\Support\Str::limit($file->original_name, 14) }}</a>
                            @empty
                                @if ($hasScan)<span class="text-muted-2" title="Scan kept on the vendor bill"><i class="bi bi-paperclip" aria-hidden="true"></i> on bill</span>
                                @elseif ($bill)<span class="text-wait">No scan</span>
                                @else <span class="text-muted-2">—</span>@endif
                            @endforelse
                        </td>
                        <td data-label="Payable by" class="num text-nowrap {{ $dueTone }}">
                            @if ($due)
                                @shortdate($due)
                                <span class="sub-line fw-normal">
                                    @if (! $owing) paid
                                    @elseif ($due->isPast() && ! $due->isToday()) overdue
                                    @else {{ $bill->bill_date ? (int) $bill->bill_date->diffInDays($due) : $plan->creditDays($expense->vendor) }} days
                                    @endif
                                </span>
                            @elseif ($expense->lr_register_id)
                                <span class="text-muted-2">on the LR</span>
                            @else — @endif
                        </td>
                        <td data-label="Status"><span class="badge-soft badge-{{ $t }}">{{ $label }}</span></td>
                        <td class="text-end stack-full">
                            <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                @if ($expense->status === 'submitted' && $canApproveCost)
                                    <form method="POST" action="{{ route('expenses.approve', $expense) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-success" aria-label="Approve {{ $expense->chargeHead?->name }} ₹ {{ $money($a['basic']) }}" title="Approve"><i class="bi bi-check-lg" aria-hidden="true"></i></button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#exp-back-{{ $expense->id }}"
                                            aria-expanded="false" aria-controls="exp-back-{{ $expense->id }}" aria-label="Send back {{ $expense->chargeHead?->name }}" title="Send back"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                @endif
                                @if (in_array($expense->status, ['draft', 'rejected'], true) && $canEditCost)
                                    <form method="POST" action="{{ route('expenses.submit', $expense) }}">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="btn btn-sm btn-outline-primary" title="Submit for approval"><i class="bi bi-send me-1" aria-hidden="true"></i>Submit</button>
                                    </form>
                                @endif
                                @if ($editHere)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#cp-edit-{{ $expense->id }}"
                                            aria-expanded="{{ $planOpenRow === (string) $expense->id ? 'true' : 'false' }}" aria-controls="cp-edit-{{ $expense->id }}" aria-label="Edit {{ $expense->chargeHead?->name }}" title="Edit"><i class="bi bi-pencil" aria-hidden="true"></i></button>
                                @elseif ($open && $canEditCost)
                                    <a href="{{ route('expenses.edit', $expense) }}" class="btn btn-sm btn-outline-secondary" aria-label="Edit {{ $expense->chargeHead?->name }}" title="Edit"><i class="bi bi-pencil" aria-hidden="true"></i></a>
                                @endif
                                @if ($canAttach)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#exp-file-{{ $expense->id }}"
                                            aria-expanded="false" aria-controls="exp-file-{{ $expense->id }}" aria-label="Attach a bill scan to {{ $expense->chargeHead?->name }}" title="Attach bill scan"><i class="bi bi-paperclip" aria-hidden="true"></i></button>
                                @endif
                                @if (in_array($expense->status, ['draft', 'rejected'], true) && $canDeleteCost && ! $expense->lr_register_id)
                                    <form method="POST" action="{{ route('expenses.destroy', $expense) }}" data-confirm="Delete this {{ $expense->chargeHead?->name }} cost of ₹ {{ $money($a['total']) }}?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $expense->chargeHead?->name }}" title="Delete"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @if ($editHere)
                        <tr class="collapse {{ $planOpenRow === (string) $expense->id ? 'show' : '' }}" id="cp-edit-{{ $expense->id }}">
                            <td colspan="{{ $cols }}" class="stack-full" style="background: var(--surface-2);">
                                @include('jobs._cost-plan-form', ['row' => $expense])
                            </td>
                        </tr>
                    @endif
                    @if ($expense->status === 'submitted' && $canApproveCost)
                        <tr class="collapse" id="exp-back-{{ $expense->id }}">
                            <td colspan="{{ $cols }}" class="stack-full" style="background: var(--surface-2);">
                                <form method="POST" action="{{ route('expenses.reject', $expense) }}" class="row g-2 align-items-end">
                                    @csrf @method('PATCH')
                                    <div class="col-12 col-md-9">
                                        <label class="form-label" for="back-reason-{{ $expense->id }}">Why is it sent back? <span class="text-danger">*</span></label>
                                        <input id="back-reason-{{ $expense->id }}" type="text" name="reason" maxlength="500" class="form-control form-control-sm" required placeholder="e.g. Rate does not match the agreed ₹ 3,500; attach the bill">
                                    </div>
                                    <div class="col-12 col-md-3 d-grid">
                                        <button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i> Send back</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endif
                    @if ($canAttach)
                        <tr class="collapse" id="exp-file-{{ $expense->id }}">
                            <td colspan="{{ $cols }}" class="stack-full" style="background: var(--surface-2);">
                                <form method="POST" action="{{ route('expense-attachments.store', $expense) }}" enctype="multipart/form-data" class="row g-2 align-items-end">
                                    @csrf
                                    <div class="col-12 col-md-9">
                                        <label class="form-label" for="exp-files-{{ $expense->id }}">Bill or receipt (PDF or photo, up to {{ \App\Models\ExpenseAttachment::MAX_KB / 1024 }} MB each)</label>
                                        <input id="exp-files-{{ $expense->id }}" type="file" name="files[]" multiple accept=".pdf,.jpg,.jpeg,.png" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-12 col-md-3 d-grid">
                                        <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i> Attach</button>
                                    </div>
                                </form>
                                @if ($expense->attachments->isNotEmpty() && $canEditCost)
                                    <ul class="list-unstyled mt-2 mb-0" style="font-size: .84rem;">
                                        @foreach ($expense->attachments as $file)
                                            <li class="d-flex align-items-center gap-2 py-1">
                                                <a data-download href="{{ route('expense-attachments.open', $file) }}" target="_blank" rel="noopener" class="table-link"><i class="bi bi-paperclip" aria-hidden="true"></i> {{ $file->original_name }}</a>
                                                <form method="POST" action="{{ route('expense-attachments.destroy', $file) }}" data-confirm="Remove {{ $file->original_name }}?">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-link text-danger p-0" aria-label="Remove {{ $file->original_name }}">remove</button>
                                                </form>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="{{ $cols }}" class="stack-full text-center text-muted-2 py-4">No costs yet. Add the first row below, with or without its bill.</td></tr>
                @endforelse
            </tbody>
            @if ($planRows->isNotEmpty())
                <tfoot>
                    @foreach (array_filter([
                        $plannedRows->isNotEmpty() ? ['Planned', 'no bill yet', $planned, 'text-wait'] : null,
                        $plannedRows->isNotEmpty() && $actualRows->isNotEmpty() ? ['Actual', 'on a bill or LR', $actual, ''] : null,
                        ['Total', 'sent-back costs not counted', ['basic' => $planned['basic'] + $actual['basic'], 'gst' => $planned['gst'] + $actual['gst'], 'total' => $planned['total'] + $actual['total']], 'fw-650'],
                    ]) as [$what, $note, $sum, $cls])
                        <tr class="{{ $cls }}" style="background: var(--surface-2);">
                            <th scope="row" colspan="6" class="stack-full {{ $cls }}">{{ $what }} <span class="fw-normal text-muted-2">· {{ $note }}</span></th>
                            <td class="text-end num" data-label="Basic">₹ @money($sum['basic'])</td>
                            <td class="stack-hide"></td>
                            <td class="text-end num" data-label="GST">₹ @money($sum['gst'])</td>
                            <td class="text-end num" data-label="Total">₹ @money($sum['total'])</td>
                            <td class="stack-hide" colspan="4"></td>
                        </tr>
                    @endforeach
                </tfoot>
            @endif
        </table>
    </div>
    @if ($canAddRow)
        <div class="card-body border-top" id="cost-plan-add">
            <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-2">
                <h3 class="h6 mb-0"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add a cost</h3>
                <span class="form-text m-0">
                    No bill yet? Leave the bill no. empty. Payable by fills itself: bill date + vendor's credit days ({{ $plan->creditDays(null) }} if none set).
                </span>
            </div>
            @include('jobs._cost-plan-form', ['row' => null])
        </div>
    @endif
</details>

@push('scripts')
    <script>
        // Cost plan rows: basic, GST and the rounded total as they are typed; payable-by suggested from the bill date and the vendor's credit days.
        (() => {
            const money = (v) => v.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const refresh = (form) => {
                const num = (sel) => parseFloat(form.querySelector(sel)?.value) || 0;
                const basic = Math.round(num('[data-cp-rate]') * num('[data-cp-qty]') * 100) / 100;
                const tax = Math.round(basic * num('[data-cp-gst]')) / 100;
                form.querySelector('[data-cp-basic]').textContent = money(basic);
                form.querySelector('[data-cp-tax]').textContent = money(tax);
                form.querySelector('[data-cp-total]').textContent = Math.round(basic + tax + 1e-9).toLocaleString('en-IN');
                const hasBill = (form.querySelector('[data-cp-bill-no]')?.value || '').trim() !== '';
                form.querySelector('[data-cp-hint]').textContent = hasBill ? '' : 'No bill number: saved as a planned cost';
            };
            const suggestion = (form) => {
                const date = form.querySelector('[data-cp-bill-date]')?.value;
                const opt = form.querySelector('[data-cp-vendor]')?.selectedOptions[0];
                if (!date) return '';
                const d = new Date(date + 'T00:00:00');
                d.setDate(d.getDate() + (parseInt(opt?.dataset.days, 10) || {{ $plan->creditDays(null) }}));
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            };
            const suggestDue = (form) => {
                const due = form.querySelector('[data-cp-due]');
                if (due && !due.dataset.typed) due.value = suggestion(form);
            };
            document.querySelectorAll('[data-cost-plan-form]').forEach((form) => {
                const due = form.querySelector('[data-cp-due]');
                // A payable date other than the bill date plus credit days was typed by someone: it is kept.
                if (due?.value && due.value !== suggestion(form)) due.dataset.typed = '1';
                due?.addEventListener('input', () => { due.dataset.typed = due.value ? '1' : ''; });
                form.addEventListener('input', (e) => { if (e.target !== due) { refresh(form); if (e.target.matches('[data-cp-bill-date]')) suggestDue(form); } });
                form.addEventListener('change', (e) => { if (e.target.matches('[data-cp-vendor], [data-cp-bill-date]')) suggestDue(form); refresh(form); });
                refresh(form);
            });
        })();
    </script>
@endpush
