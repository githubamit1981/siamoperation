@extends('layouts.portal')

@section('title', 'Reports')

@section('content')
    <div class="page-head"><div><h1>Reports</h1><p>Each report can be filtered and downloaded to Excel.</p></div></div>

    <div class="row g-3">
        @foreach ([
            ['portal.reports.status', 'Daily status', 'Where every truck, container and wagon on the move is, what comes next, and what is running late.', 'geo-alt'],
            ['portal.reports.shipments', 'Shipment register', 'Every shipment in a period: route, units, weight, stage and delivery date.', 'list-check'],
            ['portal.reports.lrs', 'LR register', 'Every LR issued on your shipments, with your order, trip, SO/STO and delivery numbers for matching.', 'file-earmark-text'],
            ['portal.reports.performance', 'Delivery performance', 'Promised against actual delivery for each unit, with the on-time rate and average transit days.', 'speedometer2'],
            ['portal.reports.account', 'Account summary', 'Billed, paid and outstanding by month, and how old the outstanding amount is.', 'wallet2'],
        ] as [$route, $title, $text, $icon])
            <div class="col-md-6">
                <a href="{{ route($route) }}" class="card h-100 text-reset text-decoration-none">
                    <div class="card-body d-flex gap-3">
                        <i class="bi bi-{{ $icon }} fs-3 text-primary"></i>
                        <div><h2 class="h6 mb-1">{{ $title }}</h2><p class="text-muted-2 mb-0" style="font-size:.86rem;">{{ $text }}</p></div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
@endsection
