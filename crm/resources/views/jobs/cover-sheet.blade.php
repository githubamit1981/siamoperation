@extends('layouts.print')

@section('title', 'Job file ' . $job->job_no)

@php
    $entity = $job->billingEntity;
    $isExport = $job->shipment_type === 'export';
    $isDomestic = $job->shipment_type === 'domestic';
    $fy = $job->financialYear;

    // Rendered as a fill-in line so a blank printed sheet is still usable,
    // exactly as the physical file works today.
    $line = fn ($value, $width = '52mm') => '<span style="display:inline-block;min-width:' . $width
        . ';border-bottom:1px solid #94a3b8;padding:0 4px;font-weight:600;">'
        . ($value !== null && $value !== '' ? e($value) : '&nbsp;') . '</span>';
@endphp

@section('document')
    <div style="text-align:center;border-bottom:2px solid var(--navy);padding-bottom:10px;margin-bottom:14px;">
        <img src="{{ asset('images/logo.png') }}" alt="" style="height:44px;">
        <div style="font-size:15px;font-weight:700;color:var(--navy);letter-spacing:.02em;">
            {{ strtoupper($entity?->name ?? 'EXAMPLE LOGISTICS PRIVATE LIMITED') }}
        </div>
        <div style="font-size:14px;font-weight:700;letter-spacing:.09em;margin-top:6px;">
            FILE FOR {{ strtoupper($job->shipment_type) }} SHIPMENTS
        </div>
        <div style="font-size:11px;color:var(--muted);margin-top:4px;">
            FINANCIAL YEAR &ndash; {{ $fy?->label ?? '20____ / 20____' }}
        </div>
    </div>

    <table style="border:0;">
        <tr>
            <td style="border:0;padding:5px 0;width:50%;">JOB NUMBER &ndash; {!! $line($job->job_no, '46mm') !!}</td>
            <td style="border:0;padding:5px 0;">DATE &ndash; {!! $line($job->job_date?->format('d/m/Y'), '38mm') !!}</td>
        </tr>
        <tr>
            <td colspan="2" style="border:0;padding:5px 0;">
                MODE OF SHIPMENTS &ndash;
                @foreach (['sea' => 'SEA', 'air' => 'AIR', 'rail' => 'RAIL', 'road' => 'ROAD'] as $key => $label)
                    <span style="display:inline-block;margin-right:12px;{{ $job->operation_type === $key ? 'font-weight:700;' : 'color:var(--muted);' }}">
                        {{ $label }}
                        <span style="display:inline-block;width:11px;height:11px;border:1px solid #64748b;vertical-align:-1px;text-align:center;line-height:10px;font-size:9px;">{{ $job->operation_type === $key ? '&#10003;' : '' }}</span>
                    </span>
                @endforeach
            </td>
        </tr>
        <tr>
            <td colspan="2" style="border:0;padding:5px 0;">
                CUSTOMER NAME &ndash; {!! $line($job->customer?->name, '120mm') !!}
            </td>
        </tr>
        <tr>
            <td style="border:0;padding:5px 0;">
                INVOICE NUMBER &ndash; {!! $line($job->jobInvoices->first()?->invoice_no, '40mm') !!}
            </td>
            <td style="border:0;padding:5px 0;">
                DATE {!! $line($job->jobInvoices->first()?->invoice_date?->format('d/m/Y'), '34mm') !!}
            </td>
        </tr>
        {{-- A domestic file has no Shipping Bill or Bill of Entry. --}}
        @unless ($isDomestic)
        <tr>
            @if ($isExport)
                <td style="border:0;padding:5px 0;">S.B. NO. {!! $line($job->sb_no, '40mm') !!}</td>
                <td style="border:0;padding:5px 0;">DATE {!! $line($job->sb_date?->format('d/m/Y'), '34mm') !!}</td>
            @else
                <td style="border:0;padding:5px 0;">B.E. NO. {!! $line($job->be_no, '40mm') !!}</td>
                <td style="border:0;padding:5px 0;">DATE {!! $line($job->be_date?->format('d/m/Y'), '34mm') !!}</td>
            @endif
        </tr>
        @endunless
        <tr>
            <td style="border:0;padding:5px 0;">VESSEL NAME. {!! $line($job->vessel_name, '38mm') !!}</td>
            <td style="border:0;padding:5px 0;">VOY {!! $line($job->voyage_no, '34mm') !!}</td>
        </tr>
        <tr>
            <td style="border:0;padding:5px 0;">HB/L / AWB / CN NO. {!! $line($job->hbl_awb_cn_no, '32mm') !!}</td>
            <td style="border:0;padding:5px 0;">DATE {!! $line($job->hbl_awb_cn_date?->format('d/m/Y'), '34mm') !!}</td>
        </tr>
        <tr>
            <td style="border:0;padding:5px 0;">
                CARGO GR.WEIGHT {!! $line($job->gross_weight ? rtrim(rtrim(number_format((float) $job->gross_weight, 3), '0'), '.') . ' ' . $job->weight_type : null, '30mm') !!}
            </td>
            <td style="border:0;padding:5px 0;">
                NET W{{ $isExport ? '' : 'T' }} {!! $line($job->net_weight ? rtrim(rtrim(number_format((float) $job->net_weight, 3), '0'), '.') : null, '30mm') !!}
            </td>
        </tr>
        <tr>
            <td style="border:0;padding:5px 0;">NO OF PKGS {!! $line($job->no_of_packages, '36mm') !!}</td>
            <td style="border:0;padding:5px 0;">VOLUME {!! $line($job->volume, '32mm') !!}</td>
        </tr>
        <tr>
            <td colspan="2" style="border:0;padding:5px 0;">
                CARRIER NAME {!! $line($job->carrier_name, '112mm') !!}
            </td>
        </tr>
        <tr>
            <td colspan="2" style="border:0;padding:5px 0;">
                TRANSPORTER NAME {!! $line($job->transporter?->name, '104mm') !!}
            </td>
        </tr>
    </table>

    {{-- Containers and vehicles, as the printed file lays them out. --}}
    <table style="margin-top:12px;">
        <thead>
            <tr>
                <th style="width:50%;">CONTAINER NO</th>
                <th style="width:14%;">TYPE</th>
                <th style="width:24%;">VEHICLE NO</th>
                <th>TYPE</th>
            </tr>
        </thead>
        <tbody>
            @php $rows = max(4, $job->vehicles->count()); @endphp
            @for ($i = 0; $i < $rows; $i++)
                @php $vehicle = $job->vehicles[$i] ?? null; @endphp
                <tr>
                    <td style="height:20px;" class="num">{{ $i === 0 ? $job->container_no : '' }}</td>
                    <td class="c">{{ $i === 0 ? $job->container_type : '' }}</td>
                    <td class="num">{{ $vehicle?->displayVehicleNo() }}</td>
                    <td>{{ $vehicle?->vehicleType?->name }}</td>
                </tr>
            @endfor
        </tbody>
    </table>

    {{-- Not on the original sheet, but the border staff asked for the chain on
         the file itself so the physical folder shows where the load is. --}}
    @if ($job->vehicles->isNotEmpty() && $job->operation_type === 'road')
        <div style="margin-top:14px;page-break-inside:avoid;">
            <h3 style="font-size:9.5px;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin:0 0 5px;">
                Movement record
            </h3>
            <table>
                <thead>
                    <tr>
                        <th>Vehicle</th>
                        @foreach ($milestoneCodes as $code => $label)
                            <th class="c" style="font-size:8.5px;">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($job->vehicles as $vehicle)
                        @php $byCode = $vehicle->milestones->keyBy('code'); @endphp
                        <tr>
                            <td class="num" style="font-weight:600;">{{ $vehicle->displayVehicleNo() }}</td>
                            @foreach ($milestoneCodes as $code => $label)
                                <td class="c num" style="font-size:9px;">
                                    {{ $byCode->get($code)?->actual_date?->format('d/m/y') ?? '' }}
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="sign" style="margin-top:22px;">
        <div class="line">Prepared by</div>
        <div class="line">Checked by</div>
        <div class="line">Authorised signatory</div>
    </div>

    <div class="foot">
        {{ $entity?->name }} &middot; job file cover sheet &middot; printed {{ \App\Support\Format::dt(now(), 'd M Y H:i') }}
    </div>
@endsection
