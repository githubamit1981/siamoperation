@extends('layouts.print')

@section('title', $label . ' ' . $job->job_no)

@section('document')
    @php $draft = true; @endphp
    @include('job-documents._head')
    @include('job-documents._parties')
    @include('job-documents._special')

    <table>
        @if ($job->master)<tr><th style="width: 22%;">Master bill of lading no</th><td class="num" colspan="3">{{ $job->master->master_no }} (this is a house bill under the carrier's master)</td></tr>@endif
        <tr><th style="width: 22%;">Bill of lading no</th><td class="num">{{ $job->hbl_awb_cn_no ?: '________ (to be allotted)' }}</td><th style="width: 22%;">Booking no</th><td>{{ $job->booking_no ?: '________' }}</td></tr>
        <tr><th>Place of receipt</th><td>{{ $job->loadingPoint?->name ?? '-' }}</td><th>Place of delivery</th><td>{{ $job->deliveryPoint?->name ?? '-' }}</td></tr>
        <tr><th>Notify party</th><td colspan="3">{{ $job->consignee?->name ?? 'Same as consignee' }}</td></tr>
        <tr><th>Freight</th><td>{{ \App\Models\Job::FREIGHT_TERMS[$job->freight_terms] ?? '________' }}</td><th>Load</th><td>{{ $job->load_type ? strtoupper($job->load_type) : '________' }}</td></tr>
    </table>

    <table>
        <thead><tr><th>Container no / seal no</th><th>Number and kind of packages; description of goods</th><th class="r">Gross weight ({{ $job->weight_type }})</th><th class="r">Measurement</th></tr></thead>
        <tbody>
            @forelse ($units as $unit)
                <tr>
                    <td class="num">{{ $unit->vehicle_no }} / {{ $unit->seal_no ?: 'no seal' }}<br><span style="color: var(--muted);">{{ $unit->vehicle_size }}</span></td>
                    <td>{{ $unit->no_of_packages ? $unit->no_of_packages . ' ' . $job->packing_type . ': ' : '' }}{{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td>
                    <td class="r num">{{ $unit->weight ? rtrim(rtrim(number_format((float) $unit->weight, 3), '0'), '.') : '-' }}</td><td class="r num">-</td>
                </tr>
            @empty
                <tr><td class="num">{{ $job->container_no ?: '-' }}</td><td>{{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td><td class="r num">{{ $job->gross_weight ?: '-' }}</td><td class="r num">{{ $job->volume ?: '-' }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <table>
        <tr><th style="width: 22%;">Freight</th><td>{{ $terms }}</td><th style="width: 22%;">Number of originals</th><td>Three (3)</td></tr>
        <tr><th>Shipped on board</th><td colspan="3">{{ $job->etd ? $job->etd->format('d M Y') : '________' }} &middot; {{ $job->vessel_name ?: '________' }} {{ $job->voyage_no }}</td></tr>
    </table>

    <div class="note">Draft prepared by {{ $entity?->name }} from job {{ $job->job_no }} for the shipper's and carrier's approval. The bill of lading issued by the carrier is the legal document.</div>
@endsection
