<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>LR {{ $lr->lr_no }}</title>
    <style>
        /* Self-contained and unit-fixed so dompdf and the browser agree.
           Colours follow the client's own printed form. */
        @page { size: A4 landscape; margin: 8mm; }

        * { box-sizing: border-box; }

        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 7.5pt;
            color: #000;
            margin: 0;
        }

        .sheet { width: 100%; }

        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; }

        .b   { border: 0.8pt solid #1c3faa; }
        .red { color: #c00000; }
        .blue{ color: #1c3faa; }
        .c   { text-align: center; }
        .r   { text-align: right; }
        .bold{ font-weight: bold; }
        .u   { text-decoration: underline; }
        .sm  { font-size: 6pt; }
        .xs  { font-size: 5.2pt; line-height: 1.15; }

        .topbar { font-size: 7pt; font-weight: bold; }
        .company { font-size: 17pt; font-weight: bold; color: #c00000; letter-spacing: .2pt; }
        .regd { font-size: 7.5pt; font-weight: bold; color: #c00000; }
        .gst  { font-size: 9pt; font-weight: bold; color: #1c3faa; }
        .email{ font-size: 6.2pt; font-weight: bold; color: #c00000; }

        .boxlabel { font-weight: bold; color: #1c3faa; font-size: 6.5pt; }
        .fieldbox { border: 1pt solid #1c3faa; padding: 2pt 4pt; font-weight: bold; text-align: center; }

        .bigno { font-size: 13pt; font-weight: bold; text-align: center; }
        .note  { font-size: 11pt; font-weight: bold; color: #c00000; text-align: center; }

        .sig { border-bottom: 0.8pt dotted #1c3faa; height: 11pt; }
    </style>
</head>
<body>
@php
    $entity = $lr->billingEntity;
    $blank  = '&nbsp;';
    $show   = fn ($v) => filled($v) ? e($v) : '';
    $money  = fn ($v) => (float) $v > 0 ? number_format((float) $v, 2) : '';
@endphp

<div class="sheet">

    {{-- Jurisdiction strip --}}
    <table>
        <tr>
            <td class="topbar blue u" style="width:34%;">SUBJECT TO WEST BENGAL JURISDICTION ONLY</td>
            <td class="topbar red u c">{{ $copyLabel }}</td>
            <td style="width:22%;"></td>
        </tr>
    </table>

    {{-- Letterhead --}}
    <table style="margin-top:2pt;">
        <tr>
            <td style="width:14%;">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" style="height:34pt;">
                @endif
            </td>
            <td class="c">
                <div class="company">{{ strtoupper($entity?->name ?? 'EXAMPLE LOGISTICS PRIVATE LIMITED') }}</div>
                <div class="regd">Regd. No.{{ $entity?->address }}, Kolkata - {{ $entity?->pincode }}</div>
                <div class="gst">GSTIN/UIN: {{ $entity?->gstin }}, CIN NO. {{ $entity?->cin }}</div>
                <div class="email">Email:{{ $entity?->email }}, Land Line no-{{ $entity?->phone }}</div>
            </td>
            <td style="width:14%;"></td>
        </tr>
    </table>

    {{-- Caution / risk / demurrage / delivery-at --}}
    <table style="margin-top:3pt;">
        <tr>
            <td style="width:26%; padding-right:3pt;">
                <div class="red bold c" style="font-size:8pt;">CAUTION</div>
                <div class="xs">
                    The Consignment will not be detained diverted re-routed or re-booked without
                    Consigment Bnak's written permission.
                    <span class="bold">Will be</span> delivered at the destination.
                </div>
            </td>
            <td style="width:18%; padding-right:3pt;">
                <div class="b c bold red" style="padding:1pt; font-size:6.5pt;">CONSIGNEE / CONSIGNOR</div>
                <div class="b c bold red" style="padding:1pt; font-size:6.5pt; border-top:0;">
                    {{ $lr->risk_type === 'carrier' ? "AT CARRIER'S RISK" : "AT OWNER'S RISK" }}
                </div>
                <div class="b c bold red" style="padding:1pt; font-size:6.5pt; border-top:0;">INSURANCE</div>
            </td>
            <td style="width:34%; padding-right:3pt;">
                <div class="bold red u c" style="font-size:6.5pt;">SCHEDULE OF DEMURRAGE CHARGES</div>
                <div class="xs" style="margin-top:1pt;">
                    Demurrage chargeable after
                    <span class="bold">{{ $lr->demurrage_after_days ?: '…………………' }}</span>
                    days from<br>
                    today @Rs<span class="bold">{{ $lr->demurrage_rate_per_qtl ? number_format((float) $lr->demurrage_rate_per_qtl, 2) : '……………….' }}</span>
                    per day peer Qtl. On Weight Ch.
                </div>
            </td>
            <td style="width:22%;">
                <div class="bold blue c" style="font-size:6.5pt;">Address of Deliver Door/ Godown</div>
                <div class="c bold" style="font-size:6.5pt;">{{ $show($lr->delivery_at_name) }}</div>
                <div class="c" style="font-size:6.5pt; border-bottom:0.6pt solid #1c3faa;">
                    {{ $show($lr->delivery_at_address) }}
                </div>
                <div style="font-size:6.5pt; margin-top:1pt;">
                    <span class="bold blue">State :</span> {{ $show($lr->delivery_at_state) }}
                </div>
            </td>
        </tr>
    </table>

    {{-- GSTINs / notice / consignment number --}}
    <table style="margin-top:3pt;">
        <tr>
            <td style="width:36%; padding-right:3pt;" class="b">
                <table style="margin:3pt;">
                    <tr>
                        <td class="boxlabel" style="width:32%; padding:3pt 0;">Consignor GSTIN:</td>
                        <td class="fieldbox">{!! $show($lr->consignor_gstin) ?: $blank !!}</td>
                    </tr>
                    <tr>
                        <td class="boxlabel" style="padding:3pt 0;">Consighnee GSTIN:</td>
                        <td class="fieldbox">{!! $show($lr->consignee_gstin) ?: $blank !!}</td>
                    </tr>
                    <tr>
                        <td class="boxlabel" style="padding:3pt 0;">E-Waybill No:</td>
                        <td class="fieldbox">{!! $show($lr->eway_bill_no) ?: $blank !!}@if ($lr->eway_bill_no && $lr->eway_bill_date) dt. {{ $lr->eway_bill_date->format('d/m/Y') }}@endif</td>
                    </tr>
                </table>
            </td>
            <td style="width:42%; padding-right:3pt;" class="b">
                <div class="red bold u c" style="font-size:8pt;">NOTICE</div>
                <div class="xs red bold" style="padding:0 3pt 3pt;">
                    The Consigment covered by this set or Special Lorry Receipt from shall be stored at
                    the destination under the control of the Transport Operator and shall be delivered to
                    or to the order of the Consugnee Bank whose name mentioned in the Lorry Receipt it
                    will under no circumstance be delivered to anyone without the written authority from
                    the consignee Bank or its order endorsed on the Consignee Copy or on a separate
                    Letter of Authority.
                </div>
            </td>
            <td style="width:22%;">
                <div class="b" style="padding:3pt;">
                    <div class="bold blue" style="font-size:6.5pt;">Consignment No.:</div>
                    <div class="bigno" style="margin-top:4pt;">{{ $lr->lr_no }}</div>
                </div>
                <div class="b c bold" style="padding:4pt; border-top:0; font-size:10pt;">
                    {{ $lr->lr_date?->format('d.m.Y') }}
                </div>
            </td>
        </tr>
    </table>

    {{-- Parties / route / vehicle --}}
    <table style="margin-top:3pt;">
        <tr>
            <td style="width:44%; padding-right:3pt;">
                <div>
                    <span class="boxlabel">Consignor's Name &amp; Address</span>
                    <span class="bold" style="margin-left:6pt;">{{ $show($lr->consignor_name) }}</span>
                </div>
                <div style="border-bottom:0.6pt solid #1c3faa; min-height:20pt; font-size:6.5pt;">
                    {{ $show($lr->consignor_address) }}
                </div>

                <div style="margin-top:5pt;">
                    <span class="boxlabel">Cosighnee's Name &amp; Address</span>
                    <span class="bold" style="margin-left:6pt;">{{ $show($lr->consignee_name) }}</span>
                </div>
                <div style="border-bottom:0.6pt solid #1c3faa; min-height:20pt; font-size:6.5pt;">
                    {{ $show($lr->consignee_address) }}
                </div>
            </td>
            <td style="width:34%; padding-right:3pt;">
                <table>
                    <tr>
                        <td class="boxlabel c" style="width:22%; padding:4pt 0;">From</td>
                        <td class="b c bold" style="padding:5pt; font-size:8pt;">{{ $show($lr->from_place) }}</td>
                    </tr>
                    <tr>
                        <td class="boxlabel c" style="padding:4pt 0;">To</td>
                        <td class="b c bold" style="padding:5pt; font-size:8pt;">{{ $show($lr->to_place) }}</td>
                    </tr>
                    <tr>
                        <td class="boxlabel c" style="padding:4pt 0;">Vehicle No.</td>
                        <td class="b c bold" style="padding:5pt; font-size:9pt;">{{ $show($lr->vehicle_no) }}</td>
                    </tr>
                </table>
            </td>
            <td style="width:22%;">
                <div class="b" style="padding:4pt;">
                    <div class="note">NOTE :</div>
                    <div class="note" style="font-size:9pt; margin-top:3pt;">Pay by A/c. Payee<br>Cheque only.</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- Goods and charges --}}
    <table class="b" style="margin-top:3pt;">
        <tr>
            <td rowspan="2" class="b c boxlabel" style="width:10%; padding:3pt;">No. of. Packages</td>
            <td rowspan="2" class="b c bold blue" style="width:46%; padding:3pt; font-size:9pt;">
                Description (Said to contain)
            </td>
            <td colspan="2" class="b c bold blue" style="width:14%; padding:2pt;">Weight</td>
            <td rowspan="2" class="b c bold blue" style="width:10%; padding:3pt; font-size:9pt;">Rate</td>
            <td colspan="2" class="b c bold blue" style="width:20%; padding:2pt;">Amount</td>
        </tr>
        <tr>
            <td class="b c bold red" style="width:7%; padding:2pt; font-size:6.5pt;">Actual</td>
            <td class="b c bold red" style="width:7%; padding:2pt; font-size:6.5pt;">Charged</td>
            <td class="b c bold" style="width:16%; padding:2pt; font-size:6.5pt;">Rs.</td>
            <td class="b c bold" style="width:4%; padding:2pt; font-size:6.5pt;">P.</td>
        </tr>
        <tr>
            {{-- Packages and weights, laid out as the printed form stacks them --}}
            <td class="b" style="padding:3pt; height:108pt;">
                <div class="bold" style="font-size:8.5pt; margin-top:14pt;">{{ $show($lr->packages_count) }}</div>
                <div style="margin-top:16pt;">
                    <div class="bold red" style="font-size:6.2pt;">Nt Weight</div>
                    <div class="r bold" style="font-size:7pt;">{{ $lr->actual_weight ? number_format((float) $lr->actual_weight, 2) : '' }}</div>
                    <div class="r bold" style="font-size:6.2pt;">{{ $lr->weight_unit }}</div>
                </div>
                <div style="margin-top:3pt;">
                    <div class="bold red" style="font-size:6.2pt;">Gr. Weight</div>
                    <div class="r bold" style="font-size:7pt;">{{ $lr->charged_weight ? number_format((float) $lr->charged_weight, 2) : '' }}</div>
                    <div class="r bold" style="font-size:6.2pt;">{{ $lr->weight_unit }}</div>
                </div>
            </td>

            <td class="b" style="padding:3pt;">
                <div class="bold" style="font-size:7.5pt;">{{ $show($lr->goods_description) }}</div>
                @if ($lr->customer_invoice_no)
                    <div style="margin-top:40pt; font-size:7pt;">INVOICE NO -{{ $lr->customer_invoice_no }}</div>
                @endif
                @if ($lr->customer_invoice_date)
                    <div style="font-size:7pt;">INVOICE DATE - {{ $lr->customer_invoice_date->format('d.m.Y') }}</div>
                @endif
            </td>

            <td class="b c bold red" style="padding-top:14pt; font-size:6.5pt;">
                {{ $lr->weight_is_fixed ? 'Fixed' : ($lr->actual_weight ? number_format((float) $lr->actual_weight, 2) : '') }}
            </td>
            <td class="b c bold red" style="padding-top:14pt; font-size:6.5pt;">
                {{ $lr->weight_is_fixed ? 'Fixed' : ($lr->charged_weight ? number_format((float) $lr->charged_weight, 2) : '') }}
            </td>

            {{-- Charge heads down the right, as printed --}}
            <td class="b" style="padding:0;">
                @foreach ([
                    'Freight' => $lr->freight,
                    'Hamali Charge' => $lr->hamali_charge,
                    'Sur. Ch.' => $lr->surcharge,
                    'Statistical Charge' => $lr->statistical_charge,
                    'Risk Ch.' => $lr->risk_charge,
                    'GST Ch.' => $lr->gst_charge,
                ] as $label => $value)
                    <div class="c bold blue" style="font-size:6.2pt; padding:3.5pt 1pt;">{{ $label }}</div>
                @endforeach
                <div class="c bold" style="font-size:8pt; padding:3pt 1pt; border-top:0.8pt solid #1c3faa;">TOTAL</div>
            </td>
            <td class="b r" style="padding:0;">
                @foreach ([
                    $lr->freight, $lr->hamali_charge, $lr->surcharge,
                    $lr->statistical_charge, $lr->risk_charge, $lr->gst_charge,
                ] as $value)
                    <div class="bold" style="font-size:6.8pt; padding:3.5pt 3pt;">{{ $money($value) }}</div>
                @endforeach
                <div class="bold" style="font-size:8pt; padding:3pt; border-top:0.8pt solid #1c3faa;">
                    {{ $money($lr->total_charge) }}
                </div>
            </td>
            <td class="b" style="padding:0;">
                @for ($i = 0; $i < 6; $i++)
                    <div style="font-size:6.8pt; padding:3.5pt 1pt;">&nbsp;</div>
                @endfor
                <div style="font-size:8pt; padding:3pt 1pt; border-top:0.8pt solid #1c3faa;">&nbsp;</div>
            </td>
        </tr>
    </table>

    {{-- Signatures --}}
    <table style="margin-top:4pt;">
        <tr>
            <td style="width:12%;" class="boxlabel">Value {{ $lr->declared_value_currency ?: 'USD' }}</td>
            <td style="width:16%;" class="sig c bold">{{ $lr->declared_value ? number_format((float) $lr->declared_value, 2) : '' }}</td>
            <td style="width:10%;" class="boxlabel c">Freight Rs</td>
            <td style="width:14%;" class="sig c bold">{{ $money($lr->freight) }}</td>
            <td style="width:18%;" class="boxlabel c">Signature of the Transport Operator</td>
            <td style="width:12%;" class="sig"></td>
            <td style="width:14%;" class="boxlabel c">Signature of Consigment</td>
            <td style="width:4%;"></td>
        </tr>
    </table>
</div>
</body>
</html>
