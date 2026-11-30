@extends('layouts.app')

@section('title', 'Cost sheet ' . $sheet->ref_no)

@section('content')
    <div class="page-head">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <h1 class="mb-0 num">{{ $sheet->ref_no }}</h1>
                <span class="badge-soft badge-{{ $sheet->status === 'locked' ? 'purple' : \App\Support\Format::statusTone($sheet->status) }}">
                    {{ ucfirst($sheet->status) }}
                </span>
                <span class="badge-soft badge-grey">Revision {{ $sheet->revision }}</span>
            </div>
            <p>
                {{ $sheet->shipper }} &middot; {{ $sheet->origin }} → {{ $sheet->destination ?? '—' }}
                @if ($sheet->approver) &middot; approved by {{ $sheet->approver->name }} @endif
            </p>
        </div>
        <div class="d-flex gap-2 no-print">
            <a href="{{ route('jobs.show', $sheet->job_id) }}" class="btn btn-outline-secondary">
                <i class="bi bi-briefcase me-1"></i> Job
            </a>
            @can('invoices.view')
                <a href="{{ route('jobs.statement', $sheet->job_id) }}" class="btn btn-outline-primary">
                    <i class="bi bi-journal-text me-1"></i> Job statement
                </a>
            @endcan
            @can('cost_sheets.create')
                @unless ($sheet->isLocked())
                    <form method="POST" action="{{ route('cost-sheets.build', $sheet->job_id) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary">
                            <i class="bi bi-arrow-clockwise me-1"></i> Rebuild
                        </button>
                    </form>
                @endunless
            @endcan
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
        </div>
    </div>

    @if ($sheet->isLocked())
        <div class="alert alert-info no-print">
            <div class="d-flex gap-2 align-items-center">
                <i class="bi bi-lock" aria-hidden="true"></i>
                <div class="flex-grow-1">This sheet is locked. Create a revision to change anything{{ auth()->user()->isAdmin() ? ', or unlock it (Admin)' : '' }}.</div>
                @if (auth()->user()->isAdmin())
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#unlock-sheet" aria-expanded="{{ $errors->has('reason') || $errors->has('confirm_invoiced') ? 'true' : 'false' }}" aria-controls="unlock-sheet">
                        <i class="bi bi-unlock me-1" aria-hidden="true"></i> Unlock
                    </button>
                @endif
            </div>
            {{-- Admin: unlock with a reason; if the job is already invoiced, say which invoices and ask to confirm. --}}
            @if (auth()->user()->isAdmin())
                @php $issuedNos = \App\Models\Invoice::where('job_id', $sheet->job_id)->where('type', 'tax')->whereNotNull('invoice_no')->where('status', '!=', 'cancelled')->pluck('invoice_no'); @endphp
                <div class="collapse {{ $errors->has('reason') || $errors->has('confirm_invoiced') ? 'show' : '' }} mt-3" id="unlock-sheet">
                    <form method="POST" action="{{ route('cost-sheets.unlock', $sheet) }}" class="row g-2 align-items-end">
                        @csrf
                        @if ($issuedNos->isNotEmpty())
                            <div class="col-12">
                                <div class="alert alert-warning py-2 mb-1" style="font-size: .86rem;">
                                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                                    This job is already invoiced: <strong>{{ $issuedNos->implode(', ') }}</strong>. If the sell changes after unlocking, the invoice
                                    will not match: edit it (while allowed) or raise a credit or debit note.
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input @error('confirm_invoiced') is-invalid @enderror" type="checkbox" name="confirm_invoiced" value="1" id="confirm_invoiced">
                                    <label class="form-check-label" for="confirm_invoiced">I understand the job is already invoiced.</label>
                                    @error('confirm_invoiced') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        @endif
                        <div class="col-12 col-md-9">
                            <label class="form-label" for="unlock-reason">Reason for unlocking <span class="text-danger">*</span></label>
                            <input id="unlock-reason" type="text" name="reason" value="{{ old('reason') }}" maxlength="500" class="form-control form-control-sm @error('reason') is-invalid @enderror" required
                                   placeholder="e.g. Customer agreed an extra loading charge after the sheet was locked">
                            @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-12 col-md-3 d-grid">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-unlock me-1" aria-hidden="true"></i> Unlock the sheet</button>
                        </div>
                        <div class="col-12 form-text">The reason, who unlocked it and when are kept in the job's notes. Lock it again when it is final.</div>
                    </form>
                </div>
            @endif
        </div>
    @endif

    {{-- A negative margin needs Admin's approval before the job is billed; shown here too, with who asked and who decided. --}}
    @if ($sheet->job && $sheet->job->costSheet?->id === $sheet->id && auth()->user()->can('invoices.view'))
        <div class="no-print">@include('invoices._loss-approval', ['job' => $sheet->job])</div>
    @endif

    {{-- The job changed after the sheet was built, or has costs still waiting approval: not in these figures. --}}
    @if ($drift || $costWaiting > 0)
        <div class="alert alert-warning d-flex gap-2 align-items-start no-print">
            <i class="bi bi-exclamation-triangle mt-1"></i>
            <div>
                @if ($drift)
                    <div><strong>Out of date:</strong> costs, trucks or detention on this job changed after this sheet was built.
                        Built: revenue ₹ @money($drift['sale']), cost ₹ @money($drift['cost']).
                        A rebuild now gives: revenue ₹ @money($drift['now_sale']), cost ₹ @money($drift['now_cost']).
                        @if ($sheet->isLocked()) Create a revision to update it. @else Use <strong>Rebuild</strong> to bring it up to date. @endif</div>
                @endif
                @if ($costWaiting > 0)
                    <div>₹ @money($costWaiting) of costs on this job are still waiting approval and are not included yet.</div>
                @endif
            </div>
        </div>
    @endif

    {{-- Header, matching the client's cost sheet --}}
    <div class="card mb-3">
        <div class="card-header"><h2>Header</h2></div>
        <div class="card-body">
            <div class="row g-3">
                @foreach ([
                    'Ref no' => $sheet->ref_no,
                    'Shipper' => $sheet->shipper,
                    'Consignee' => $sheet->consignee,
                    'Origin' => $sheet->origin,
                    'Destination' => $sheet->destination,
                    'Movement' => strtoupper(substr($sheet->job?->shipment_type ?? '', 0, 3)),
                    'Mode' => $sheet->job?->modeLabel(),
                    'MAWB' => $sheet->job?->mawb_no,
                    'Co-loader' => $sheet->job?->coloader?->name,
                    'Agent' => $sheet->job?->agent?->name,
                    'Gross weight (MT)' => $sheet->gross_weight_mt,
                    'Volume' => $sheet->volume,
                    'Packages' => $sheet->no_of_packages,
                    'Exchange rate' => $sheet->exchange_rate,
                ] as $label => $value)
                    <div class="col-6 col-md-3">
                        <div class="stat-label">{{ $label }}</div>
                        <div class="fw-650">{{ filled($value) ? $value : '—' }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Lines: sale and cost side by side --}}
    <div class="card mb-3">
        <div class="card-header">
            <h2>Lines</h2>
            <span class="text-muted-2" style="font-size: .76rem;">Revenue and cost per charge head</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 30px;">#</th>
                        <th>Rate description</th>
                        <th class="d-none d-md-table-cell">Type</th>
                        <th class="text-end">Unit/Qty</th>
                        <th class="d-none d-lg-table-cell">Terms</th>
                        <th class="text-end">Sale rate</th>
                        <th class="text-end">Revenue</th>
                        <th class="text-end">Cost rate</th>
                        <th class="text-end">Cost</th>
                        <th class="text-end">Margin</th>
                        <th class="no-print"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sheet->lines as $line)
                        @php $lineMargin = (float) $line->sale_amount_inr - (float) $line->cost_amount_inr; @endphp
                        <tr>
                            <td class="num">{{ $loop->iteration }}</td>
                            <td>
                                <span class="fw-650">{{ $line->description }}</span>
                                @if ($line->is_manual)
                                    <span class="badge-soft badge-grey ms-1">Manual</span>
                                @endif
                            </td>
                            <td class="d-none d-md-table-cell text-muted-2" style="font-size: .78rem;">
                                {{ ucfirst(str_replace('_', ' ', $line->basis)) }}
                            </td>
                            <td class="text-end num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</td>
                            <td class="d-none d-lg-table-cell">
                                <span class="badge-soft badge-grey">{{ ucfirst($line->payment_terms) }}</span>
                            </td>
                            <td class="text-end num">@money($line->sale_rate)</td>
                            <td class="text-end num fw-650">@money($line->sale_amount_inr)</td>
                            <td class="text-end num">@money($line->cost_rate)</td>
                            <td class="text-end num">@money($line->cost_amount_inr)</td>
                            <td class="text-end num fw-650 {{ $lineMargin < 0 ? 'text-danger' : '' }}">
                                @money($lineMargin)
                            </td>
                            <td class="text-end no-print">
                                @can('cost_sheets.edit')
                                    @unless ($sheet->isLocked())
                                        <form method="POST" action="{{ route('cost-sheets.lines.destroy', [$sheet, $line->id]) }}"
                                              data-confirm="Remove this line?">
                                            @csrf @method('DELETE')
                                            <button class="icon-btn text-danger" type="submit" aria-label="Remove">
                                                <i class="bi bi-x-lg"></i>
                                            </button>
                                        </form>
                                    @endunless
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11">
                                <div class="empty-state">
                                    <i class="bi bi-calculator"></i>
                                    <p>No lines. Rebuild the sheet to pull in the quotation, expenses and detention.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr style="background: var(--surface-2);">
                        <td colspan="6" class="text-end fw-650">Total</td>
                        <td class="text-end num fw-650">@money($sheet->revenue_total_inr)</td>
                        <td></td>
                        <td class="text-end num fw-650">@money($sheet->cost_total_inr)</td>
                        <td class="text-end num fw-650 {{ $sheet->grand_total_inr < 0 ? 'text-danger' : 'text-success' }}">
                            @money($sheet->grand_total_inr)
                        </td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="stat-card tone-{{ $sheet->grand_total_inr < 0 ? 'red' : 'green' }}">
                <div class="stat-label">Grand total (Revenue − Cost)</div>
                <div class="stat-value num" style="font-size: 1.9rem;">₹ @money($sheet->grand_total_inr)</div>
                <div class="stat-meta">
                    Margin {{ number_format((float) $sheet->margin_percent, 2) }}% of revenue
                </div>
            </div>
        </div>

        @can('cost_sheets.edit')
            @unless ($sheet->isLocked())
                <div class="col-lg-8 no-print">
                    <div class="card">
                        <div class="card-header"><h2>Add a manual line</h2></div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('cost-sheets.lines.store', $sheet) }}" class="row g-2">
                                @csrf
                                <div class="col-md-3">
                                    <label class="form-label" for="charge_head_id">Charge head</label>
                                    <select id="charge_head_id" name="charge_head_id" class="form-select form-select-sm">
                                        <option value="">Free text</option>
                                        @foreach ($chargeHeads as $head)
                                            <option value="{{ $head->id }}">{{ $head->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label" for="description">Description</label>
                                    <input id="description" type="text" name="description" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label" for="basis">Basis</label>
                                    <select id="basis" name="basis" class="form-select form-select-sm" required>
                                        @foreach (['per_vehicle' => 'Per vehicle', 'per_mt' => 'Per MT', 'lumpsum' => 'Lump sum'] as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label" for="payment_terms">Terms</label>
                                    <select id="payment_terms" name="payment_terms" class="form-select form-select-sm" required>
                                        <option value="prepaid">Prepaid</option>
                                        <option value="collect">Collect</option>
                                    </select>
                                </div>
                                <div class="col-4 col-md-2">
                                    <label class="form-label" for="quantity">Qty</label>
                                    <input id="quantity" type="number" step="0.01" min="0" name="quantity"
                                           value="1" class="form-control form-control-sm text-end" required>
                                </div>
                                <div class="col-4 col-md-3">
                                    <label class="form-label" for="sale_rate">Sale rate</label>
                                    <input id="sale_rate" type="number" step="0.01" min="0" name="sale_rate"
                                           value="0" class="form-control form-control-sm text-end" required>
                                </div>
                                <div class="col-4 col-md-3">
                                    <label class="form-label" for="cost_rate">Cost rate</label>
                                    <input id="cost_rate" type="number" step="0.01" min="0" name="cost_rate"
                                           value="0" class="form-control form-control-sm text-end" required>
                                </div>
                                <div class="col-md-3 d-flex align-items-end">
                                    <button type="submit" class="btn btn-sm btn-primary w-100">
                                        <i class="bi bi-plus-lg me-1"></i> Add line
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endunless
        @endcan
    </div>

    <div class="d-flex gap-2 justify-content-end mt-3 no-print">
        @can('cost_sheets.approve')
            @if ($sheet->status === 'draft')
                <form method="POST" action="{{ route('cost-sheets.approve', $sheet) }}">
                    @csrf @method('PATCH')
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i> Approve
                    </button>
                </form>
                <form method="POST" action="{{ route('cost-sheets.approve', $sheet) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="lock" value="1">
                    <button type="submit" class="btn btn-accent">
                        <i class="bi bi-lock me-1"></i> Approve &amp; lock
                    </button>
                </form>
            @endif
        @endcan
        @can('cost_sheets.edit')
            @if ($sheet->status !== 'draft')
                <form method="POST" action="{{ route('cost-sheets.revise', $sheet) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-secondary">
                        <i class="bi bi-files me-1"></i> Create revision
                    </button>
                </form>
            @endif
        @endcan
        @can('invoices.create')
            @if (in_array($sheet->status, ['approved', 'locked'], true))
                <a href="{{ route('invoices.create', $sheet->job_id) }}" class="btn btn-accent">
                    <i class="bi bi-file-earmark-ruled me-1"></i> Raise invoice
                </a>
            @endif
        @endcan
    </div>
@endsection
