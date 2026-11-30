{{-- The job's money in plain words, as two tabs (needs $paneOn from jobs.show). Sell & Invoices (#tab-money): at a glance
     (sell, cost, margin, billing) with what to check, then sections that open and close, each with its totals in the
     header: sell against cost by charge, the quotation, invoices and advances.
     Costs (#tab-costs): booked, waiting and owed, what to check, each truck's cost and sell (road), then expenses,
     vendor bills and the Estimate Cost.
     Tables keep to a few columns, with the details under the main value, and turn into cards on a phone. Amounts are
     before GST unless marked. --}}
@include('partials.responsive-sections')
@php
    $sheet = $job->costSheet;
    $canBilling = auth()->user()->can('invoices.view');
    $expenses = $job->expenses()->with(['chargeHead', 'vendor', 'lrRegister:id,lr_no', 'jobVehicle:id,vehicle_no', 'attachments', 'vendorBill', 'approver:id,name'])->latest('id')->get();
    // Managing the cost: who may do what, the job's vendor bills and what is still owed, and costs no bill covers yet.
    $canApproveCost = auth()->user()->can('expenses.approve');
    $canEditCost = auth()->user()->can('expenses.edit');
    $canDeleteCost = auth()->user()->can('expenses.delete');
    $canAttach = auth()->user()->can('expenses.create') || $canEditCost;
    $canSeeBills = auth()->user()->can('vendor_bills.view');
    $vendorBills = $canSeeBills ? \App\Models\VendorBill::with(array_merge(\App\Services\Payables\VendorPayables::WITH, ['job:id,job_no']))
        ->where(fn ($q) => $q->where('job_id', $job->id)->orWhereIn('id', $expenses->pluck('vendor_bill_id')->filter()))
        ->where('status', '!=', 'cancelled')->orderBy('bill_date')->get() : collect();
    $owedToVendors = round($vendorBills->sum(fn ($b) => max(0, $b->balanceDue())), 2);
    $waitingCosts = $expenses->where('status', 'submitted');
    $provisional = $expenses->where('is_provisional', true)->whereIn('status', ['approved', 'submitted', 'draft']);
    $invoices = $job->invoices()->latest('id')->get();
    $inr = fn ($e) => (float) ($e->exchange_rate ?: 1);
    $money = fn ($v) => \App\Support\Format::money($v);
    // A signed amount for margins: a minus sign and "loss" in words, not colour alone.
    $signed = fn (float $v) => ($v < 0 ? '−₹ ' : '₹ ') . \App\Support\Format::money(abs($v));
    $tone = fn (float $v) => $v < 0 ? 'text-danger' : ($v > 0 ? 'text-success' : 'text-muted-2');

    // Sell against cost by charge: the saved cost sheet, or a preview of what building one would give.
    if ($sheet) {
        $sheet->loadMissing('lines.chargeHead');
        $byCharge = $sheet->lines->sortBy('sort_order')->map(fn ($l) => [
            'charge' => $l->chargeHead?->name ?? ($l->description ?: '—'), 'detail' => $l->chargeHead && $l->description !== $l->chargeHead->name ? $l->description : null,
            'sell' => (float) $l->sale_amount_inr, 'cost' => (float) $l->cost_amount_inr, 'manual' => (bool) $l->is_manual,
            'id' => $l->id, 'key' => $l->line_key, 'head_id' => $l->charge_head_id, 'rate' => (float) $l->sale_rate, 'qty' => (float) $l->quantity,
        ])->values();
    } else {
        $heads = \App\Models\ChargeHead::pluck('name', 'id');
        $byCharge = collect(app(\App\Services\CostSheets\CostSheetBuilder::class)->previewLines($job))->map(fn ($l) => [
            'charge' => $heads[$l['charge_head_id'] ?? 0] ?? ($l['description'] ?: '—'), 'detail' => ($heads[$l['charge_head_id'] ?? 0] ?? null) !== $l['description'] ? $l['description'] : null,
            'sell' => (float) $l['sale_amount_inr'], 'cost' => (float) $l['cost_amount_inr'], 'manual' => false,
            'id' => null, 'key' => null, 'head_id' => $l['charge_head_id'] ?? null, 'rate' => (float) $l['sale_rate'], 'qty' => (float) $l['quantity'],
        ])->values();
    }

    // Managing the sell: Admin's changes, billing status by charge head, readiness to bill, advances.
    $jobSell = app(\App\Services\Jobs\JobSell::class);
    $isAdmin = auth()->user()->isAdmin();
    $canEditSell = $isAdmin && $sheet && ! $sheet->isLocked();
    $sellChanges = $job->sellChanges()->with('creator:id,name')->orderBy('id')->get();
    $rateChanges = $sellChanges->where('kind', 'rate')->keyBy('line_key');
    $extras = $sellChanges->where('kind', 'extra')->keyBy('cost_sheet_line_id');
    $billedByHead = $canBilling ? $jobSell->billedByHead($job) : collect();
    $sellByHead = $byCharge->groupBy(fn ($r) => (string) ($r['head_id'] ?? ''))->map(fn ($rows) => $rows->sum('sell'));
    $billStatus = function ($row) use ($billedByHead, $sellByHead) {
        $head = (string) ($row['head_id'] ?? '');
        $sellHead = (float) ($sellByHead[$head] ?? 0);
        $billedHead = (float) ($billedByHead[$head] ?? 0);
        if ($sellHead <= 0) return null;
        if ($billedHead <= 0.5) return ['grey', 'Not invoiced'];
        return $billedHead >= $sellHead - 1 ? ['green', 'Invoiced'] : ['amber', 'Part invoiced'];
    };
    $readiness = $canBilling ? $jobSell->readiness($job) : null;
    $advances = auth()->user()->can('receipts.view') || $canBilling ? $jobSell->advances($job) : null;
    $allHeads = \App\Models\ChargeHead::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']);
    $sell = round($byCharge->sum('sell'), 2);
    $cost = round($byCharge->sum('cost'), 2);
    $margin = round($sell - $cost, 2);
    $marginPct = $sell > 0 ? round($margin / $sell * 100, 1) : null;

    $snap = \App\Services\Jobs\JobStatement::snapshot([$job->id])[$job->id] ?? ['invoiced' => 0, 'invoices' => 0, 'to_collect' => 0, 'cost_waiting' => 0];
    $waiting = $snap['cost_waiting'];
    $billed = $snap['invoiced'];
    $toInvoice = round($sell - $billed, 2);
    // A locked sheet cannot be rebuilt, so it is not called out of date.
    $drift = $sheet && ! $sheet->isLocked() ? app(\App\Services\Jobs\JobStatement::class)->drift($sheet) : null;
    $unbooked = $sheet ? app(\App\Services\Jobs\JobStatement::class)->unbookedCost($sheet) : ['total' => 0, 'heads' => []];
    $fullyBilled = $sheet && $billed > 0 && $toInvoice <= 1;
    $loss = $canBilling ? app(\App\Services\Billing\LossApproval::class)->state($job) : null;

    // Road: each truck's sell (the rate on its Cost and Sell page, or the quotation's for its type) and cost (trip
    // freight plus the LR charges paid to the transporter: hamali, surcharge, risk, statistical).
    $usedLrs = $job->operation_type === 'road' ? $lrs->where('status', 'used') : collect();
    if ($usedLrs->isNotEmpty()) {
        $job->loadMissing(['quotation.lines.chargeHead', 'quotation.lines.vehicleType']);
        $usedLrs->each->setRelation('job', $job);
    }
    $sellOf = fn ($lr) => \App\Services\Jobs\QuotedSell::sellOf($lr);
    $costOf = fn ($lr) => $lr->trip_freight !== null || $lr->transporterCharges() > 0 ? (float) $lr->trip_freight + $lr->transporterCharges() : null;
    $truckSell = $usedLrs->sum(fn ($lr) => (float) $sellOf($lr));
    $truckCost = $usedLrs->sum(fn ($lr) => (float) $costOf($lr));

    $approvedCost = $expenses->where('status', 'approved')->sum(fn ($e) => (float) $e->basic_amount * $inr($e));
    $expenseStatus = ['approved' => ['green', 'Approved'], 'submitted' => ['amber', 'Waiting approval'], 'draft' => ['grey', 'Draft'], 'rejected' => ['red', 'Sent back']];
    $invoiceTypes = ['tax' => 'Tax invoice', 'proforma' => 'Proforma', 'credit_note' => 'Credit note', 'debit_note' => 'Debit note'];

    // What to check, most pressing first: the sell side ($next, Sell & Invoices tab) and the cost side ($nextCost, Costs tab).
    $next = [];
    $nextCost = [];
    if (! $sheet) {
        $next[] = ['warning', 'calculator', 'Build the cost sheet: it fixes the sell and cost below, and invoices are made from it.'];
    }
    if ($drift) {
        $next[] = ['warning', 'arrow-clockwise', 'Costs, trucks or detention changed after the cost sheet was built: rebuild it to bring the figures up to date.'];
    }
    if ($unbooked['total'] > 0) {
        $nextCost[] = ['warning', 'journal-x', '₹ ' . $money($unbooked['total']) . ' of cost is only on the cost sheet (' . implode(', ', $unbooked['heads']) . '), not booked as an expense: book it so the vendor payment can be tracked.'];
    }
    if ($loss && $loss['blocked']) {
        $next[] = ['danger', 'shield-exclamation', 'The margin is negative: a tax invoice needs Admin approval first.'];
    }
    // Invoicing and collecting are in "What's next" at the top of the page and in the boxes above, so not repeated here.
    // The cost side: what is not booked, billed or paid yet.
    $noFreight = $usedLrs->filter(fn ($lr) => ! $lr->freightExpense && $lr->trip_freight === null);
    if ($noFreight->isNotEmpty()) {
        $nextCost[] = ['warning', 'truck', $noFreight->count() . ' ' . \Illuminate\Support\Str::plural('truck', $noFreight->count()) . ' with no freight cost booked (' . $noFreight->pluck('lr_no')->implode(', ') . '): enter it on the truck\'s Cost & sell.'];
    }
    $notBooked = collect(app(\App\Services\CostSheets\CostVariance::class)->forJob($job)['lines'])->filter(fn ($l) => $l['estimated'] > 0 && $l['actual'] + $l['waiting'] <= 0);
    if ($notBooked->isNotEmpty()) {
        $nextCost[] = ['info', 'clipboard-x', 'Estimated but not booked yet: ' . $notBooked->pluck('label')->implode(', ') . '.'];
    }
    if ($provisional->isNotEmpty()) {
        $nextCost[] = ['warning', 'hourglass', $provisional->count() . ' planned ' . \Illuminate\Support\Str::plural('cost', $provisional->count()) . ' waiting for the vendor\'s bill: when it comes, enter its number and date on the cost plan row (the amount too, if it differs).'];
    }
    $overdueBills = $vendorBills->filter(fn ($b) => $b->isOverdue() && $b->status !== 'rejected');
    if ($overdueBills->isNotEmpty()) {
        $nextCost[] = ['danger', 'alarm', $overdueBills->count() . ' vendor ' . \Illuminate\Support\Str::plural('bill', $overdueBills->count()) . ' past the payable date (' . $overdueBills->pluck('bill_no')->implode(', ') . '): see Vendor payments below.'];
    }
    if ($advances && $advances['unapplied'] > 0.5) {
        $next[] = ['info', 'piggy-bank', '₹ ' . $money($advances['unapplied']) . ' advance received and not applied yet: it goes against the invoice when it is issued.'];
    }
    if ($canBilling && $snap['invoices'] > 1) {
        $next[] = ['danger', 'files', $snap['invoices'] . ' tax invoices on this job: check it is not billed twice.'];
    }
@endphp

{{-- ===================== Sell & Invoices tab ===================== --}}
<div class="tab-pane fade {{ $paneOn('tab-money') }}" id="tab-money">
<p class="text-muted-2 mb-3" style="font-size: .84rem;">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
    <strong class="text-success">Sell</strong> = what the customer pays (from the quotation).
    <strong class="text-danger">Cost</strong> = what we pay (approved expenses, trucks, detention).
    <strong>Margin</strong> = Sell − Cost. All before GST. Click a section's title to open or close it.
</p>

{{-- 1. At a glance --}}
<div class="row g-3 mb-2">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card tone-green">
            <div class="stat-label">Sell · customer pays</div>
            <div class="stat-value num">₹ @money($sell)</div>
            <div class="stat-meta">{{ $sheet ? 'from the cost sheet' : 'preview, cost sheet not built' }}</div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card tone-red">
            <div class="stat-label">Cost · we pay</div>
            <div class="stat-value num">₹ @money($cost)</div>
            <div class="stat-meta {{ $waiting > 0 || $unbooked['total'] > 0 ? 'text-wait' : '' }}">
                @if ($waiting > 0) + ₹ {{ $money($waiting) }} waiting approval
                @elseif ($unbooked['total'] > 0) ₹ {{ $money($unbooked['total']) }} only on the cost sheet, not booked
                @else {{ $sheet ? 'from the cost sheet' : 'approved costs' }} @endif
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="stat-card {{ $margin < 0 ? 'tone-red' : 'tone-blue' }}">
            <div class="stat-label">Margin{{ $margin < 0 ? ' · loss' : '' }}</div>
            <div class="stat-value num {{ $tone($margin) }}">{{ $signed($margin) }}</div>
            <div class="stat-meta">{{ $marginPct !== null ? $marginPct . '% of sell' : '—' }}</div>
            @if ($drift)
                <div class="stat-meta text-wait fw-650" title="Costs, trucks or detention changed after the cost sheet was built"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Out of date: rebuild the cost sheet</div>
            @endif
        </div>
    </div>
    <div class="col-12 col-sm-6 col-xl-3">
        @if ($canBilling)
            <div class="stat-card tone-amber">
                <div class="stat-label">Invoiced · before GST</div>
                <div class="stat-value num">₹ @money($billed)</div>
                <div class="stat-meta">
                    @if ($billed <= 0) nothing invoiced yet
                    @elseif ($sheet && $toInvoice > 1) <span class="text-wait">₹ @money($toInvoice) of the sell still to invoice</span>
                    @else all of the sell invoiced @endif
                </div>
                @if ($billed > 0)
                    <div class="stat-meta">To collect, with GST:
                        @if ($snap['to_collect'] > 0) <strong>₹ @money($snap['to_collect'])</strong> @else nothing, all collected @endif
                    </div>
                @endif
            </div>
        @else
            <div class="stat-card tone-amber">
                <div class="stat-label">Trucks / units</div>
                <div class="stat-value num">{{ $job->vehicles->where('status', '!=', 'cancelled')->count() }}</div>
                <div class="stat-meta">on this job</div>
            </div>
        @endif
    </div>
</div>

<div class="card mb-3">
    <div class="card-body py-2">
        @if ($next)
            <h2 class="fw-650 mb-1" style="font-size: .9rem;"><i class="bi bi-signpost-2 me-1" aria-hidden="true"></i> Sell: to check</h2>
            <ul class="list-unstyled mb-0" style="font-size: .86rem;">
                @foreach ($next as $i => [$level, $icon, $text])
                    <li class="py-1 {{ $i === 0 ? 'fw-650' : '' }} {{ $level === 'danger' ? 'text-danger' : ($level === 'warning' ? 'text-wait' : '') }}">
                        <i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i> {{ $text }}
                    </li>
                @endforeach
            </ul>
        @else
            <div class="text-success fw-650" style="font-size: .88rem;"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Sell in order: the cost sheet is up to date.</div>
        @endif
        @if ($nextCost)
            <a href="#tab-costs" class="d-inline-block mt-1 table-link text-wait" style="font-size: .84rem;"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i> {{ count($nextCost) }} {{ \Illuminate\Support\Str::plural('thing', count($nextCost)) }} to check on the Costs tab</a>
        @endif
        {{-- The billing steps in order of work: 1 build or rebuild the cost sheet, 2 make the PI or the invoice, 3 the financial
             statement. A step the user may not take is left out; the rest keep their number. The cost sheet opens from its badge
             on "Sell vs cost by charge", and the invoices are listed further down this tab. --}}
        <div class="sell-steps d-flex flex-wrap align-items-center gap-2 mt-2">
            @can('cost_sheets.create')
                @unless ($sheet?->isLocked())
                    <form method="POST" action="{{ route('cost-sheets.build', $job) }}">
                        @csrf
                        <button type="submit" class="btn btn-sm {{ $sheet && ! $drift ? 'btn-outline-secondary' : 'btn-primary' }}">
                            <span class="sell-steps__no">1</span>
                            <i class="bi bi-{{ $sheet ? 'arrow-clockwise' : 'calculator' }} me-1" aria-hidden="true"></i> {{ $sheet ? 'Rebuild cost sheet' : 'Build cost sheet' }}
                        </button>
                    </form>
                @endunless
            @endcan
            @can('invoices.create')
                {{-- One screen makes both: choose Proforma or Tax invoice there. --}}
                <a href="{{ route('invoices.create', $job) }}" class="btn btn-sm btn-outline-secondary" title="Make a proforma (PI) or a tax invoice: choose the type on the next screen">
                    <span class="sell-steps__no">2</span><i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i> Generate PI &amp; Invoice
                </a>
            @endcan
            @if (auth()->user()->can('cost_sheets.view') && $canBilling)
                <a href="{{ route('jobs.statement', $job) }}" class="btn btn-sm btn-outline-secondary"><span class="sell-steps__no">3</span><i class="bi bi-journal-text me-1" aria-hidden="true"></i> Financial statement</a>
            @endif
        </div>
    </div>
</div>

{{-- 2. Sell against cost, charge by charge --}}
<details class="card sec mb-3" data-remember="cs-charges" open>
    <summary>
        <h2>Sell vs cost by charge</h2>
        <span class="sec-meta">
            {{ $byCharge->count() }} {{ \Illuminate\Support\Str::plural('charge', $byCharge->count()) }}
            @if ($drift) · <strong class="text-wait">cost sheet out of date</strong> @endif
        </span>
        <span class="sec-actions">
            @if ($sheet)
                <a href="{{ route('cost-sheets.show', $sheet) }}" class="badge-soft badge-{{ $sheet->status === 'locked' ? 'purple' : \App\Support\Format::statusTone($sheet->status) }} text-decoration-none"
                   title="Open the cost sheet"><i class="bi bi-calculator me-1" aria-hidden="true"></i>{{ $sheet->ref_no }} · {{ ucfirst($sheet->status) }} <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i></a>
            @else
                <span class="badge-soft badge-amber">Preview: not built</span>
            @endif
        </span>
    </summary>
    @if ($drift)
        <div class="card-body py-2 border-bottom" style="background: var(--surface-2); font-size: .82rem;">
            <i class="bi bi-exclamation-triangle text-warning me-1" aria-hidden="true"></i>
            The cost sheet is out of date. A rebuild now gives sell ₹ @money($sell - $drift['sale'] + $drift['now_sale']) and cost ₹ @money($cost - $drift['cost'] + $drift['now_cost'])
            (lines typed by hand are kept, and their charges are not added again).
        </div>
    @endif
    <div class="table-wrap">
        <table class="table table-stack mb-0">
            <caption class="visually-hidden">Sell, cost and margin for each charge on the job</caption>
            <thead>
                <tr>
                    <th scope="col">Charge</th>
                    <th scope="col" class="text-end text-success">Sell · customer pays</th>
                    <th scope="col" class="text-end text-danger">Cost · we pay</th>
                    <th scope="col" class="text-end">Margin</th>
                    @if ($canEditSell)<th scope="col"><span class="visually-hidden">Change</span></th>@endif
                </tr>
            </thead>
            <tbody>
                @forelse ($byCharge as $i => $row)
                    @php
                        $m = round($row['sell'] - $row['cost'], 2);
                        $status = $canBilling ? $billStatus($row) : null;
                        $rateChange = $row['key'] ? ($rateChanges[$row['key']] ?? null) : null;
                        $extra = $row['id'] ? ($extras[$row['id']] ?? null) : null;
                    @endphp
                    <tr>
                        <td class="stack-full fw-650">
                            {{ $row['charge'] }}
                            @if ($extra) <span class="badge-soft badge-purple ms-1" title="Added by {{ $extra->creator?->name }}: {{ $extra->reason }}">extra charge</span>
                            @elseif ($row['manual']) <span class="badge-soft badge-grey ms-1" title="Added by hand on the cost sheet">by hand</span> @endif
                            @if ($rateChange) <span class="badge-soft badge-blue ms-1" title="Quoted ₹ {{ $money($rateChange->old_rate) }}">rate changed</span> @endif
                            @if ($status) <span class="badge-soft badge-{{ $status[0] }} ms-1">{{ $status[1] }}</span> @endif
                            @if ($row['detail'])<span class="sub-line">{{ $row['detail'] }}</span>@endif
                            @if ($rateChange)
                                <span class="sub-line">Sell rate ₹ {{ $money($rateChange->old_rate) }} → ₹ {{ $money($rateChange->new_rate) }} by {{ $rateChange->creator?->name ?? 'Admin' }}, @shortdate($rateChange->created_at): “{{ $rateChange->reason }}”</span>
                            @elseif ($extra)
                                <span class="sub-line">Added by {{ $extra->creator?->name ?? 'Admin' }}, @shortdate($extra->created_at): “{{ $extra->reason }}”</span>
                            @endif
                        </td>
                        <td class="text-end num" data-label="Sell">
                            {{ $row['sell'] != 0 ? '₹ ' . $money($row['sell']) : '—' }}
                            @if ($row['sell'] != 0 && $row['qty'] > 0 && $row['rate'] > 0)<span class="sub-line">{{ rtrim(rtrim(number_format($row['qty'], 2), '0'), '.') }} × ₹ {{ $money($row['rate']) }}</span>@endif
                        </td>
                        <td class="text-end num" data-label="Cost">{{ $row['cost'] != 0 ? '₹ ' . $money($row['cost']) : '—' }}</td>
                        <td class="text-end num fw-650 {{ $tone($m) }}" data-label="Margin">{{ $signed($m) }}{{ $m < 0 ? ' loss' : '' }}</td>
                        @if ($canEditSell)
                            <td class="text-end text-nowrap">
                                @if ($extra)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#extra-edit-{{ $extra->id }}"
                                            aria-expanded="false" aria-controls="extra-edit-{{ $extra->id }}" aria-label="Edit the extra charge {{ $row['charge'] }}" title="Edit">
                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                    </button>
                                    <form method="POST" action="{{ route('job-sell.extra.destroy', $extra) }}" class="d-inline" data-confirm="Remove the extra sell charge &quot;{{ $row['charge'] }}&quot;?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Remove the extra charge {{ $row['charge'] }}" title="Remove"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                    </form>
                                @elseif (! $row['manual'] && $row['key'])
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#sell-edit-{{ $i }}"
                                            aria-expanded="false" aria-controls="sell-edit-{{ $i }}" aria-label="Change the sell rate of {{ $row['charge'] }}" title="Change sell rate">
                                        <i class="bi bi-pencil" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </td>
                        @endif
                    </tr>
                    @if ($canEditSell && $extra)
                        <tr class="collapse" id="extra-edit-{{ $extra->id }}">
                            <td colspan="5" class="stack-full" style="background: var(--surface-2);">
                                <form method="POST" action="{{ route('job-sell.extra.update', $extra) }}" class="row g-2 align-items-end">
                                    @csrf @method('PUT')
                                    <div class="col-12 col-md-3">
                                        <label class="form-label" for="xe-head-{{ $extra->id }}">Charge head</label>
                                        <select id="xe-head-{{ $extra->id }}" name="charge_head_id" class="form-select form-select-sm">
                                            <option value="">Other</option>
                                            @foreach ($allHeads as $head)
                                                <option value="{{ $head->id }}" @selected($extra->charge_head_id === $head->id)>{{ $head->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label" for="xe-desc-{{ $extra->id }}">Description <span class="text-danger">*</span></label>
                                        <input id="xe-desc-{{ $extra->id }}" type="text" name="description" value="{{ $extra->description }}" maxlength="191" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-4 col-md-1">
                                        <label class="form-label" for="xe-qty-{{ $extra->id }}">Qty</label>
                                        <input id="xe-qty-{{ $extra->id }}" type="number" step="0.01" min="0.01" name="quantity" value="{{ rtrim(rtrim(number_format((float) $extra->quantity, 2, '.', ''), '0'), '.') }}" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-8 col-md-2">
                                        <label class="form-label" for="xe-rate-{{ $extra->id }}">Rate ₹ <span class="text-danger">*</span></label>
                                        <input id="xe-rate-{{ $extra->id }}" type="number" step="0.01" min="0.01" name="rate" value="{{ round((float) $extra->new_rate, 2) }}" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-12 col-md-3">
                                        <label class="form-label" for="xe-reason-{{ $extra->id }}">Reason <span class="text-danger">*</span></label>
                                        <input id="xe-reason-{{ $extra->id }}" type="text" name="reason" value="{{ $extra->reason }}" maxlength="500" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-12">
                                        <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Save</button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endif
                    @if ($canEditSell && ! $row['manual'] && $row['key'])
                        <tr class="collapse" id="sell-edit-{{ $i }}">
                            <td colspan="5" class="stack-full" style="background: var(--surface-2);">
                                <form method="POST" action="{{ route('job-sell.rate', $job) }}" class="row g-2 align-items-end">
                                    @csrf
                                    <input type="hidden" name="line_key" value="{{ $row['key'] }}">
                                    <div class="col-6 col-md-3">
                                        <label class="form-label" for="sell-rate-{{ $i }}">New sell rate ₹ <span class="text-muted-2 fw-normal">× {{ rtrim(rtrim(number_format($row['qty'], 2), '0'), '.') }}</span></label>
                                        <input id="sell-rate-{{ $i }}" type="number" step="0.01" min="0" name="rate" value="{{ round($row['rate'], 2) }}" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label" for="sell-reason-{{ $i }}">Reason <span class="text-danger">*</span></label>
                                        <input id="sell-reason-{{ $i }}" type="text" name="reason" maxlength="500" class="form-control form-control-sm" required placeholder="e.g. Rate renegotiated with the customer on 10 Oct">
                                    </div>
                                    <div class="col-6 col-md-3 d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Save</button>
                                    </div>
                                </form>
                                @if ($rateChange)
                                    <form method="POST" action="{{ route('job-sell.rate.reset', $job) }}" class="mt-2" data-confirm="Put the sell back to the quoted rate ₹ {{ $money($rateChange->old_rate) }}?">
                                        @csrf
                                        <input type="hidden" name="line_key" value="{{ $row['key'] }}">
                                        <button type="submit" class="btn btn-sm btn-link px-0"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Back to the quoted rate</button>
                                    </form>
                                @endif
                                <div class="form-text">
                                    @if ($rateChange)
                                        Quoted ₹ {{ $money($rateChange->old_rate) }} · now ₹ {{ $money($row['rate']) }} (changed by {{ $rateChange->creator?->name ?? 'Admin' }}, @shortdate($rateChange->created_at)).
                                    @else
                                        Quoted ₹ {{ $money($row['rate']) }}.
                                    @endif
                                    Saving updates the cost sheet and margin. The new rate stays when the cost sheet is rebuilt.
                                </div>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="5" class="stack-full text-center text-muted-2 py-4">Nothing priced or booked yet. Link the agreed quotation and book the costs.</td></tr>
                @endforelse
            </tbody>
            @if ($byCharge->isNotEmpty())
                <tfoot>
                    <tr style="background: var(--surface-2);">
                        <th scope="row" class="stack-full">Total</th>
                        <td class="text-end num fw-650 text-success" data-label="Sell">₹ @money($sell)</td>
                        <td class="text-end num fw-650 text-danger" data-label="Cost">₹ @money($cost)</td>
                        <td class="text-end num fw-650 {{ $tone($margin) }}" data-label="Margin">{{ $signed($margin) }}{{ $marginPct !== null ? ' · ' . $marginPct . '%' : '' }}</td>
                        @if ($canEditSell)<td class="stack-hide"></td>@endif
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    {{-- Admin: an extra sell charge the customer agreed to pay (kept on the cost sheet through rebuilds). --}}
    @if ($isAdmin)
        <div class="card-body border-top">
            @if ($sheet?->isLocked())
                <p class="text-muted-2 mb-0" style="font-size: .84rem;"><i class="bi bi-lock me-1" aria-hidden="true"></i> The cost sheet is locked: <a href="{{ route('cost-sheets.show', $sheet) }}" class="table-link">unlock it on the cost sheet</a> (Admin) or create a revision to change the sell.</p>
            @else
                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#sell-extra" aria-expanded="false" aria-controls="sell-extra">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add sell charge
                </button>
                @if ($sheet && $byCharge->where('manual', false)->contains(fn ($r) => ! $r['key']))
                    <span class="text-muted-2 ms-2" style="font-size: .8rem;">To change a sell rate, rebuild the cost sheet once.</span>
                @endif
                <div class="collapse {{ $errors->has('description') || $errors->has('quantity') ? 'show' : '' }}" id="sell-extra">
                    <form method="POST" action="{{ route('job-sell.extra', $job) }}" class="row g-2 align-items-end mt-2">
                        @csrf
                        <div class="col-12 col-md-3">
                            <label class="form-label" for="extra-head">Charge head</label>
                            <select id="extra-head" name="charge_head_id" class="form-select form-select-sm">
                                <option value="">Other</option>
                                @foreach ($allHeads as $head)
                                    <option value="{{ $head->id }}" @selected(old('charge_head_id') == $head->id)>{{ $head->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label" for="extra-desc">Description <span class="text-danger">*</span></label>
                            <input id="extra-desc" type="text" name="description" value="{{ old('description') }}" maxlength="191" class="form-control form-control-sm" required placeholder="e.g. Extra loading labour">
                        </div>
                        <div class="col-4 col-md-1">
                            <label class="form-label" for="extra-qty">Qty</label>
                            <input id="extra-qty" type="number" step="0.01" min="0.01" name="quantity" value="{{ old('quantity', 1) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-8 col-md-2">
                            <label class="form-label" for="extra-rate">Rate ₹ <span class="text-danger">*</span></label>
                            <input id="extra-rate" type="number" step="0.01" min="0.01" name="rate" value="{{ old('rate') }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-12 col-md-3">
                            <label class="form-label" for="extra-reason">Reason <span class="text-danger">*</span></label>
                            <input id="extra-reason" type="text" name="reason" value="{{ old('reason') }}" maxlength="500" class="form-control form-control-sm" required placeholder="e.g. Agreed by customer email 10 Oct">
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Add to the sell</button>
                            <span class="form-text ms-2">It is added to the cost sheet and invoiced with the job.</span>
                        </div>
                    </form>
                </div>
            @endif
        </div>
    @endif
</details>

{{-- 3. SELL: where the price comes from, and what has been billed --}}
<div class="row g-3">
    <div class="col-12">
        <h2 class="d-flex align-items-center gap-2 mb-2" style="font-size: .95rem;">
            <span class="badge-soft badge-green" style="font-size: .8rem;"><i class="bi bi-arrow-down-left-circle me-1" aria-hidden="true"></i> SELL</span>
            What the customer pays
        </h2>

        <div class="card mb-3">
            <div class="card-body py-3">
                <div class="text-muted-2" style="font-size: .74rem; text-transform: uppercase; letter-spacing: .03em;">Agreed quotation</div>
                @if ($job->quotation)
                    <a href="{{ route('quotations.show', $job->quotation) }}" class="table-link num fw-650">{{ $job->quotation->quotation_no }}</a>
                    <span class="text-muted-2" style="font-size: .82rem;">· {{ $job->quotation->currency?->code }} @money($job->quotation->grand_total) · agreed @shortdate($job->quotation->decided_at)</span>
                    <div class="text-muted-2" style="font-size: .78rem;">The sell is worked out from these rates, on what the job actually moved.</div>
                @else
                    <p class="text-muted-2 mb-0" style="font-size: .85rem;">No quotation is linked, so nothing sets the sell. Link the agreed quotation, or add sale lines on the cost sheet by hand.</p>
                @endif
            </div>
        </div>

        {{-- What stands between the job and its tax invoice: blockers first, then checks worth doing. --}}
        @if ($readiness && $fullyBilled)
            {{-- Once the sell is fully invoiced there is nothing left to get ready: say what was billed instead. --}}
            <div class="card mb-3" id="ready-to-bill">
                <div class="card-body py-3">
                    <h3 class="h6 d-flex align-items-center gap-2 mb-0">
                        Billed <span class="badge-soft badge-green"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Fully invoiced</span>
                        <span class="text-muted-2 fw-normal" style="font-size: .82rem;">· the invoices are listed below</span>
                    </h3>
                </div>
            </div>
        @elseif ($readiness)
            <div class="card mb-3" id="ready-to-bill">
                <div class="card-body py-3">
                    <h3 class="h6 d-flex align-items-center gap-2 mb-2">
                        Ready to bill?
                        @if ($readiness['ready'])
                            <span class="badge-soft badge-green"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Yes</span>
                        @else
                            <span class="badge-soft badge-red"><i class="bi bi-x-circle me-1" aria-hidden="true"></i> Not yet</span>
                        @endif
                    </h3>
                    <ul class="list-unstyled mb-2" style="font-size: .86rem;">
                        @foreach ($readiness['items'] as $item)
                            <li class="d-flex gap-2 align-items-start py-1">
                                @if ($item['ok'])
                                    <i class="bi bi-check-circle-fill text-success mt-1" aria-hidden="true"></i><span class="visually-hidden">Done:</span>
                                @elseif ($item['blocker'])
                                    <i class="bi bi-x-circle-fill text-danger mt-1" aria-hidden="true"></i><span class="visually-hidden">Blocking:</span>
                                @else
                                    <i class="bi bi-exclamation-circle-fill text-warning mt-1" aria-hidden="true"></i><span class="visually-hidden">Check:</span>
                                @endif
                                <span>
                                    {{ $item['label'] }}
                                    @if (! $item['ok'] && $item['url'])
                                        · <a href="{{ $item['url'] }}" class="table-link">{{ $item['fix'] }}</a>
                                    @elseif (! $item['ok'] && ! $item['url'])
                                        <span class="text-muted-2">· {{ $item['fix'] }}</span>
                                    @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @can('invoices.create')
                        <a href="{{ route('invoices.create', $job) }}" class="btn btn-sm {{ $readiness['ready'] ? 'btn-success' : 'btn-outline-secondary' }}">
                            <i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i> {{ $readiness['ready'] ? 'Raise invoice' : 'Open the invoice screen' }}
                        </a>
                    @endcan
                </div>
            </div>
        @endif

        <details class="card sec mb-3" id="job-invoices" data-remember="cs-invoices" {{ $invoices->isEmpty() ? '' : 'open' }}>
            <summary>
                <h2>Invoices</h2>
                <span class="sec-meta">{{ $invoices->count() }} {{ \Illuminate\Support\Str::plural('invoice', $invoices->count()) }}</span>
            </summary>
            <div class="table-wrap">
                <table class="table table-stack mb-0">
                    <caption class="visually-hidden">Invoices raised on this job</caption>
                    <thead>
                        <tr><th scope="col">Invoice</th><th scope="col" class="text-end">Total · with GST</th><th scope="col" class="text-end">To collect</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($invoices as $invoice)
                            @php $due = $invoice->type !== 'credit_note' && $invoice->status !== 'cancelled' ? $invoice->balanceDue() : 0; @endphp
                            <tr>
                                <td class="stack-full">
                                    <a href="{{ route('invoices.show', $invoice) }}" class="table-link num fw-650">{{ $invoice->isIssued() ? $invoice->invoice_no : ($invoice->status === 'cancelled' ? 'Cancelled draft' : 'Draft') }}</a>
                                    <span class="badge-soft badge-{{ \App\Support\Format::statusTone($invoice->status) }} ms-1">{{ ucfirst(str_replace('_', ' ', $invoice->status)) }}</span>
                                    <span class="sub-line">{{ $invoiceTypes[$invoice->type] ?? $invoice->type }} · @shortdate($invoice->invoice_date)</span>
                                </td>
                                <td class="text-end num fw-650" data-label="Total · with GST">₹ @money($invoice->grand_total)
                                    <span class="sub-line fw-normal">₹ @money($invoice->basic_total) before GST</span></td>
                                <td class="text-end num {{ $due > 0 ? '' : 'text-muted-2' }}" data-label="To collect">{{ $due > 0 ? '₹ ' . $money($due) : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="stack-full text-center text-muted-2 py-4">Not invoiced yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($canBilling && $sheet)
                <div class="card-body py-2 border-top" style="font-size: .82rem;">
                    Invoiced ₹ @money($billed) of the sell ₹ @money($sell) (before GST):
                    @if ($toInvoice > 1) <strong class="text-wait">₹ @money($toInvoice) still to invoice</strong>
                    @elseif ($toInvoice < -1) <strong class="text-danger">₹ @money(-$toInvoice) invoiced above the sell</strong>
                    @else <strong class="text-success">fully invoiced</strong> @endif
                </div>
            @endif
        </details>

        {{-- Advances: money taken before the work, tied to this job and applied to its invoice when issued. --}}
        @if ($advances)
            <details class="card sec mb-3" data-remember="cs-advances" {{ $advances['rows']->isNotEmpty() ? 'open' : '' }}>
                <summary>
                    <h2>Advances</h2>
                    <span class="sec-meta">
                        @if ($advances['rows']->isEmpty()) none taken
                        @else ₹ @money($advances['received']) received · ₹ @money($advances['applied']) applied
                            @if ($advances['unapplied'] > 0.5) · <strong class="text-wait">₹ @money($advances['unapplied']) not applied yet</strong> @endif
                        @endif
                    </span>
                </summary>
                @if ($advances['rows']->isNotEmpty())
                    <div class="table-wrap">
                        <table class="table table-stack mb-0">
                            <caption class="visually-hidden">Advances received for this job</caption>
                            <thead>
                                <tr><th scope="col">Receipt</th><th scope="col" class="text-end">Amount</th><th scope="col">Applied to</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($advances['rows'] as $receipt)
                                    @php $left = round((float) $receipt->amount - (float) $receipt->allocations->sum('amount'), 2); @endphp
                                    <tr>
                                        <td class="stack-full">
                                            @can('receipts.view')
                                                <a href="{{ route('receipts.show', $receipt) }}" class="table-link num fw-650">{{ $receipt->receipt_no }}</a>
                                            @else
                                                <span class="num fw-650">{{ $receipt->receipt_no }}</span>
                                            @endcan
                                            <span class="sub-line">@shortdate($receipt->receipt_date){{ $receipt->mode ? ' · ' . $receipt->mode : '' }}{{ $receipt->reference_no ? ' · ' . $receipt->reference_no : '' }}</span>
                                        </td>
                                        <td class="text-end num fw-650" data-label="Amount">₹ @money($receipt->amount)</td>
                                        <td data-label="Applied to" style="font-size: .82rem;">
                                            @forelse ($receipt->allocations as $allocation)
                                                <div>{{ $allocation->invoice?->invoice_no ?? '—' }}: ₹ @money($allocation->amount)</div>
                                            @empty
                                                <span class="text-wait">Not applied yet</span>
                                            @endforelse
                                            @if ($receipt->allocations->isNotEmpty() && $left > 0.5)<div class="text-wait">₹ @money($left) left</div>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @can('receipts.create')
                    <div class="card-body border-top">
                        @if ($advances['unapplied'] > 0.5 && $invoices->contains(fn ($i) => $i->isIssued() && in_array($i->type, ['tax', 'debit_note'], true) && $i->balanceDue() > 0))
                            <form method="POST" action="{{ route('job-advances.apply', $job) }}" class="mb-2">
                                @csrf
                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i> Apply the advance to the invoice now</button>
                            </form>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#advance-form" aria-expanded="false" aria-controls="advance-form">
                            <i class="bi bi-piggy-bank me-1" aria-hidden="true"></i> Record advance
                        </button>
                        <div class="collapse {{ $errors->has('amount') || $errors->has('receipt_date') ? 'show' : '' }}" id="advance-form">
                            <form method="POST" action="{{ route('job-advances.store', $job) }}" class="row g-2 align-items-end mt-2">
                                @csrf
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="adv-amount">Amount ₹ <span class="text-danger">*</span></label>
                                    <input id="adv-amount" type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="adv-date">Date received <span class="text-danger">*</span></label>
                                    <input id="adv-date" type="date" name="receipt_date" value="{{ old('receipt_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="adv-mode">Mode</label>
                                    <select id="adv-mode" name="mode" class="form-select form-select-sm">
                                        @foreach (['NEFT', 'RTGS', 'IMPS', 'UPI', 'Cheque', 'Cash', 'Bank transfer'] as $mode)
                                            <option value="{{ $mode }}" @selected(old('mode') === $mode)>{{ $mode }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="adv-ref">Reference / UTR</label>
                                    <input id="adv-ref" type="text" name="reference_no" value="{{ old('reference_no') }}" maxlength="60" class="form-control form-control-sm">
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Save advance</button>
                                    <span class="form-text ms-2">Saved as a receipt from {{ ($job->billingToCustomer ?? $job->customer)?->name }}, applied to the invoice when it is issued.</span>
                                </div>
                            </form>
                        </div>
                    </div>
                @endcan
            </details>
        @endif
    </div>
</div>
</div>{{-- #tab-money --}}

{{-- ===================== Costs tab: what is booked against the job, and the budget it is judged against ===================== --}}
<div class="tab-pane fade {{ $paneOn('tab-costs') }}" id="tab-costs">
    <div class="row g-3 mb-2">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Cost · we pay <span class="text-muted-2 fw-normal">(before GST)</span></div>
                <div class="stat-value num">₹ @money($cost)</div>
                <div class="stat-meta" title="The cost sheet is the job's costing from the quotation: sell and cost by charge, used for the invoices">{{ $sheet ? 'on the cost sheet (costing from the quotation)' : 'preview, cost sheet not built' }}</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card tone-green">
                <div class="stat-label">Booked and approved</div>
                <div class="stat-value num">₹ @money($approvedCost)</div>
                <div class="stat-meta {{ $unbooked['total'] > 0 ? 'text-wait' : '' }}">{{ $unbooked['total'] > 0 ? '₹ ' . $money($unbooked['total']) . ' only on the cost sheet' : 'as expenses on this job' }}</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="stat-card tone-amber">
                <div class="stat-label">Waiting approval</div>
                <div class="stat-value num">₹ @money($waiting)</div>
                <div class="stat-meta">not counted until approved</div>
            </div>
        </div>
        @if ($canSeeBills)
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="stat-card tone-blue">
                    <div class="stat-label">Owed to vendors</div>
                    <div class="stat-value num">₹ @money($owedToVendors)</div>
                    <div class="stat-meta">on {{ $vendorBills->count() }} vendor {{ \Illuminate\Support\Str::plural('bill', $vendorBills->count()) }}</div>
                </div>
            </div>
        @endif
    </div>

    <div class="card mb-3">
        <div class="card-body py-2">
            @if ($nextCost)
                <h2 class="fw-650 mb-1" style="font-size: .9rem;"><i class="bi bi-signpost-2 me-1" aria-hidden="true"></i> Costs: to check</h2>
                <ul class="list-unstyled mb-0" style="font-size: .86rem;">
                    @foreach ($nextCost as $i => [$level, $icon, $text])
                        <li class="py-1 {{ $i === 0 ? 'fw-650' : '' }} {{ $level === 'danger' ? 'text-danger' : ($level === 'warning' ? 'text-wait' : '') }}">
                            <i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i> {{ $text }}
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="text-success fw-650" style="font-size: .88rem;"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Costs in order: approved, booked and with their vendor bills.</div>
            @endif
            <div class="d-flex flex-wrap gap-2 mt-2">
                @can('expenses.create')
                    <a href="#cost-plan-add" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add a cost</a>
                @endcan
                @if ($sheet)
                    <a href="{{ route('cost-sheets.show', $sheet) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-calculator me-1" aria-hidden="true"></i> Open cost sheet</a>
                @endif
            </div>
        </div>
    </div>

{{-- Road: each truck's cost and sell, entered per LR (in Costs, beside the expenses). Transporter, weight and payments sit under the main values. --}}
@if ($usedLrs->isNotEmpty())
    <details class="card sec mb-3" data-remember="cs-trucks" open>
        <summary>
            <h2>Trucks: cost and sell</h2>
            <span class="sec-meta">
                {{ $usedLrs->count() }} {{ \Illuminate\Support\Str::plural('truck', $usedLrs->count()) }} ·
                sell ₹ @money($truckSell) · cost ₹ @money($truckCost) ·
                margin <strong class="{{ $tone($truckSell - $truckCost) }}">{{ $signed($truckSell - $truckCost) }}</strong>
            </span>
        </summary>
        <div class="table-wrap">
            <table class="table table-stack mb-0">
                <caption class="visually-hidden">Each truck's sell to the customer and cost from the transporter</caption>
                <thead>
                    <tr>
                        <th scope="col">Truck</th>
                        <th scope="col" class="text-end text-success">Sell · customer</th>
                        <th scope="col" class="text-end text-danger">Cost · transporter</th>
                        <th scope="col" class="text-end">Margin</th>
                        <th scope="col"><span class="visually-hidden">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($usedLrs as $lr)
                        @php
                            $tSell = $sellOf($lr); $tCost = $costOf($lr); $tMargin = $tSell !== null && $tCost !== null ? $tSell - $tCost : null;
                            [$bTone, $bLabel] = $lr->freightExpense ? ($expenseStatus[$lr->freightExpense->status] ?? ['grey', $lr->freightExpense->status]) : ['grey', 'Not booked'];
                            $weight = $lr->quantityMt() ? rtrim(rtrim(number_format($lr->quantityMt(), 3), '0'), '.') . ' MT' : null;
                        @endphp
                        <tr>
                            <td class="stack-full">
                                <a href="{{ route('lr.show', $lr) }}" class="table-link num fw-650">{{ $lr->lr_no }}</a>
                                <span class="num text-muted-2"> · {{ $lr->vehicle_no ?? '—' }}</span>
                                <span class="sub-line">{{ $lr->transporter?->name ?? 'No transporter' }}{{ $weight ? ' · ' . $weight : '' }}</span>
                                <span class="badge-soft badge-{{ $bTone }} mt-1" title="The trip freight booked as the job's expense">Cost {{ strtolower($bLabel) }}</span>
                            </td>
                            <td class="text-end num" data-label="Sell">
                                {{ $tSell !== null ? '₹ ' . $money($tSell) : '—' }}
                                @if ($lr->bid_rate_per_mt !== null)<span class="sub-line">@ ₹ {{ $money($lr->bid_rate_per_mt) }}/MT</span>
                                @elseif ($tSell !== null)<span class="sub-line" title="From the job's quotation, until a rate is entered on the truck's Cost and Sell page">as quoted</span>@endif
                            </td>
                            <td class="text-end num" data-label="Cost">
                                {{ $tCost !== null ? '₹ ' . $money($tCost) : '—' }}
                                @if ($lr->transporterCharges() > 0)<span class="sub-line" title="Hamali, surcharge, risk and statistical charges on the LR">incl. ₹ {{ $money($lr->transporterCharges()) }} LR charges</span>@endif
                                @if ($lr->advance_paid !== null)<span class="sub-line">advance ₹ {{ $money($lr->advance_paid) }}</span>@endif
                                @if ($lr->balance_payable !== null)
                                    <span class="sub-line {{ $lr->balance_paid_on ? 'text-success' : '' }}">balance ₹ {{ $money($lr->balance_payable) }}{{ $lr->balance_paid_on ? ', paid ' . \App\Support\Format::date($lr->balance_paid_on) : ' to pay' }}</span>
                                @endif
                            </td>
                            <td class="text-end num fw-650 {{ $tMargin !== null ? $tone($tMargin) : '' }}" data-label="Margin">{{ $tMargin !== null ? $signed($tMargin) . ($tMargin < 0 ? ' loss' : '') : '—' }}</td>
                            <td class="text-end">
                                @can('lr.edit')
                                    <a href="{{ route('jobs.lr-payment', [$job, $lr]) }}" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="Cost and sell for LR {{ $lr->lr_no }}"><i class="bi bi-currency-rupee" aria-hidden="true"></i> Cost &amp; sell</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="fw-650" style="background: var(--surface-2);">
                        <th scope="row" class="stack-full">Total, {{ $usedLrs->count() }} {{ \Illuminate\Support\Str::plural('truck', $usedLrs->count()) }}</th>
                        <td class="text-end num" data-label="Sell">₹ @money($truckSell)</td>
                        <td class="text-end num" data-label="Cost">₹ @money($truckCost)</td>
                        <td class="text-end num {{ $tone($truckSell - $truckCost) }}" data-label="Margin">{{ $signed($truckSell - $truckCost) }}</td>
                        <td class="stack-hide"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </details>
@endif

    @include('jobs._cost-expenses')
</div>{{-- #tab-costs --}}

@once
    @push('styles')
        <style>
            /* The step number on each billing button: 1 build or rebuild the cost sheet, 2 PI / invoice, 3 statement. */
            .sell-steps__no { display: inline-flex; align-items: center; justify-content: center; width: 1.15rem; height: 1.15rem; margin-right: .35rem; border-radius: 50%; font-size: .68rem; font-weight: 700; background: rgba(15, 35, 66, .1); }
            [data-theme="dark"] .sell-steps__no { background: rgba(255, 255, 255, .15); }
            .btn-primary .sell-steps__no { background: rgba(255, 255, 255, .25); }
        </style>
    @endpush
@endonce
