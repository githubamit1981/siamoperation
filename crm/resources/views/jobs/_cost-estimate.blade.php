{{-- Estimated vs actual cost on the job's Cost and Sell tab, as a section that opens and closes: the comparison by
     charge, then the Estimate Cost lines themselves, each of which can be corrected or removed. Actual = approved costs
     before GST; waiting = booked, not yet approved. Tables turn into cards on a phone (partials.responsive-sections). --}}
@include('partials.responsive-sections')
@php
    $variance = app(\App\Services\CostSheets\CostVariance::class)->forJob($job);
    $estimateLines = $job->costEstimates()->with(['chargeHead:id,name', 'creator:id,name'])->orderBy('id')->get();
    $estimateHeads = \App\Models\ChargeHead::where('is_active', true)->orderBy('sort_order')->get(['id', 'name']);
    // Over budget is red with a "+", under is green with a "−": the sign says it as well as the colour.
    $vTone = fn (float $v) => $v > 0 ? 'text-danger' : ($v < 0 ? 'text-success' : '');
    $vSigned = fn (float $v) => ($v > 0 ? '+₹ ' : ($v < 0 ? '−₹ ' : '₹ ')) . \App\Support\Format::money(abs($v));
@endphp
<details class="card sec mb-3" id="cost-estimate" data-remember="cs-estimate" {{ $estimateLines->isNotEmpty() ? 'open' : '' }}>
    <summary>
        <h2>Estimated vs actual cost</h2>
        <span class="sec-meta">
            @if ($variance['estimated'] > 0)
                ₹ @money($variance['estimated']) estimated ·
                <strong class="{{ $vTone($variance['variance']) }}">{{ $vSigned($variance['variance']) }} {{ $variance['variance'] > 0 ? 'over' : ($variance['variance'] < 0 ? 'under' : '') }}</strong>
                @if ($variance['percent'] !== null) ({{ $variance['percent'] > 0 ? '+' : '' }}{{ $variance['percent'] }}%) @endif
            @else
                No Estimate Cost yet
            @endif
        </span>
        @if ($variance['waiting'] > 0 && $variance['estimated'] > 0)
            <span class="sec-actions">
                <span class="badge-soft {{ $variance['projected_variance'] > 0 ? 'badge-amber' : 'badge-grey' }}" title="If the costs waiting approval are approved as booked">
                    Projected {{ $vSigned($variance['projected_variance']) }}
                </span>
            </span>
        @endif
    </summary>

    <div class="card-body py-2 text-muted-2" style="font-size: .8rem;">
        The <strong>budget</strong> for this job, set before the work starts, against what was booked.
        <strong>Actual</strong> = approved costs before GST. <strong>Waiting</strong> = costs booked but not yet approved.
        <strong>Variance</strong> = actual − estimated (+ is over budget).
    </div>
    <div class="table-wrap">
        <table class="table table-stack mb-0">
            <caption class="visually-hidden">Estimated cost against actual cost for each charge</caption>
            <thead>
                <tr>
                    <th scope="col">Charge</th>
                    <th scope="col" class="text-end">Estimated</th>
                    <th scope="col" class="text-end">Actual</th>
                    <th scope="col" class="text-end">Variance</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($variance['lines'] as $line)
                    <tr>
                        <td class="stack-full">{{ $line['label'] }} @if ($line['estimated'] == 0) <span class="badge-soft badge-amber ms-1">Not estimated</span> @endif</td>
                        <td class="text-end num" data-label="Estimated">₹ @money($line['estimated'])</td>
                        <td class="text-end num" data-label="Actual">
                            ₹ @money($line['actual'])
                            @if ($line['waiting'] > 0)<span class="sub-line text-wait">+ ₹ @money($line['waiting']) waiting</span>@endif
                        </td>
                        <td class="text-end num fw-650 {{ $vTone($line['variance']) }}" data-label="Variance">{{ $vSigned($line['variance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="stack-full text-center text-muted-2 py-4">No estimate entered and no cost booked yet.</td></tr>
                @endforelse
            </tbody>
            @if ($variance['lines'])
                <tfoot>
                    <tr style="background: var(--surface-2);">
                        <th scope="row" class="stack-full">Total</th>
                        <td class="text-end num fw-650" data-label="Estimated">₹ @money($variance['estimated'])</td>
                        <td class="text-end num fw-650" data-label="Actual">
                            ₹ @money($variance['actual'])
                            @if ($variance['waiting'] > 0)<span class="sub-line text-wait">+ ₹ @money($variance['waiting']) waiting</span>@endif
                        </td>
                        <td class="text-end num fw-650 {{ $vTone($variance['variance']) }}" data-label="Variance">{{ $vSigned($variance['variance']) }}</td>
                    </tr>
                    @if ($variance['waiting'] > 0)
                        <tr>
                            <td colspan="3" class="stack-full text-end text-muted-2" style="font-size: .82rem;">
                                If the waiting costs are approved: projected cost ₹ @money($variance['projected'])
                            </td>
                            <td class="text-end num {{ $vTone($variance['projected_variance']) }}" style="font-size: .82rem;" data-label="Projected">{{ $vSigned($variance['projected_variance']) }}</td>
                        </tr>
                    @endif
                </tfoot>
            @endif
        </table>
    </div>

    {{-- The Estimate Cost lines as entered: each can be corrected or removed. --}}
    <div class="card-body border-top">
        <h3 class="h6 mb-2">Estimate Cost <span class="text-muted-2 fw-normal">({{ $estimateLines->count() }})</span></h3>
        @if ($estimateLines->isEmpty())
            <p class="text-muted-2 mb-0" style="font-size: .86rem;">No Estimate Cost yet. Add the expected cost of each charge below (freight, labour, loading …) before the work starts.</p>
        @else
            <div class="table-wrap">
                <table class="table table-sm table-stack mb-0">
                    <caption class="visually-hidden">Estimate Cost lines</caption>
                    <thead>
                        <tr><th scope="col">Line</th><th scope="col" class="text-end">Amount</th><th scope="col"><span class="visually-hidden">Change</span></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($estimateLines as $est)
                            <tr>
                                <td class="stack-full">
                                    <span class="fw-650">{{ $est->chargeHead?->name ?? 'Other' }}</span> · {{ $est->description }}
                                    <span class="sub-line">
                                        {{ $est->creator?->name ?? '—' }} · @shortdate($est->created_at)
                                        @if ($est->updated_at && $est->updated_at->gt($est->created_at->copy()->addMinute())) · edited @shortdate($est->updated_at) @endif
                                    </span>
                                </td>
                                <td class="text-end num" data-label="Amount">₹ @money($est->amount_inr)</td>
                                <td class="text-end text-nowrap stack-full">
                                    @can('expenses.edit')
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#est-edit-{{ $est->id }}"
                                                aria-expanded="false" aria-controls="est-edit-{{ $est->id }}" aria-label="Edit {{ $est->description }}" title="Edit">
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </button>
                                        <form method="POST" action="{{ route('job-estimates.destroy', $est) }}" class="d-inline" data-confirm="Remove the Estimate Cost &quot;{{ $est->description }}&quot;?">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Remove {{ $est->description }}" title="Remove"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                            @can('expenses.edit')
                                <tr class="collapse" id="est-edit-{{ $est->id }}">
                                    <td colspan="3" class="stack-full" style="background: var(--surface-2);">
                                        <form method="POST" action="{{ route('job-estimates.update', $est) }}" class="row g-2 align-items-end">
                                            @csrf @method('PUT')
                                            <div class="col-12 col-md-4">
                                                <label class="form-label" for="est-head-{{ $est->id }}">Charge head</label>
                                                <select id="est-head-{{ $est->id }}" name="charge_head_id" class="form-select form-select-sm">
                                                    <option value="">Other</option>
                                                    @foreach ($estimateHeads as $head)
                                                        <option value="{{ $head->id }}" @selected($est->charge_head_id === $head->id)>{{ $head->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <label class="form-label" for="est-desc-{{ $est->id }}">Description</label>
                                                <input id="est-desc-{{ $est->id }}" type="text" name="description" value="{{ $est->description }}" maxlength="191" class="form-control form-control-sm" required>
                                            </div>
                                            <div class="col-6 col-md-2">
                                                <label class="form-label" for="est-amt-{{ $est->id }}">Amount ₹</label>
                                                <input id="est-amt-{{ $est->id }}" type="number" step="0.01" min="0.01" name="amount_inr" value="{{ round((float) $est->amount_inr, 2) }}" class="form-control form-control-sm" required>
                                            </div>
                                            <div class="col-6 col-md-2 d-grid">
                                                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i> Save</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            @endcan
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr><th scope="row" class="stack-full">Total Estimate Cost</th><td class="text-end num fw-650" data-label="Total">₹ @money($estimateLines->sum('amount_inr'))</td><td class="stack-hide"></td></tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </div>

    @can('expenses.create')
        <div class="card-body border-top">
            <h3 class="h6 mb-2">Add an Estimate Cost</h3>
            <form method="POST" action="{{ route('job-estimates.store', $job) }}" class="row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-4">
                    <label class="form-label" for="est-head">Charge head</label>
                    <select id="est-head" name="charge_head_id" class="form-select form-select-sm">
                        <option value="">Other</option>
                        @foreach ($estimateHeads as $head)
                            <option value="{{ $head->id }}">{{ $head->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="est-desc">Description</label>
                    <input id="est-desc" type="text" name="description" maxlength="191" class="form-control form-control-sm" required placeholder="e.g. Freight, 2 vehicles">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="est-amt">Amount ₹</label>
                    <input id="est-amt" type="number" step="0.01" min="0.01" name="amount_inr" class="form-control form-control-sm" required>
                </div>
                <div class="col-6 col-md-2 d-grid">
                    <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Add</button>
                </div>
            </form>
            <div class="form-text">Pick the same charge head the cost will be booked under, so estimate and actual line up on one row.</div>
        </div>
    @endcan
</details>
