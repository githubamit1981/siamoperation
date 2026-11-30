@extends('layouts.print')

@section('title', $label . ' ' . $job->job_no)

@section('document')
    @include('job-documents._head')
    @include('job-documents._parties')
    @include('job-documents._special')

    @php $unitNoun = ucfirst(\App\Support\UnitLabels::for($job->operation_type)['noun']); @endphp
    <table>
        <thead>
            <tr><th class="c" style="width: 26px;">#</th><th>{{ $unitNoun }}</th><th>Type / size</th><th>Seal</th><th class="r">Packages</th><th class="r">Gross weight ({{ $job->weight_type }})</th></tr>
        </thead>
        <tbody>
            @forelse ($units as $i => $unit)
                <tr>
                    <td class="c">{{ $i + 1 }}</td><td class="num">{{ $unit->vehicle_no }}</td><td>{{ $unit->vehicle_size ?: '-' }}</td><td>{{ $unit->seal_no ?: '-' }}</td>
                    <td class="r num">{{ $unit->no_of_packages ?? '-' }}</td><td class="r num">{{ $unit->weight ? rtrim(rtrim(number_format((float) $unit->weight, 3), '0'), '.') : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c">No {{ \App\Support\UnitLabels::for($job->operation_type)['plural'] }} recorded yet.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr><td colspan="4" class="r">Total</td>
                <td class="r num">{{ $units->sum('no_of_packages') ?: ($job->no_of_packages ?? '-') }}</td>
                <td class="r num">{{ $units->sum('weight') ? rtrim(rtrim(number_format((float) $units->sum('weight'), 3), '0'), '.') : ($job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') : '-') }}</td></tr>
        </tfoot>
    </table>

    <table>
        <tr><th style="width: 20%;">Description of goods</th><td colspan="3">{{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td></tr>
        <tr><th>Packing</th><td>{{ $job->packing_type ?: '-' }}</td><th style="width: 20%;">Net weight</th><td>{{ $job->net_weight ? rtrim(rtrim(number_format((float) $job->net_weight, 3), '0'), '.') . ' ' . $job->weight_type : '-' }}</td></tr>
        <tr><th>Volume</th><td>{{ $job->volume ?: '-' }}</td><th>Marks and numbers</th><td>{{ $job->customer_order_no ?: $job->job_no }}</td></tr>
    </table>

    <div class="sign"><div style="font-size: 10px; color: var(--muted); max-width: 90mm;">Prepared from job {{ $job->job_no }}. Please check every figure against the commercial invoice.</div>
        <div><div class="for" style="margin-bottom: 26px;">For {{ $entity?->name }}</div><div class="line">Authorised signatory</div></div></div>
@endsection
