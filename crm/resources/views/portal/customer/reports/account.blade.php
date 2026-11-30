@extends('layouts.portal')

@section('title', 'Account summary')

@section('content')
    <div class="page-head">
        <div><h1>Account summary</h1><p>What has been billed, paid and is still outstanding.</p></div>
        <div class="d-flex gap-2">
            <a data-download data-share href="{{ route('portal.reports.account', ['export' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1"></i> Excel</a>
            <a href="{{ route('portal.reports') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-4"><div class="stat-card tone-blue"><div class="stat-label">Billed</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals['billed']) }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-green"><div class="stat-label">Paid</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals['received']) }}</div></div></div>
        <div class="col-4"><div class="stat-card tone-{{ $totals['outstanding'] > 0 ? 'amber' : 'green' }}"><div class="stat-label">Outstanding</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($totals['outstanding']) }}</div></div></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h2>How old the outstanding is</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @foreach ($buckets as $label => $amount)
                                <tr><td>{{ $label }}{{ $label !== 'Not yet due' ? ' overdue' : '' }}</td><td class="text-end num {{ $amount > 0 && $label !== 'Not yet due' ? 'text-danger fw-650' : '' }}">₹ @money($amount)</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h2>By month</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Month</th><th class="text-end">Billed</th><th class="text-end">Paid</th><th class="text-end">Still outstanding</th></tr></thead>
                        <tbody>
                            @forelse ($months as $m)
                                <tr><td>{{ $m['month']->format('M Y') }}</td><td class="text-end num">@money($m['billed'])</td><td class="text-end num">@money($m['received'])</td><td class="text-end num">@money($m['outstanding'])</td></tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted-2 py-4">No invoices yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
