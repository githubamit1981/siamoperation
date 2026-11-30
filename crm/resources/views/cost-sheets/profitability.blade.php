@extends('layouts.app')

@section('title', 'Profitability')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Profitability</h1>
            <p>Revenue, cost and margin rolled up from the approved cost sheets.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('cost-sheets.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Cost sheets
            </a>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3 no-print">
        @foreach (['customer' => 'By customer', 'lane' => 'By lane', 'mode' => 'By mode', 'month' => 'By month', 'transporter' => 'By transporter', 'entity' => 'By company'] as $value => $label)
            <li class="nav-item">
                <a class="nav-link {{ $dimension === $value ? 'active' : '' }}"
                   href="{{ route('cost-sheets.profitability', ['by' => $value]) }}">{{ $label }}</a>
            </li>
        @endforeach
    </ul>

    @php
        $totalRevenue = $rows->sum('revenue');
        $totalCost = $rows->sum('cost');
        $totalMargin = $rows->sum('margin');
        $maxRevenue = (float) $rows->max('revenue') ?: 1;   // cast first: the string "0.0000" is truthy
    @endphp

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ ucfirst($dimension) }}</th>
                        <th class="text-center">Jobs</th>
                        <th class="text-end">Revenue</th>
                        <th class="text-end">Cost</th>
                        <th class="text-end">Margin</th>
                        <th class="text-end">Margin %</th>
                        <th class="d-none d-lg-table-cell" style="min-width: 140px;">Share</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $margin = (float) $row->margin;
                            $revenue = (float) $row->revenue;
                            $pct = $revenue > 0 ? $margin / $revenue * 100 : 0;
                        @endphp
                        <tr>
                            <td class="fw-650">{{ $row->label ?? 'Unassigned' }}</td>
                            <td class="text-center num">{{ $row->jobs_count }}</td>
                            <td class="text-end num">₹ @money($revenue)</td>
                            <td class="text-end num">₹ @money($row->cost)</td>
                            <td class="text-end num fw-650 {{ $margin < 0 ? 'text-danger' : 'text-success' }}">
                                ₹ @money($margin)
                            </td>
                            <td class="text-end num {{ $pct < 0 ? 'text-danger' : '' }}">{{ number_format($pct, 1) }}%</td>
                            <td class="d-none d-lg-table-cell">
                                <div class="progress progress-slim">
                                    <div class="progress-bar" style="width: {{ (int) round($revenue / $maxRevenue * 100) }}%"></div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-graph-up"></i>
                                    <p>No cost sheets to roll up yet.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($rows->isNotEmpty())
                    <tfoot>
                        <tr style="background: var(--surface-2);">
                            <td class="fw-650">Total</td>
                            <td class="text-center num fw-650">{{ $rows->sum('jobs_count') }}</td>
                            <td class="text-end num fw-650">₹ @money($totalRevenue)</td>
                            <td class="text-end num fw-650">₹ @money($totalCost)</td>
                            <td class="text-end num fw-650 {{ $totalMargin < 0 ? 'text-danger' : 'text-success' }}">
                                ₹ @money($totalMargin)
                            </td>
                            <td class="text-end num fw-650">
                                {{ $totalRevenue > 0 ? number_format($totalMargin / $totalRevenue * 100, 1) : '0.0' }}%
                            </td>
                            <td class="d-none d-lg-table-cell"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
