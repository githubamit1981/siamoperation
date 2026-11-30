@extends('layouts.app')

@section('title', 'Detention alerts')

@php
    $stateLabel = ['over' => ['Detention running', 'badge-red'], 'due' => ['Free time ending', 'badge-amber'], 'no_rule' => ['No rate card', 'badge-grey'], 'ok' => ['Within free time', 'badge-green']];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Detention alerts</h1>
            <p>Vehicles that have reached Kalitala and are not yet unloaded. Act before the free days run out.</p>
        </div>
        <a href="{{ route('detention.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Detention</a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3"><div class="stat-card tone-red"><div class="stat-label">Detention running</div><div class="stat-value num">{{ $counts['over'] ?? 0 }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-amber"><div class="stat-label">Free time ending</div><div class="stat-value num">{{ $counts['due'] ?? 0 }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-grey"><div class="stat-label">No rate card</div><div class="stat-value num">{{ $counts['no_rule'] ?? 0 }}</div></div></div>
        <div class="col-6 col-lg-3"><div class="stat-card tone-blue"><div class="stat-label">Billable so far</div><div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($exposure) }}</div></div></div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="window">Warn when free days left is</label>
                    <select id="window" name="window" class="form-select" data-autosubmit>
                        @foreach ([0 => 'none (last day only)', 1 => '1 day or less', 2 => '2 days or less', 3 => '3 days or less'] as $value => $label)
                            <option value="{{ $value }}" @selected($window === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="show">Show</label>
                    <select id="show" name="show" class="form-select" data-autosubmit>
                        <option value="">Needs attention</option>
                        <option value="all" @selected(request('show') === 'all')>Every running vehicle</option>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Vehicle</th>
                        <th>Job / customer</th>
                        <th class="d-none d-lg-table-cell">Transporter</th>
                        <th class="d-none d-md-table-cell">Clock started</th>
                        <th class="text-center">Day</th>
                        <th class="text-center">Free days</th>
                        <th>Status</th>
                        <th class="text-end">Billable so far</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php [$label, $badge] = $stateLabel[$row['state']]; @endphp
                        <tr>
                            <td class="num fw-650"><a href="{{ route('jobs.show', $row['vehicle']->job) }}" class="table-link">{{ $row['vehicle']->displayVehicleNo() }}</a></td>
                            <td>
                                <span class="num">{{ $row['vehicle']->job->job_no }}</span>
                                <div class="text-muted-2" style="font-size: .76rem;">{{ $row['vehicle']->job->customer?->name }}</div>
                            </td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">{{ $row['vehicle']->transporter?->name ?? '—' }}</td>
                            <td class="d-none d-md-table-cell num">@shortdate($row['start'])</td>
                            <td class="text-center num">{{ $row['days'] }}</td>
                            <td class="text-center num">{{ $row['has_rule'] ? $row['free_days'] : '—' }}</td>
                            <td>
                                <span class="badge-soft {{ $badge }}">{{ $label }}</span>
                                @if ($row['has_rule'] && $row['days_left'] >= 0)
                                    <div class="text-muted-2" style="font-size: .72rem;">{{ $row['days_left'] }} free {{ \Illuminate\Support\Str::plural('day', $row['days_left']) }} left</div>
                                @elseif ($row['has_rule'])
                                    <div class="text-muted-2" style="font-size: .72rem;">{{ abs($row['days_left']) }} {{ \Illuminate\Support\Str::plural('day', abs($row['days_left'])) }} over</div>
                                @endif
                            </td>
                            <td class="text-end num fw-650">₹ @money($row['billable_so_far'])</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted-2 py-5"><i class="bi bi-check-circle d-block mb-2" style="font-size: 1.6rem;"></i>No vehicle is near the end of its free time.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
