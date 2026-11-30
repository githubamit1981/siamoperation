@extends('layouts.portal')

@section('title', 'LR register')

@section('content')
    <div class="page-head"><div><h1>LR register</h1><p>Every consignment note (LR) issued on your shipments between the two dates, with your own references for matching.</p></div><a href="{{ route('portal.reports') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i> Reports</a></div>

    @include('portal.customer.reports._period', ['route' => 'portal.reports.lrs'])

    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>LR</th><th>Vehicle</th><th class="d-none d-md-table-cell">Route</th><th class="d-none d-lg-table-cell">Consignee</th><th class="text-end">Weight</th><th class="d-none d-md-table-cell">Your references</th><th></th></tr></thead>
                <tbody>
                    @forelse ($rows as $r)
                        <tr>
                            <td><span class="num fw-650">{{ $r['lr_no'] }}</span><div class="text-muted-2" style="font-size:.74rem;">@shortdate($r['lr_date']) &middot; <a href="{{ route('portal.job', $r['lr']->job_id) }}">{{ $r['job_no'] }}</a></div></td>
                            <td class="num">{{ $r['vehicle_no'] ?? '—' }}</td>
                            <td class="d-none d-md-table-cell" style="font-size:.84rem;">{{ $r['from_place'] ?? '—' }} → {{ $r['to_place'] ?? '—' }}</td>
                            <td class="d-none d-lg-table-cell" style="font-size:.84rem;">{{ $r['consignee_name'] ?? '—' }}</td>
                            <td class="text-end num">{{ $r['charged_weight'] ?? $r['actual_weight'] ? rtrim(rtrim(number_format((float) ($r['charged_weight'] ?? $r['actual_weight']), 3), '0'), '.') . ' ' . ($r['weight_unit'] ?? '') : '—' }}</td>
                            <td class="d-none d-md-table-cell" style="font-size:.76rem;">
                                @foreach (['order_no' => 'Order', 'trip_no' => 'Trip', 'so_sto_no' => 'SO/STO', 'delivery_number' => 'Delivery', 'billing_document_no' => 'Billing doc'] as $field => $label)
                                    @if ($r[$field])<span class="text-muted-2">{{ $label }}</span> {{ $r[$field] }}<br>@endif
                                @endforeach
                            </td>
                            <td class="text-end"><a data-download href="{{ route('portal.lr.pdf', $r['lr']->id) }}" class="btn btn-sm btn-outline-secondary" aria-label="Download LR {{ $r['lr_no'] }}"><i class="bi bi-file-earmark-pdf"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted-2 py-5">No LRs in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
