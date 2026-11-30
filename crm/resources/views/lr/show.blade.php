@extends('layouts.app')

@section('title', 'LR ' . $lr->lr_no)

@section('content')
    <div class="page-head">
        <div>
            <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                <h1 class="mb-0 num">LR {{ $lr->lr_no }}</h1>
                <span class="badge-soft badge-{{ \App\Support\Format::statusTone($lr->status) }}">
                    {{ ucfirst($lr->status) }}
                </span>
                @if ($lr->eway_bill_no)
                    <span class="badge-soft badge-blue">E-way {{ $lr->eway_bill_no }}@if ($lr->eway_bill_date) dt. {{ $lr->eway_bill_date->format('d M Y') }}@endif</span>
                    @if ($lr->eway_bill_valid_until)
                        <span class="badge-soft badge-{{ $lr->eway_bill_valid_until->isPast() && ! $lr->eway_bill_valid_until->isToday() ? 'red' : 'grey' }}">valid until {{ $lr->eway_bill_valid_until->format('d M Y') }}</span>
                    @endif
                @endif
            </div>
            <p>
                {{ $lr->from_place }} → {{ $lr->to_place }}
                &middot; {{ $lr->vehicle_no }}
                &middot; @shortdate($lr->lr_date)
            </p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <div class="dropdown">
                <button class="btn btn-accent dropdown-toggle" type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-file-earmark-pdf me-1"></i> Download PDF
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    @foreach (\App\Models\LrRegister::COPIES as $key => $label)
                        <a data-download class="dropdown-item" href="{{ route('lr.pdf', [$lr, 'copy' => $key]) }}">
                            <i class="bi bi-download me-2"></i> {{ $label }}
                        </a>
                    @endforeach
                    <hr class="dropdown-divider">
                    <a data-download class="dropdown-item" href="{{ route('lr.pdf', [$lr, 'inline' => 1]) }}" target="_blank">
                        <i class="bi bi-eye me-2"></i> Open in viewer
                    </a>
                </div>
            </div>
            <a href="{{ route('lr.print', $lr) }}" target="_blank" class="btn btn-outline-secondary">
                <i class="bi bi-printer me-1"></i> Preview
            </a>
            @can('lr.edit')
                @unless ($lr->status === 'cancelled')
                    <a href="{{ route('lr.edit', $lr) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-pencil me-1"></i> Edit
                    </a>
                @endunless
            @endcan
            <a href="{{ route('lr.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1"></i> LR Management
            </a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><h2>Parties</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            <tr>
                                <td class="text-muted-2" style="width: 32%;">Consignor</td>
                                <td>
                                    <span class="fw-650">{{ $lr->consignor_name }}</span>
                                    @if ($lr->consignor_gstin)
                                        <div class="num text-muted-2" style="font-size: .76rem;">GSTIN {{ $lr->consignor_gstin }}</div>
                                    @endif
                                    <div class="text-muted-2 wrap-any" style="font-size: .8rem;">{{ $lr->consignor_address }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td class="text-muted-2">Consignee</td>
                                <td>
                                    <span class="fw-650">{{ $lr->consignee_name }}</span>
                                    @if ($lr->consignee_gstin)
                                        <div class="num text-muted-2" style="font-size: .76rem;">GSTIN {{ $lr->consignee_gstin }}</div>
                                    @endif
                                    <div class="text-muted-2 wrap-any" style="font-size: .8rem;">{{ $lr->consignee_address }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td class="text-muted-2">Deliver at</td>
                                <td>
                                    {{ $lr->delivery_at_name }}
                                    <div class="text-muted-2 wrap-any" style="font-size: .8rem;">
                                        {{ $lr->delivery_at_address }}
                                        @if ($lr->delivery_at_state) &middot; {{ $lr->delivery_at_state }} @endif
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2>Goods</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            <tr><td class="text-muted-2" style="width: 32%;">Packages</td><td class="fw-650">{{ $lr->packages_count ?? '—' }}</td></tr>
                            <tr><td class="text-muted-2">Description</td><td>{{ $lr->goods_description ?? '—' }}</td></tr>
                            <tr>
                                <td class="text-muted-2">Weight</td>
                                <td class="num">
                                    Net {{ $lr->actual_weight ? number_format((float) $lr->actual_weight, 2) : '—' }}
                                    &middot; Gross {{ $lr->charged_weight ? number_format((float) $lr->charged_weight, 2) : '—' }}
                                    {{ $lr->weight_unit }}
                                    @if ($lr->chargedWeightQuintals())
                                        <div class="text-muted-2" style="font-size: .76rem;">
                                            {{ number_format($lr->chargedWeightQuintals(), 2) }} Qtl
                                        </div>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td class="text-muted-2">Invoice</td>
                                <td class="num">
                                    {{ $lr->customer_invoice_no ?? '—' }}
                                    @if ($lr->customer_invoice_date) &middot; @shortdate($lr->customer_invoice_date) @endif
                                </td>
                            </tr>
                            <tr>
                                <td class="text-muted-2">Risk</td>
                                <td>{{ $lr->risk_type === 'carrier' ? "Carrier's risk" : "Owner's risk" }}</td>
                            </tr>
                            <tr>
                                <td class="text-muted-2">Demurrage</td>
                                <td>
                                    @if ($lr->demurrage_after_days)
                                        After {{ $lr->demurrage_after_days }} days @ ₹{{ number_format((float) $lr->demurrage_rate_per_qtl, 2) }} per day per Qtl
                                    @else
                                        <span class="text-muted-2">Not struck</span>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header"><h2>Cargo, route &amp; customs</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @php
                                $d = fn ($date) => $date?->format('d M Y');
                                $flags = collect(['is_dangerous' => 'Dangerous goods' . ($lr->imo_class ? " (IMO {$lr->imo_class}, {$lr->un_number})" : ''),
                                    'is_reefer' => 'Reefer' . ($lr->reefer_temp_c !== null ? ' at ' . (float) $lr->reefer_temp_c . '°C' : ''),
                                    'fumigation_required' => 'Fumigation', 'phyto_required' => 'Phytosanitary', 'coo_required' => 'Certificate of origin',
                                    'has_transhipment' => 'Transhipment'])->filter(fn ($label, $flag) => $lr->{$flag})->values()->implode(' · ');
                            @endphp
                            @foreach ([
                                'Cargo type' => $lr->cargo?->name,
                                'Volume' => $lr->volume !== null ? rtrim(rtrim(number_format((float) $lr->volume, 3), '0'), '.') . ' CBM' : null,
                                'Transhipment / border point' => $lr->transhipment_place,
                                'Export date' => $d($lr->export_date),
                                'Shipping Bill' => trim(($lr->sb_no ?? '') . ($lr->sb_date ? ' · ' . $d($lr->sb_date) : ''), ' ·'),
                                'Bill of Entry' => trim(($lr->be_no ?? '') . ($lr->be_date ? ' · ' . $d($lr->be_date) : ''), ' ·'),
                                'LEO' => trim(($d($lr->leo_date) ?? '') . ($lr->leo_time ? ' ' . substr((string) $lr->leo_time, 0, 5) : '')),
                                'Incoterm' => $lr->incoterm?->code,
                                'Flags' => $flags,
                            ] as $label => $value)
                                <tr>
                                    <td class="text-muted-2" style="width: 32%;">{{ $label }}</td>
                                    <td class="num">{{ filled($value) ? $value : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header"><h2>Customer references</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @foreach ([
                                'LR type' => $lr->lr_type,
                                'Bid lot' => $lr->bid_lot,
                                'Trip no' => $lr->trip_no,
                                'SO / STO no' => $lr->so_sto_no,
                                'Billing document no' => $lr->billing_document_no,
                                'Delivery number' => $lr->delivery_number,
                                'Shipment no' => $lr->shipment_no,
                                'Customer order' => trim(($lr->order_no ?? '') . ($lr->order_date ? ' · ' . $lr->order_date->format('d M Y') : ''), ' ·'),
                                'Indent date' => $lr->indent_date?->format('d M Y'),
                                'Vehicle type as per indent' => $lr->indentedVehicleType?->name,
                                'Vehicle type placed' => $lr->jobVehicle?->vehicleType?->name,
                                'Drop point' => $lr->drop_point,
                                'Contact at delivery' => $lr->contact_details,
                            ] as $label => $value)
                                <tr>
                                    <td class="text-muted-2" style="width: 32%;">{{ $label }}</td>
                                    <td class="num">{{ filled($value) ? $value : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($mismatch = $lr->vehicleTypeMismatch())
                    <div class="alert alert-warning m-3 mb-3 py-2"><i class="bi bi-exclamation-triangle me-1"></i> {{ $mismatch }}</div>
                @endif
            </div>
        </div>

        <div class="col-lg-5">
            @if ($lr->job_id && $lr->status === 'used')
                <div class="card mb-3">
                    <div class="card-body d-flex justify-content-between align-items-center gap-2 flex-wrap">
                        <div style="font-size:.86rem;">
                            <div class="fw-650"><i class="bi bi-currency-rupee"></i> Cost and sell</div>
                            <div class="text-muted-2">The transporter payment and the customer rate for this truck are kept on its job.</div>
                        </div>
                        <span class="d-flex gap-2">
                            <a href="{{ route('jobs.show', $lr->job_id) }}#tab-money" class="btn btn-sm btn-outline-secondary">Job's Cost and Sell</a>
                            @can('lr.edit')
                                <a href="{{ route('jobs.lr-payment', [$lr->job_id, $lr]) }}" class="btn btn-sm btn-primary">Enter cost &amp; sell</a>
                            @endcan
                        </span>
                    </div>
                </div>
            @endif
            <div class="card mb-3">
                <div class="card-header">
                    <h2>Charges</h2>
                    <span class="badge-soft badge-grey">
                        {{ ['to_pay' => 'To pay', 'paid' => 'Paid', 'tbb' => 'To be billed'][$lr->freight_terms] ?? '' }}
                    </span>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            @foreach ([
                                'Freight' => $lr->freight,
                                'Hamali charge' => $lr->hamali_charge,
                                'Sur. ch.' => $lr->surcharge,
                                'Statistical charge' => $lr->statistical_charge,
                                'Risk ch.' => $lr->risk_charge,
                                'GST ch.' => $lr->gst_charge,
                            ] as $label => $value)
                                <tr>
                                    <td class="text-muted-2">{{ $label }}</td>
                                    <td class="text-end num">{{ (float) $value > 0 ? '₹ ' . \App\Support\Format::money($value) : '—' }}</td>
                                </tr>
                            @endforeach
                            <tr style="background: var(--surface-2);">
                                <td class="fw-650">Total</td>
                                <td class="text-end num fw-650">₹ @money($lr->total_charge)</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2>Register</h2></div>
                <div class="table-wrap">
                    <table class="table">
                        <tbody>
                            <tr><td class="text-muted-2" style="width: 44%;">Issued by</td><td>{{ $lr->billingEntity?->name ?? '—' }}</td></tr>
                            <tr><td class="text-muted-2">Held by</td><td>{{ $lr->issuedTo?->name ?? '—' }}</td></tr>
                            <tr><td class="text-muted-2">Issued on</td><td class="num">@shortdate($lr->issued_on)</td></tr>
                            <tr>
                                <td class="text-muted-2">Job</td>
                                <td>
                                    @if ($lr->jobVehicle?->job)
                                        <a href="{{ route('jobs.show', $lr->jobVehicle->job) }}" class="table-link num">
                                            {{ $lr->jobVehicle->job->job_no }}
                                        </a>
                                    @else
                                        <span class="text-muted-2">Not linked</span>
                                    @endif
                                </td>
                            </tr>
                            @if ($lr->remarks)
                                <tr><td class="text-muted-2">Remarks</td><td style="font-size: .84rem;">{{ $lr->remarks }}</td></tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
@endsection
