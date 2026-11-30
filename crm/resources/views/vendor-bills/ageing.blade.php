@extends('layouts.app')

@section('title', 'Payables ageing')

@section('content')
    <div class="page-head no-print">
        <div>
            <h1>Payables ageing</h1>
            <p>What is owed to each vendor, by how far past the due date it is.</p>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-secondary" onclick="window.print()" type="button">
                <i class="bi bi-printer me-1"></i> Print
            </button>
            <a href="{{ route('vendor-bills.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> Vendor bills
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach ($buckets as $label => $amount)
            <div class="col-6 col-lg">
                <div class="stat-card tone-{{ match ($label) {
                    'Not due' => 'blue', '0-30' => 'green', '31-60' => 'amber', default => 'red',
                } }}">
                    <div class="stat-label">{{ $label }}{{ $label === 'Not due' ? '' : ' days' }}</div>
                    <div class="stat-value num">₹ {{ \App\Support\Format::compactMoney($amount) }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="card mb-3 no-print">
        <div class="card-body py-3">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label class="form-label" for="vendor_id">Vendor</label>
                    <select id="vendor_id" name="vendor_id" class="form-select" data-autosubmit>
                        <option value="">All vendors</option>
                        @foreach ($vendors as $vendor)
                            <option value="{{ $vendor->id }}" @selected(request('vendor_id') == $vendor->id)>{{ $vendor->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-grid">
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i> Apply</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Vendor</th>
                        <th class="text-end">Not due</th>
                        <th class="text-end">0-30</th>
                        <th class="text-end">31-60</th>
                        <th class="text-end">61-90</th>
                        <th class="text-end">90+</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($byVendor as $name => $row)
                        <tr>
                            <td class="fw-650">{{ $name }}</td>
                            <td class="text-end num">@money($row['Not due'])</td>
                            <td class="text-end num">@money($row['0-30'])</td>
                            <td class="text-end num">@money($row['31-60'])</td>
                            <td class="text-end num {{ $row['61-90'] > 0 ? 'text-warning' : '' }}">@money($row['61-90'])</td>
                            <td class="text-end num {{ $row['90+'] > 0 ? 'text-danger fw-650' : '' }}">@money($row['90+'])</td>
                            <td class="text-end num fw-650">@money($row['Total'])</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="bi bi-check-circle"></i>
                                    <p>Nothing owed to vendors.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if (! empty($byVendor))
                    <tfoot>
                        <tr style="background: var(--surface-2);">
                            <td class="fw-650">Total</td>
                            @foreach (['Not due', '0-30', '31-60', '61-90', '90+'] as $bucket)
                                <td class="text-end num fw-650">@money($buckets[$bucket])</td>
                            @endforeach
                            <td class="text-end num fw-650">@money(array_sum($buckets))</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>
@endsection
