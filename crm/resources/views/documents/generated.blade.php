@extends('layouts.print')

@section('title', $title . ' ' . $job->job_no)

@section('document')
    @php
        $isManifest = $kind === 'cargo-manifest';
        $blank = '<span style="color:#94a3b8;">not entered</span>';
        $from = $job->loadingPoint?->name ?? $job->portOfLoading?->name;
        $to = $job->deliveryPoint?->name ?? $job->portOfDischarge?->name;
        $unit = $job->weight_type ?: 'MTS';
    @endphp

    <div class="doc-head">
        <div>
            <img src="{{ ! empty($pdf) ? public_path('images/logo.png') : asset('images/logo.png') }}" alt="{{ $entity?->name }}">
            <div class="entity-name">{{ $entity?->name }}</div>
            <div class="entity-meta">
                {{ $entity?->address }}@if ($entity?->city), {{ $entity->city }}@endif
                @if ($entity?->pincode) &ndash; {{ $entity->pincode }}@endif
            </div>
        </div>
        <div class="doc-title">
            <h1>{{ $title }}</h1>
            <div class="num">{{ $job->job_no }}</div>
            <div class="meta">
                Date: {{ now()->format('d M Y') }}<br>
                {{ ucfirst($job->shipment_type) }} &middot; {{ $job->modeLabel() }}
            </div>
        </div>
    </div>

    <div class="parties">
        <div class="party">
            <h3>{{ $isManifest ? 'Consignor' : 'Shipper' }}</h3>
            <div class="name">{{ $job->customer?->name }}</div>
            <div>{{ $job->customer?->address }}@if ($job->customer?->city)<br>{{ $job->customer->city }}@endif</div>
        </div>
        <div class="party">
            <h3>Consignee</h3>
            <div class="name">{!! $job->consignee?->name ? e($job->consignee->name) : $blank !!}</div>
            <div>{{ $job->consignee?->address }}@if ($job->consignee?->city)<br>{{ $job->consignee->city }}@endif</div>
        </div>
    </div>

    <table>
        <tbody>
            <tr>
                <th style="width: 20%;">From</th><td style="width: 30%;">{!! $from ? e($from) : $blank !!}</td>
                <th style="width: 20%;">To</th><td style="width: 30%;">{!! $to ? e($to) : $blank !!}</td>
            </tr>
            <tr>
                <th>Goods</th><td>{!! ($job->item_details ?: $job->cargo?->name) ? e($job->item_details ?: $job->cargo->name) : $blank !!}</td>
                <th>Packing</th><td>{{ $job->packing_type ?: $job->cargo?->default_packing_type ?: '—' }}</td>
            </tr>
            @if ($job->jobInvoices->isNotEmpty())
                <tr>
                    <th>Invoice no(s)</th>
                    <td colspan="3">{{ $job->jobInvoices->map(fn ($i) => $i->invoice_no . ($i->invoice_date ? ' dt ' . $i->invoice_date->format('d M Y') : ''))->implode('; ') }}</td>
                </tr>
            @endif
            @if ($job->sb_no)
                <tr><th>Shipping Bill</th><td>{{ $job->sb_no }}{{ $job->sb_date ? ' dt ' . $job->sb_date->format('d M Y') : '' }}</td><th>Customer order</th><td>{{ $job->customer_order_no ?: '—' }}</td></tr>
            @endif
        </tbody>
    </table>

    <table>
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th>{{ $isManifest ? 'Vehicle / driver' : 'Vehicle' }}</th>
                <th>{{ $isManifest ? 'LR / CN no' : 'LR no' }}</th>
                <th class="r">Packages</th>
                <th class="r">{{ $isManifest ? 'Weight' : 'Gross weight' }} ({{ $unit }})</th>
                @if ($isManifest) <th>Way bill</th> @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($vehicles as $i => $vehicle)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>
                        {{ $vehicle->displayVehicleNo() }}
                        @if ($isManifest && $vehicle->driver_name)<br><span style="font-size:.9em;">{{ $vehicle->driver_name }}{{ $vehicle->driver_mobile ? ' · ' . $vehicle->driver_mobile : '' }}</span>@endif
                    </td>
                    <td>{{ $vehicle->lr_no ?: ($vehicle->cn_no ?: '—') }}@if ($vehicle->lr_date)<br><span style="font-size:.9em;">{{ $vehicle->lr_date->format('d M Y') }}</span>@endif</td>
                    <td class="r num">{{ $vehicle->no_of_packages ?: '—' }}</td>
                    <td class="r num">{{ $vehicle->weight ? number_format((float) $vehicle->weight, 3) : '—' }}</td>
                    @if ($isManifest)
                        <td>{{ $vehicle->way_bill_no ?: '—' }}@if ($vehicle->way_bill_valid_until)<br><span style="font-size:.9em;">valid to {{ $vehicle->way_bill_valid_until->format('d M Y') }}</span>@endif</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $isManifest ? 6 : 5 }}" class="c">No vehicle has been placed on this job yet.</td></tr>
            @endforelse
        </tbody>
        @if ($vehicles->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="3" class="r">Total ({{ $vehicles->count() }} {{ \Illuminate\Support\Str::plural('vehicle', $vehicles->count()) }})</td>
                    <td class="r num">{{ number_format($totals['packages']) }}</td>
                    <td class="r num">{{ number_format((float) $totals['weight'], 3) }}</td>
                    @if ($isManifest) <td></td> @endif
                </tr>
            </tfoot>
        @endif
    </table>

    @if (! $isManifest && ($job->net_weight || $job->gross_weight))
        <div class="note" style="border-left-color: var(--navy); background: #f1f5f9;">
            Job totals: gross {{ $job->gross_weight ? number_format((float) $job->gross_weight, 3) : '—' }} {{ $unit }},
            net {{ $job->net_weight ? number_format((float) $job->net_weight, 3) : '—' }} {{ $unit }},
            {{ $job->no_of_packages ? number_format($job->no_of_packages) . ' packages' : 'packages not entered' }}.
        </div>
    @endif

    <div class="sign">
        <div class="for">For {{ $entity?->name }}</div>
        <div class="line">Authorised signatory</div>
    </div>

    <div class="foot">{{ $entity?->name }} &middot; {{ strtolower($title) }} generated from job {{ $job->job_no }} on {{ \App\Support\Format::dt(now(), 'd M Y, H:i') }}</div>
@endsection
