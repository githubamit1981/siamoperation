@extends('layouts.print')

@section('title', $label . ' ' . $job->job_no)

@section('document')
    @php $draft = true; @endphp
    @include('job-documents._head')
    @include('job-documents._parties')
    @include('job-documents._special')

    <table>
        <tr><th style="width: 22%;">Master AWB no</th><td class="num">{{ $job->mawb_no ?: '________' }}</td><th style="width: 22%;">House AWB no</th><td class="num">{{ $job->hbl_awb_cn_no ?: '________ (to be allotted)' }}</td></tr>
        <tr><th>Airport of departure</th><td>{{ $job->portOfLoading?->name ?? '-' }}</td><th>Airport of destination</th><td>{{ $job->portOfDischarge?->name ?? '-' }}</td></tr>
        <tr><th>Flight / date</th><td>{{ $units->first()?->unit_ref ?: ($job->carrier_name ?: '________') }} {{ $job->etd ? '/ ' . $job->etd->format('d M Y') : '' }}</td><th>Handling information</th><td>{{ $job->remarks ?: '-' }}</td></tr>
    </table>

    @php $cw = \App\Support\ChargeableWeight::for($job); @endphp
    <table>
        <thead><tr><th class="r">Pieces</th><th class="r">Gross weight ({{ $job->weight_type }})</th><th class="r">Chargeable weight</th><th>Nature and quantity of goods (including dimensions or volume)</th></tr></thead>
        <tbody>
            @forelse ($units as $unit)
                <tr><td class="r num">{{ $unit->no_of_packages ?? '-' }}</td><td class="r num">{{ $unit->weight ? rtrim(rtrim(number_format((float) $unit->weight, 3), '0'), '.') : '-' }}</td><td class="r num">{{ $unit->vehicle_size ?: '-' }}</td><td>{{ $unit->vehicle_no }}: {{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td></tr>
            @empty
                <tr><td class="r num">{{ $job->no_of_packages ?? '-' }}</td><td class="r num">{{ $job->gross_weight ?: '-' }}</td><td class="r num">{{ $cw ? rtrim(rtrim(number_format($cw['chargeable_kg'], 1), '0'), '.') . ' kg' : '-' }}</td><td>{{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td></tr>
            @endforelse
        </tbody>
        <tfoot><tr><td class="r num">{{ $units->sum('no_of_packages') ?: ($job->no_of_packages ?? '-') }}</td><td class="r num">{{ $units->sum('weight') ?: ($job->gross_weight ?: '-') }}</td><td class="r num">{{ $cw ? rtrim(rtrim(number_format($cw['chargeable_kg'], 1), '0'), '.') . ' kg' : '-' }}</td><td>Total (chargeable = greater of gross and volumetric weight)</td></tr></tfoot>
    </table>

    <table>
        <tr><th style="width: 22%;">Charges</th><td>{{ $terms }}</td><th style="width: 22%;">Declared value for carriage</th><td>{{ $job->invoice_value ? ($job->currency?->code . ' ' . \App\Support\Format::money($job->invoice_value)) : 'NVD' }}</td></tr>
    </table>

    <div class="note">Draft prepared by {{ $entity?->name }} from job {{ $job->job_no }} for the shipper's and airline's approval. The airway bill issued by the airline or its agent is the legal document.</div>
@endsection
