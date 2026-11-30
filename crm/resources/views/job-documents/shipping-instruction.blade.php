@extends('layouts.print')

@section('title', $label . ' ' . $job->job_no)

@section('document')
    @include('job-documents._head')

    <table style="margin-top: 12px;">
        <tr><th style="width: 22%;">To (carrier / line)</th><td>{{ $job->carrier_name ?: ($job->coloader?->name ?? '________________') }}</td>
            <th style="width: 18%;">Our reference</th><td class="num">{{ $job->job_no }}</td></tr>
        <tr><th>Booking number</th><td>{{ $units->first()?->unit_ref ?: '________________' }}</td><th>Agent</th><td>{{ $job->agent?->name ?: '-' }}</td></tr>
    </table>

    @include('job-documents._parties')
    @include('job-documents._special')

    <table>
        <tr><th style="width: 22%;">Notify party</th><td colspan="3">{{ $job->consignee?->name ?? 'Same as consignee' }}</td></tr>
        <tr><th>Description of goods</th><td colspan="3">{{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td></tr>
        <tr><th>Packages / packing</th><td>{{ $job->no_of_packages ?? '-' }} {{ $job->packing_type }}</td><th style="width: 22%;">Gross weight</th><td>{{ $job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') . ' ' . $job->weight_type : '-' }}</td></tr>
        <tr><th>Volume</th><td>{{ $job->volume ?: '-' }}</td><th>Freight</th><td>{{ $terms }}</td></tr>
        <tr><th>Documents required</th><td colspan="3">{{ $job->operation_type === 'air' ? 'Airway bill: one original, three copies' : 'Bill of lading: three originals, three copies' }}</td></tr>
    </table>

    @if ($units->isNotEmpty())
        <table>
            <thead><tr><th class="c" style="width: 26px;">#</th><th>{{ ucfirst(\App\Support\UnitLabels::for($job->operation_type)['noun']) }}</th><th>Type / size</th><th>Seal</th><th class="r">Weight ({{ $job->weight_type }})</th></tr></thead>
            <tbody>@foreach ($units as $i => $unit)<tr><td class="c">{{ $i + 1 }}</td><td class="num">{{ $unit->vehicle_no }}</td><td>{{ $unit->vehicle_size ?: '-' }}</td><td>{{ $unit->seal_no ?: '-' }}</td><td class="r num">{{ $unit->weight ? rtrim(rtrim(number_format((float) $unit->weight, 3), '0'), '.') : '-' }}</td></tr>@endforeach</tbody>
        </table>
    @endif

    @if ($job->remarks)<div class="note"><strong>Special instructions:</strong> {{ $job->remarks }}</div>@endif

    <div class="sign"><div style="font-size: 10px; color: var(--muted); max-width: 90mm;">Please confirm receipt and send the draft {{ $job->operation_type === 'air' ? 'airway bill' : 'bill of lading' }} for approval before it is issued.</div>
        <div><div class="for" style="margin-bottom: 26px;">For {{ $entity?->name }}</div><div class="line">Authorised signatory</div></div></div>
@endsection
