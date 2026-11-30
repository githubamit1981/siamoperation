@extends('layouts.app')

@section('title', 'Realisation ' . $realisation->job->job_no)

@php
    $badge = ['realised' => ['badge-green', 'Realised'], 'overdue' => ['badge-red', 'Overdue'], 'due_soon' => ['badge-amber', 'Due soon'], 'part' => ['badge-blue', 'Part received'], 'pending' => ['badge-grey', 'Pending']];
    $code = $realisation->currency->code;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Realisation &middot; {{ $realisation->job->job_no }}</h1>
            <p>{{ $realisation->job->customer?->name }} &middot; shipping bill {{ $realisation->job->sb_no ?: 'not entered' }}@if ($realisation->job->sb_date) of @shortdate($realisation->job->sb_date)@endif</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('jobs.show', $realisation->job) }}" class="btn btn-outline-secondary"><i class="bi bi-box-arrow-up-right me-1"></i> Job</a>
            <a href="{{ route('export-realisation.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> All exports</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">Invoice value</div><div class="stat-value num">{{ $code }} {{ number_format((float) $realisation->invoice_value, 2) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-green"><div class="stat-label">Received</div><div class="stat-value num">{{ $code }} {{ number_format($realisation->received(), 2) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-{{ $state === 'overdue' ? 'red' : 'amber' }}"><div class="stat-label">Still to come</div><div class="stat-value num">{{ $code }} {{ number_format($realisation->outstanding(), 2) }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-{{ $state === 'overdue' ? 'red' : 'blue' }}"><div class="stat-label">Due by</div><div class="stat-value num">@shortdate($realisation->due_on)</div><div class="stat-meta"><span class="badge-soft {{ $badge[$state][0] }}">{{ $badge[$state][1] }}</span>@if ($state !== 'realised') {{ $realisation->daysLeft() < 0 ? abs($realisation->daysLeft()) . ' days late' : $realisation->daysLeft() . ' days left' }}@endif</div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><h2>Remittances received</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Date</th><th class="text-end">Amount</th><th class="text-end d-none d-xl-table-cell">Rate</th><th class="text-end">₹</th><th class="d-none d-xl-table-cell">Reference</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($realisation->receipts as $receipt)
                                <tr>
                                    <td class="num">@shortdate($receipt->received_on)</td>
                                    <td class="text-end num">{{ $code }} {{ number_format((float) $receipt->amount, 2) }}</td>
                                    <td class="text-end num d-none d-xl-table-cell">{{ number_format((float) $receipt->exchange_rate, 4) }}</td>
                                    <td class="text-end num">@money($receipt->amount_inr)</td>
                                    <td class="d-none d-xl-table-cell">{{ $receipt->reference }}</td>
                                    <td class="text-end">
                                        @can('export_realisation.edit')
                                            <form method="POST" action="{{ route('export-realisation.receipts.destroy', [$realisation, $receipt]) }}" data-confirm="Remove this remittance?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-secondary" type="submit">Remove</button></form>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted-2 py-4">Nothing received yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            @can('export_realisation.create')
                @if (! $realisation->isRealised())
                    <form method="POST" action="{{ route('export-realisation.receive', $realisation) }}" class="card">
                        @csrf
                        <div class="card-header"><h2>Record a remittance</h2></div>
                        <div class="card-body">
                            <div class="row g-2">
                                <div class="col-6 col-md-3"><label class="form-label" for="r-date">Received on <span class="text-danger">*</span></label><input id="r-date" type="date" name="received_on" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('received_on', now()->toDateString()) }}" required></div>
                                <div class="col-6 col-md-3"><label class="form-label" for="r-amt">Amount ({{ $code }}) <span class="text-danger">*</span></label><input id="r-amt" type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount', $realisation->outstanding()) }}" required></div>
                                <div class="col-6 col-md-3"><label class="form-label" for="r-rate">Rate to ₹</label><input id="r-rate" type="number" step="0.000001" min="0" name="exchange_rate" class="form-control" value="{{ old('exchange_rate') }}" placeholder="rate on file"></div>
                                <div class="col-6 col-md-3"><label class="form-label" for="r-ref">Bank reference</label><input id="r-ref" name="reference" class="form-control" maxlength="100" value="{{ old('reference') }}"></div>
                            </div>
                        </div>
                        <div class="card-footer text-end"><button class="btn btn-primary" type="submit">Record remittance</button></div>
                    </form>
                @endif
            @endcan
        </div>

        <div class="col-lg-5">
            <form method="POST" action="{{ route('export-realisation.update', $realisation) }}" class="card">
                @csrf @method('PATCH')
                <div class="card-header"><h2>Details &amp; incentives</h2></div>
                <div class="card-body">
                    @cannot('export_realisation.edit')<fieldset disabled>@endcannot
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label" for="d-val">Invoice value ({{ $code }})</label><input id="d-val" type="number" step="0.01" name="invoice_value" class="form-control" value="{{ old('invoice_value', round((float) $realisation->invoice_value, 2)) }}" required></div>
                        <div class="col-6"><label class="form-label" for="d-due">Due by</label><input id="d-due" type="date" name="due_on" class="form-control" value="{{ old('due_on', $realisation->due_on->toDateString()) }}" required></div>
                        <div class="col-6"><label class="form-label" for="d-bank">Bank</label><input id="d-bank" name="bank_name" class="form-control" maxlength="191" value="{{ old('bank_name', $realisation->bank_name) }}"></div>
                        <div class="col-6"><label class="form-label" for="d-ad">AD code</label><input id="d-ad" name="ad_code" class="form-control" maxlength="30" value="{{ old('ad_code', $realisation->ad_code) }}"></div>
                        <div class="col-6"><label class="form-label" for="d-brc">BRC number</label><input id="d-brc" name="brc_no" class="form-control" maxlength="60" value="{{ old('brc_no', $realisation->brc_no) }}"></div>
                        <div class="col-6"><label class="form-label" for="d-brcd">BRC date</label><input id="d-brcd" type="date" name="brc_date" class="form-control" value="{{ old('brc_date', $realisation->brc_date?->toDateString()) }}"></div>
                        <div class="col-6"><label class="form-label" for="d-dbk">Drawback (₹)</label><input id="d-dbk" type="number" step="0.01" min="0" name="drawback_amount" class="form-control" value="{{ old('drawback_amount', $realisation->drawback_amount) }}"></div>
                        <div class="col-6"><label class="form-label" for="d-dbkd">Drawback received on</label><input id="d-dbkd" type="date" name="drawback_received_on" class="form-control" value="{{ old('drawback_received_on', $realisation->drawback_received_on?->toDateString()) }}"></div>
                        <div class="col-6"><label class="form-label" for="d-rod">RoDTEP (₹)</label><input id="d-rod" type="number" step="0.01" min="0" name="rodtep_amount" class="form-control" value="{{ old('rodtep_amount', $realisation->rodtep_amount) }}"></div>
                        <div class="col-6"><label class="form-label" for="d-rodd">RoDTEP received on</label><input id="d-rodd" type="date" name="rodtep_received_on" class="form-control" value="{{ old('rodtep_received_on', $realisation->rodtep_received_on?->toDateString()) }}"></div>
                        <div class="col-12"><label class="form-label" for="d-rem">Remarks</label><textarea id="d-rem" name="remarks" rows="2" class="form-control" maxlength="2000">{{ old('remarks', $realisation->remarks) }}</textarea></div>
                    </div>
                    @cannot('export_realisation.edit')</fieldset>@endcannot
                </div>
                @can('export_realisation.edit')<div class="card-footer text-end"><button class="btn btn-primary" type="submit">Save</button></div>@endcan
            </form>
        </div>
    </div>
@endsection
