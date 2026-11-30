@extends('layouts.app')

@section('title', 'Milestone TAT & delays')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Milestone turnaround &amp; delays</h1>
            <p>How long each leg of the chain actually takes, and which steps run late most often.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Reports
            </a>
        </div>
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-6 col-md-3"><label class="form-label" for="from">Completed from (month)</label><input id="from" type="month" name="from" value="{{ $from }}" class="form-control"></div>
                <div class="col-6 col-md-3"><label class="form-label" for="to">to (month)</label><input id="to" type="month" name="to" value="{{ $to }}" class="form-control"></div>
                <div class="col-6 col-md-2 d-grid"><button class="btn btn-primary">Show</button></div>
                <div class="col-12 text-muted-2" style="font-size:.78rem;">
                    @if ($builtAt)
                        Figures as of {{ \App\Support\Format::dt(\Illuminate\Support\Carbon::parse($builtAt), 'd M Y, H:i') }}; they are brought up to date each night.
                    @else
                        The figures are prepared each night and have not been prepared yet. An administrator can prepare them now with <code>php artisan siam:build-milestone-stats</code>.
                    @endif
                </div>
            </form>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header">
                    <h2>Turnaround per leg</h2>
                    <span class="text-muted-2" style="font-size: .76rem;">Days between consecutive milestones</span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Leg</th>
                                <th class="text-center">Vehicles</th>
                                <th class="text-end">Average</th>
                                <th class="text-end d-none d-md-table-cell">Fastest</th>
                                <th class="text-end d-none d-md-table-cell">Slowest</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr>
                                    <td style="font-size: .84rem;">{{ $row['leg'] }}</td>
                                    <td class="text-center num">{{ $row['samples'] }}</td>
                                    <td class="text-end num fw-650">{{ $row['average'] }}d</td>
                                    <td class="text-end num d-none d-md-table-cell text-success">{{ $row['fastest'] }}d</td>
                                    <td class="text-end num d-none d-md-table-cell {{ $row['slowest'] > $row['average'] * 2 ? 'text-danger' : '' }}">
                                        {{ $row['slowest'] }}d
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <div class="empty-state">
                                            <i class="bi bi-stopwatch"></i>
                                            <p>Not enough completed milestones to measure turnaround yet.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header">
                    <h2>Delay against plan</h2>
                    <span class="text-muted-2" style="font-size: .76rem;">How often each step runs late</span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Milestone</th>
                                <th class="text-center">Late</th>
                                <th class="text-end">Avg delay</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($delays as $delay)
                                <tr>
                                    <td style="font-size: .84rem;">
                                        {{ $delay['name'] }}
                                        <div class="text-muted-2" style="font-size: .72rem;">
                                            {{ $delay['late'] }} of {{ $delay['total'] }}
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge-soft badge-{{ $delay['late_percent'] >= 50 ? 'red' : ($delay['late_percent'] > 0 ? 'amber' : 'green') }}">
                                            {{ $delay['late_percent'] }}%
                                        </span>
                                    </td>
                                    <td class="text-end num fw-650">
                                        {{ $delay['avg_delay'] > 0 ? $delay['avg_delay'] . 'd' : '—' }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3">
                                        <div class="empty-state">
                                            <i class="bi bi-calendar-check"></i>
                                            <p>No planned dates to measure against.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
