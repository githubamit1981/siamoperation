@extends('layouts.app')

@section('title', 'Quotations')

@php $direction = request('direction', 'sale'); @endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Quotations</h1>
            <p>
                {{ $direction === 'purchase' ? 'Rate enquiries sent to transporters.' : 'Rates quoted to customers.' }}
                An approved quotation converts straight into a job.
            </p>
        </div>
        @can('quotations.create')
            <a href="{{ route('quotations.create', ['direction' => $direction]) }}" class="btn btn-accent">
                <i class="bi bi-plus-lg me-1"></i> New quotation
            </a>
        @endcan
    </div>

    <ul class="nav nav-tabs mb-3">
        @foreach (['sale' => 'To customers', 'purchase' => 'To transporters', 'all' => 'All'] as $value => $label)
            <li class="nav-item">
                <a class="nav-link {{ $direction === $value ? 'active' : '' }}"
                   href="{{ route('quotations.index', ['direction' => $value]) }}">{{ $label }}</a>
            </li>
        @endforeach
    </ul>

    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-blue">
                <div class="stat-label">Open</div>
                <div class="stat-value num">{{ number_format($stats['open']) }}</div>
                <div class="stat-meta">Draft or sent</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-green">
                <div class="stat-label">Won</div>
                <div class="stat-value num">{{ number_format($stats['won']) }}</div>
                <div class="stat-meta">₹ {{ \App\Support\Format::compactMoney($stats['value']) }} value</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-red">
                <div class="stat-label">Lost</div>
                <div class="stat-value num">{{ number_format($stats['lost']) }}</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card tone-amber">
                <div class="stat-label">Win rate</div>
                <div class="stat-value num">{{ $stats['winRate'] !== null ? $stats['winRate'] . '%' : '—' }}</div>
                <div class="stat-meta">Of decided quotations</div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <input type="hidden" name="direction" value="{{ $direction }}">
                <div class="col-12 col-md-4">
                    <label class="form-label" for="q">Search</label>
                    <input id="q" type="search" name="q" value="{{ request('q') }}" class="form-control"
                           placeholder="Quotation no or customer">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach (\App\Models\Quotation::STATUSES as $value => $label)
                            <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="customer_id">Customer</label>
                    <select id="customer_id" name="customer_id" class="form-select" data-autosubmit>
                        <option value="">All</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Filter</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Quotation</th>
                        <th>{{ $direction === 'purchase' ? 'Transporter' : 'Customer' }}</th>
                        <th class="d-none d-lg-table-cell">Lane</th>
                        <th class="d-none d-md-table-cell">Valid until</th>
                        <th class="text-end">Value</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($quotations as $quotation)
                        <tr>
                            <td>
                                <a href="{{ route('quotations.show', $quotation) }}" class="table-link num">{{ $quotation->quotation_no }}</a>
                                <div class="text-muted-2" style="font-size: .74rem;">
                                    @shortdate($quotation->quotation_date)
                                    @if ($quotation->version > 1) &middot; v{{ $quotation->version }} @endif
                                </div>
                            </td>
                            <td>{{ $quotation->customer?->name ?? $quotation->vendor?->name ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell text-muted-2" style="font-size: .8rem;">
                                {{ $quotation->tradeLane?->name ?? ucfirst($quotation->operation_type) }}
                            </td>
                            <td class="d-none d-md-table-cell num">
                                @shortdate($quotation->valid_until)
                                @if ($quotation->isExpired())
                                    <div><span class="badge-soft badge-amber">Past validity</span></div>
                                @endif
                            </td>
                            <td class="text-end num fw-650">
                                {{ $quotation->currency?->code }} @money($quotation->grand_total)
                            </td>
                            <td>
                                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($quotation->status) }}">
                                    {{ $quotation->statusLabel() }}
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="dropdown">
                                    <button class="icon-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots-vertical"></i>
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end">
                                        <a class="dropdown-item" href="{{ route('quotations.show', $quotation) }}">
                                            <i class="bi bi-eye me-2"></i> Open
                                        </a>
                                        <a class="dropdown-item" href="{{ route('quotations.print', $quotation) }}" target="_blank">
                                            <i class="bi bi-printer me-2"></i> Print
                                        </a>
                                        @can('jobs.create')
                                            @if ($quotation->canConvertToJob())
                                                <a class="dropdown-item" href="{{ route('quotations.convert.form', $quotation) }}">
                                                    <i class="bi bi-arrow-right-circle me-2"></i> Convert to job
                                                </a>
                                            @endif
                                        @endcan
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-file-earmark-text"></i>
                                    <p>No quotations match these filters.</p>
                                    @can('quotations.create')
                                        <a href="{{ route('quotations.create', ['direction' => $direction]) }}" class="btn btn-sm btn-primary">
                                            Create one
                                        </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($quotations->total() > 0)
            <div class="card-body pt-3">{{ $quotations->links() }}</div>
        @endif
    </div>
@endsection
