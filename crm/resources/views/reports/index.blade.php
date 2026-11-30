@extends('layouts.app')

@section('title', 'Reports')

@section('content')
    <div class="page-head">
        <div>
            <h1>Reports</h1>
            <p>Registers and operational reports, filterable on screen and exportable.</p>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach ($available as $report)
            <div class="col-md-6 col-xl-3">
                <a href="{{ route($report['route'] ?? 'reports.' . $report['key']) }}" class="card h-100 d-block text-reset">
                    <div class="card-body">
                        <i class="bi bi-{{ $report['icon'] }} mb-2 d-block" style="font-size: 1.5rem; color: var(--siam-red);"></i>
                        <div class="fw-650 mb-1">{{ $report['name'] }}</div>
                        <div class="text-muted-2" style="font-size: .8rem;">{{ $report['description'] }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Scheduled for the reporting phase</h2>
            <span class="badge-soft badge-amber">Phase 5</span>
        </div>
        <div class="card-body">
            <ul class="mb-0" style="padding-left: 1.1rem; line-height: 2;">
                @foreach ($planned as $item)
                    <li class="text-muted-2">{{ $item }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endsection
