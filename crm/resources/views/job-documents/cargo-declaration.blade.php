@extends('layouts.print')

@section('title', $label . ' ' . $job->job_no)

@section('document')
    @include('job-documents._head')
    @include('job-documents._parties')
    @include('job-documents._special')

    <table>
        <tr><th style="width: 22%;">Description of goods</th><td colspan="3">{{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td></tr>
        <tr><th>Packages</th><td>{{ $job->no_of_packages ?? '-' }} {{ $job->packing_type }}</td><th style="width: 22%;">Gross weight</th><td>{{ $job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') . ' ' . $job->weight_type : '-' }}</td></tr>
        <tr><th>Invoice value</th><td>{{ $job->invoice_value ? ($job->currency?->code . ' ' . \App\Support\Format::money($job->invoice_value)) : '-' }}</td><th>{{ $job->shipment_type === 'import' ? 'Bill of Entry' : 'Shipping Bill' }}</th><td>{{ $job->shipment_type === 'import' ? ($job->be_no ?: '-') : ($job->sb_no ?: '-') }}</td></tr>
        <tr><th>Dangerous goods</th><td>No</td><th>Restricted / controlled item</th><td>{{ $job->fumigation_required || $job->phyto_required ? 'Certificates required: ' . collect([$job->fumigation_required ? 'fumigation' : null, $job->phyto_required ? 'phytosanitary' : null, $job->coo_required ? 'certificate of origin' : null])->filter()->implode(', ') : 'No' }}</td></tr>
    </table>

    <div class="terms">
        <h3>Declaration</h3>
        We, the undersigned, declare that the particulars given above are true and complete to the best of our knowledge, that the cargo has been accurately described, weighed and packed,
        that it contains no dangerous, prohibited or restricted goods other than as stated, and that we accept responsibility for the consequences of any inaccuracy.
    </div>

    <div class="sign"><div style="font-size: 10px; color: var(--muted); max-width: 90mm;">Place and date: {{ $entity?->city ?: '__________' }}, {{ now()->format('d M Y') }}</div>
        <div><div class="for" style="margin-bottom: 26px;">For {{ $job->customer?->name }} / {{ $entity?->name }}</div><div class="line">Declarant's signature and stamp</div></div></div>
@endsection
