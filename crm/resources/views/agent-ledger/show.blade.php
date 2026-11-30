@extends('layouts.app')

@section('title', $agent->name . ' ledger')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $agent->name }}</h1>
            <p>Account statement &middot; {{ $agent->country?->name }}@if ($agent->is_coloader) &middot; co-loader @endif</p>
        </div>
        <div class="d-flex gap-2">
            @can('agent_ledger.export')
            <a data-download data-share href="{{ request()->fullUrlWithQuery(['csv' => 1]) }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i> CSV</a>
            @endcan
            <a href="{{ route('agent-ledger.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> All agents</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4"><div class="stat-card tone-{{ $balance['inr'] > 0 ? 'green' : ($balance['inr'] < 0 ? 'red' : 'blue') }}"><div class="stat-label">Balance (₹)</div><div class="stat-value num">{{ number_format(abs($balance['inr']), 2) }} {{ $balance['inr'] > 0 ? 'Dr' : ($balance['inr'] < 0 ? 'Cr' : '') }}</div><div class="stat-meta">{{ $balance['inr'] > 0 ? 'the agent owes the company' : ($balance['inr'] < 0 ? 'the company owes the agent' : 'settled') }}</div></div></div>
        <div class="col-md-8"><div class="stat-card tone-blue"><div class="stat-label">By currency</div><div class="stat-value num" style="font-size: 1.1rem;">@forelse ($balance['by_currency'] as $b){{ $b['code'] }} {{ number_format($b['balance'], 2) }}@if (! $loop->last) &nbsp;|&nbsp; @endif @empty Nothing recorded yet @endforelse</div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h2>Statement</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Date</th><th>Entry</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end d-none d-md-table-cell">₹ balance</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($entries as $e)
                                <tr>
                                    <td class="num">@shortdate($e->entry_date)</td>
                                    <td>{{ $e->categoryLabel() }}@if ($e->job) &middot; <a href="{{ route('jobs.show', $e->job) }}" class="table-link num">{{ $e->job->job_no }}</a>@endif
                                        <div class="text-muted-2" style="font-size: .74rem;">{{ $e->reference }} {{ $e->narration }}</div></td>
                                    <td class="text-end num">{{ $e->direction === 'debit' ? $e->currency->code . ' ' . number_format((float) $e->amount, 2) : '' }}</td>
                                    <td class="text-end num">{{ $e->direction === 'credit' ? $e->currency->code . ' ' . number_format((float) $e->amount, 2) : '' }}</td>
                                    <td class="text-end num d-none d-md-table-cell">{{ number_format($e->running_inr, 2) }}</td>
                                    <td class="text-end">
                                        @can('agent_ledger.create')
                                            @if (! $e->reversal_of_id && ! in_array($e->id, $reversed, true))
                                                <form method="POST" action="{{ route('agent-ledger.reverse', [$agent, $e]) }}" data-confirm="Reverse this entry with an opposite one?">@csrf<button class="btn btn-sm btn-outline-secondary" type="submit">Reverse</button></form>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted-2 py-4">No entries yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @can('agent_ledger.create')
            <div class="col-lg-4">
                <form method="POST" action="{{ route('agent-ledger.store', $agent) }}" class="card mb-3">
                    @csrf
                    <div class="card-header"><h2>New entry</h2></div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-12"><label class="form-label" for="e-cat">Type</label>
                                <select id="e-cat" name="category" class="form-select" required>@foreach (\App\Models\AgentLedgerEntry::CATEGORIES as $key => [$label, $dir])<option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>@endforeach</select></div>
                            <div class="col-12"><label class="form-label" for="e-dir">Debit or credit (only for "Other")</label>
                                <select id="e-dir" name="direction" class="form-select"><option value="">-</option><option value="debit">Debit (agent owes us)</option><option value="credit">Credit (we owe the agent)</option></select></div>
                            <div class="col-6"><label class="form-label" for="e-date">Date</label><input id="e-date" type="date" name="entry_date" class="form-control" value="{{ old('entry_date', now()->toDateString()) }}" required></div>
                            <div class="col-6"><label class="form-label" for="e-cur">Currency</label>
                                <select id="e-cur" name="currency_id" class="form-select" required>@foreach ($currencies as $c)<option value="{{ $c->id }}" @selected(old('currency_id', $agent->currency_id) == $c->id)>{{ $c->code }}</option>@endforeach</select></div>
                            <div class="col-6"><label class="form-label" for="e-amt">Amount</label><input id="e-amt" type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount') }}" required></div>
                            <div class="col-6"><label class="form-label" for="e-rate">Rate to ₹</label><input id="e-rate" type="number" step="0.000001" min="0" name="exchange_rate" class="form-control" value="{{ old('exchange_rate') }}" placeholder="from the rates on file"></div>
                            <div class="col-12"><label class="form-label" for="e-job">Job (optional)</label>
                                <select id="e-job" name="job_id" class="form-select"><option value="">None</option>@foreach ($jobs as $j)<option value="{{ $j->id }}">{{ $j->job_no }}</option>@endforeach</select></div>
                            <div class="col-12"><label class="form-label" for="e-ref">Reference</label><input id="e-ref" name="reference" class="form-control" maxlength="100" value="{{ old('reference') }}"></div>
                            <div class="col-12"><label class="form-label" for="e-note">Narration</label><textarea id="e-note" name="narration" rows="2" class="form-control" maxlength="1000">{{ old('narration') }}</textarea></div>
                        </div>
                    </div>
                    <div class="card-footer text-end"><button class="btn btn-primary" type="submit">Record entry</button></div>
                </form>

                <form method="POST" action="{{ route('agent-ledger.profit-share', $agent) }}" class="card">
                    @csrf
                    <div class="card-header"><h2>Profit share from a job</h2></div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-8"><label class="form-label" for="p-job">Job</label><select id="p-job" name="job_id" class="form-select" required><option value="">Select</option>@foreach ($jobs as $j)<option value="{{ $j->id }}">{{ $j->job_no }}</option>@endforeach</select></div>
                            <div class="col-4"><label class="form-label" for="p-pct">Share %</label><input id="p-pct" type="number" step="0.01" min="0.01" max="100" name="percent" class="form-control" required></div>
                        </div>
                        <div class="form-text">Credits the agent that percentage of the margin on the job's cost sheet.</div>
                    </div>
                    <div class="card-footer text-end"><button class="btn btn-outline-secondary" type="submit">Credit profit share</button></div>
                </form>
            </div>
        @endcan
    </div>
@endsection
