@extends('layouts.print')

@section('title', $label . ' ' . $job->job_no)

@section('document')
    @include('job-documents._head')

    <table style="margin-top: 12px;">
        <tr><th style="width: 22%;">To</th><td>{{ $job->cfs_name ?: 'The terminal / CFS operator' }}</td><th style="width: 18%;">Delivery order no</th><td class="num">{{ $job->do_no ?: '________' }}</td></tr>
        <tr><th>Date</th><td>{{ $job->do_date ? $job->do_date->format('d M Y') : now()->format('d M Y') }}</td><th>Job</th><td class="num">{{ $job->job_no }}</td></tr>
    </table>

    @include('job-documents._parties')
    @include('job-documents._special')

    <table>
        <tr><th style="width: 22%;">Bill of Entry</th><td>{{ $job->be_no ?: '-' }}{{ $job->be_date ? ' dated ' . $job->be_date->format('d M Y') : '' }}</td><th style="width: 18%;">IGM</th><td>{{ $job->igm_no ?: '-' }}{{ $job->igm_date ? ' dated ' . $job->igm_date->format('d M Y') : '' }}</td></tr>
        <tr><th>Out of charge</th><td>{{ $job->out_of_charge_on ? $job->out_of_charge_on->format('d M Y') : 'Awaited' }}</td><th>Duty paid</th><td>{{ $job->duty_paid_on ? $job->duty_paid_on->format('d M Y') : 'Awaited' }}</td></tr>
        <tr><th>Description of goods</th><td colspan="3">{{ $job->item_details ?: ($job->cargo?->name ?? '-') }}</td></tr>
    </table>

    @if ($units->isNotEmpty())
        <table>
            <thead><tr><th class="c" style="width: 26px;">#</th><th>{{ ucfirst(\App\Support\UnitLabels::for($job->operation_type)['noun']) }}</th><th>Type / size</th><th>Seal</th><th class="r">Packages</th></tr></thead>
            <tbody>@foreach ($units as $i => $unit)<tr><td class="c">{{ $i + 1 }}</td><td class="num">{{ $unit->vehicle_no }}</td><td>{{ $unit->vehicle_size ?: '-' }}</td><td>{{ $unit->seal_no ?: '-' }}</td><td class="r num">{{ $unit->no_of_packages ?? '-' }}</td></tr>@endforeach</tbody>
        </table>
    @endif

    <div class="terms"><h3>Instruction</h3>Please release the cargo described above to <strong>{{ $job->consignee?->name ?? $job->customer?->name }}</strong> or their authorised representative, against this delivery order and the customs out-of-charge, subject to your storage and handling dues being cleared.</div>

    <div class="sign"><div style="font-size: 10px; color: var(--muted); max-width: 90mm;">Valid for the cargo and consignee named above only.</div>
        <div><div class="for" style="margin-bottom: 26px;">For {{ $entity?->name }}</div><div class="line">Authorised signatory</div></div></div>
@endsection
