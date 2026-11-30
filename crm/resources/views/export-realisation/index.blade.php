@extends('layouts.app')

@section('title', 'Export realisation')

@php
    $badge = ['realised' => ['badge-green', 'Realised'], 'overdue' => ['badge-red', 'Overdue'], 'due_soon' => ['badge-amber', 'Due soon'], 'part' => ['badge-blue', 'Part received'], 'pending' => ['badge-grey', 'Pending']];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Export realisation</h1>
            <p>Sale proceeds of exports that must come home within {{ $days }} days of the shipping bill. Start tracking from an export job.</p>
        </div>
        @can('export_realisation.export')
        <a data-download data-share href="{{ request()->fullUrlWithQuery(['csv' => 1]) }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i> CSV</a>
        @endcan
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6"><a href="{{ route('export-realisation.index', ['status' => 'overdue']) }}" class="text-decoration-none"><div class="stat-card tone-red"><div class="stat-label">Overdue</div><div class="stat-value num">{{ $alerts['overdue'] }}</div></div></a></div>
        <div class="col-6"><a href="{{ route('export-realisation.index', ['status' => 'due_soon']) }}" class="text-decoration-none"><div class="stat-card tone-amber"><div class="stat-label">Due within 30 days</div><div class="stat-value num">{{ $alerts['soon'] }}</div></div></a></div>
    </div>

    <div class="card">
        <div class="card-header">
            <form method="GET" class="d-flex gap-2 align-items-center">
                <label class="visually-hidden" for="f-status">Status</label>
                <select id="f-status" name="status" class="form-select form-select-sm" data-autosubmit>
                    <option value="">All statuses</option>
                    @foreach ($badge as $key => [$class, $label])<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
                </select>
            </form>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Job</th><th class="d-none d-md-table-cell">Shipping bill</th><th class="text-end">Value</th><th class="text-end">Outstanding</th><th>Due</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td><a href="{{ route('export-realisation.show', $r) }}" class="table-link fw-650 num">{{ $r->job->job_no }}</a><div class="text-muted-2" style="font-size: .74rem;">{{ $r->job->customer?->name }}</div></td>
                            <td class="d-none d-md-table-cell num">{{ $r->job->sb_no ?: '-' }}<div class="text-muted-2" style="font-size: .74rem;">@if ($r->job->sb_date)@shortdate($r->job->sb_date)@endif</div></td>
                            <td class="text-end num">{{ $r->currency->code }} {{ number_format((float) $r->invoice_value, 2) }}</td>
                            <td class="text-end num">{{ number_format($r->outstanding(), 2) }}</td>
                            <td class="num">@shortdate($r->due_on)@if ($r->state !== 'realised')<div class="text-muted-2" style="font-size: .74rem;">{{ $r->daysLeft() < 0 ? abs($r->daysLeft()) . ' days late' : $r->daysLeft() . ' days left' }}</div>@endif</td>
                            <td><span class="badge-soft {{ $badge[$r->state][0] }}">{{ $badge[$r->state][1] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-muted-2 py-5">Nothing is being tracked{{ request('status') ? ' with that status' : ' yet. Open an export job and choose Track realisation' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
