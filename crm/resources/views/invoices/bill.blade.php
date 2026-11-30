{{-- A bill in the client's own layout (the sample Service / Transport / Exempted / Reimbursement bills): title by bill type,
     e-invoice QR, company and parties beside the header grid, Sl · Particulars · HSN/SAC · Rate · per · Amount, the total
     in words, the tax table by rate, declaration, bank, signatures and jurisdiction. Built from tables only, so it prints the
     same from the browser and from dompdf; the header repeats on every page. Used for invoices that have a bill type. --}}
@php
    $entity = $invoice->billingEntity;
    $customer = $invoice->customer;
    $shipTo = $invoice->consignee;
    $category = $invoice->category;
    $process = $category?->gst_process ?? 'slcf';
    $money = fn ($v) => \App\Support\Format::money($v);
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';

    $title = match ($invoice->type) {
        'proforma' => 'Proforma — ' . ($category?->pdf_title ?? 'Invoice'),
        'credit_note' => 'Credit Note — ' . ($category?->pdf_title ?? 'Invoice'),
        'debit_note' => 'Debit Note — ' . ($category?->pdf_title ?? 'Invoice'),
        default => $category?->pdf_title ?? 'Tax Invoice',
    };

    $hasIgst = (float) $invoice->igst_total > 0;
    $rcm = $invoice->lines->contains('is_rcm', true);
    $taxTotal = (float) $invoice->cgst_total + (float) $invoice->sgst_total + (float) $invoice->igst_total;
    $showTaxRows = in_array($process, ['slcf', 'gta'], true) && ! $rcm && $taxTotal > 0;

    // The tax table, one row per rate, as Tally prints it.
    $byRate = $invoice->lines->groupBy(fn ($l) => $l->cgst_percent . '|' . $l->sgst_percent . '|' . $l->igst_percent)
        ->map(fn ($lines) => ['taxable' => $lines->sum('basic_amount'), 'cgst_p' => $lines->first()->cgst_percent, 'cgst' => $lines->sum('cgst_amount'),
            'sgst_p' => $lines->first()->sgst_percent, 'sgst' => $lines->sum('sgst_amount'), 'igst_p' => $lines->first()->igst_percent, 'igst' => $lines->sum('igst_amount')]);

    $declaration = match (true) {
        $process === 'exempt' => $invoice->exemption_text ?: $category?->declaration,
        $rcm => 'RCM CHARGES PAYABLE BY THE CUSTOMER ONLY.',
        default => $category?->declaration,
    };
    if ($invoice->is_zero_rated && $invoice->lut_no) {
        $declaration = 'Supply meant for export under bond or Letter of Undertaking without payment of integrated tax. LUT No. ' . $invoice->lut_no . '.';
    }

    $qr = null;
    if ($invoice->signed_qr) {
        $writer = new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(150, 0), new \BaconQrCode\Renderer\Image\SvgImageBackEnd()));
        $qr = 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($invoice->signed_qr));
    }

    $party = function ($p) {
        if (! $p) return null;
        return ['name' => $p->name, 'lines' => array_filter([$p->address, trim(($p->city ?? '') . ($p->pincode ? ', PIN-' . $p->pincode : ''), ', '), ($p->phone ?? null) ? 'Phone: ' . $p->phone : null]),
            'gstin' => $p->gstin, 'pan' => $p->pan ?: ($p->gstin ? substr($p->gstin, 2, 10) : null),
            'udyam' => ($p->udyam_no ?? null) ? $p->udyam_no . (($p->msme_category ?? null) ? ' (' . ucfirst($p->msme_category) . ')' : '') : null, 'state' => $p->state ? $p->state->name . ($p->state->gst_state_code ? ', Code : ' . $p->state->gst_state_code : '') : null];
    };
    $buyer = $party($customer);
    $consignee = $party($shipTo) ?? $buyer;
    $grid = [
        ['Invoice No.', $invoice->isIssued() ? $invoice->invoice_no : 'DRAFT', 'Dated', $invoice->invoice_date?->format('d-M-y')],
        ['Delivery Note', $invoice->delivery_note, 'Mode/Terms of Payment', $invoice->payment_terms],
        ['Reference No. & Date.', trim($invoice->ref_no . ($invoice->ref_date ? ' dt. ' . $invoice->ref_date->format('d-M-y') : '')), 'Other References', $invoice->other_references],
        ["Buyer's Order No.", $invoice->buyer_order_no, 'Dated', $invoice->buyer_order_date?->format('d-M-y')],
        ['Dispatch Doc No.', $invoice->dispatch_doc_no, 'Delivery Note Date', $invoice->delivery_note_date?->format('d-M-y')],
        ['Dispatched through', $invoice->dispatched_through, 'Destination', $invoice->destination],
        ['Bill of Lading/LR-RR No.', $invoice->bl_lr_no, 'Motor Vehicle No.', $invoice->vehicle_no],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->isIssued() ? $invoice->invoice_no : 'Draft bill' }}</title>
    <style>
        @page { margin: 10mm 10mm 14mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8.6pt; color: #000; margin: 0; background: #fff; }
        .screen { max-width: 200mm; margin: 12px auto; }
        table { border-collapse: collapse; width: 100%; }
        td, th { vertical-align: top; padding: 2px 4px; }
        .box { border: 1px solid #000; }
        .bl { border-left: 1px solid #000; } .br { border-right: 1px solid #000; } .bt { border-top: 1px solid #000; } .bb { border-bottom: 1px solid #000; }
        .r { text-align: right; } .c { text-align: center; } .b { font-weight: bold; } .i { font-style: italic; }
        .small { font-size: 7.4pt; } .muted { color: #333; }
        .title { font-size: 12pt; font-weight: bold; text-align: center; }
        .entity { font-size: 10pt; font-weight: bold; }
        .grid td { border-bottom: 1px solid #000; height: 26px; width: 50%; }
        .grid .lbl { font-size: 7.4pt; display: block; }
        .grid .val { font-weight: bold; text-decoration: underline; }
        .items th { border: 1px solid #000; font-weight: normal; font-size: 7.6pt; }
        .items td.col { border-left: 1px solid #000; border-right: 1px solid #000; }
        .items .particular { padding-left: 14px; }
        .watermark { color: #c00; font-weight: bold; font-size: 11pt; text-align: center; }
        .no-print { text-align: right; margin-bottom: 8px; font-family: Arial, sans-serif; }
        .no-print a, .no-print button { font-size: 9pt; padding: 4px 10px; border: 1px solid #999; background: #f4f4f4; color: #000; text-decoration: none; border-radius: 4px; cursor: pointer; }
        @media print { .no-print { display: none; } .screen { margin: 0; max-width: none; } }
        thead { display: table-header-group; }
        .pagenum:before { content: counter(page); }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
<div class="{{ empty($pdf) ? 'screen' : '' }}">
    @empty($pdf)
        <div class="no-print">
            <button type="button" onclick="window.print()">Print</button>
            <a data-download href="{{ route('invoices.pdf', $invoice) }}">Download PDF</a>
            <a href="{{ route('invoices.show', $invoice) }}">Back</a>
        </div>
    @endempty
    @include('invoices._draft-mark')

    <table>
        <thead>
            {{-- Title, and the e-invoice block when the bill has an IRN --}}
            <tr>
                <td colspan="6" style="padding: 0 0 4px;">
                    <table>
                        <tr>
                            <td style="width: 26%;" class="small">
                                @if ($invoice->irn)
                                    <table class="small">
                                        <tr><td style="padding: 0; width: 46px; white-space: nowrap;">IRN</td><td style="padding: 0;" class="b">: {{ $invoice->irn }}</td></tr>
                                        <tr><td style="padding: 0; white-space: nowrap;">Ack No.</td><td style="padding: 0;" class="b">: {{ $invoice->irn_ack_no }}</td></tr>
                                        <tr><td style="padding: 0; white-space: nowrap;">Ack Date</td><td style="padding: 0;" class="b">: {{ $invoice->irn_ack_on?->format('d-M-y') }}</td></tr>
                                    </table>
                                @endif
                            </td>
                            <td style="width: 52%;" class="title">
                                {{ $title }}
                                @if ($invoice->status === 'cancelled')<div class="watermark">CANCELLED — {{ $invoice->cancellation_reason }}</div>
                                @elseif (! $invoice->isIssued())<div class="watermark">DRAFT — not a bill until issued</div>@endif
                            </td>
                            <td style="width: 22%;" class="r">
                                @if ($invoice->irn)<div class="b" style="margin-bottom: 2px;">e-Invoice</div>@endif
                                @if ($qr)<img src="{{ $qr }}" alt="e-Invoice QR" style="width: 90px; height: 90px;">@endif
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            {{-- Company and parties, beside the header grid --}}
            <tr>
                <td colspan="6" style="padding: 0;">
                    <table class="box">
                        <tr>
                            <td style="width: 50%; padding: 0;" class="br">
                                <table>
                                    <tr>
                                        <td class="bb" style="padding: 4px;">
                                            <table>
                                                <tr>
                                                    <td style="width: 60px; padding: 0;"><img src="{{ ! empty($pdf) ? public_path('images/logo.png') : asset('images/logo.png') }}" alt="" style="width: 56px;"></td>
                                                    <td style="padding: 0 0 0 4px;" class="small">
                                                        <div class="entity">{{ strtoupper($entity?->legal_name ?: $entity?->name) }}</div>
                                                        {{ $entity?->address }}@if ($entity?->city), {{ $entity->city }}@endif @if ($entity?->state) <br>{{ strtoupper($entity->state->name) }}@endif @if ($entity?->pincode), {{ $entity->pincode }}@endif<br>
                                                        @if ($entity?->contact_numbers ?: $entity?->phone) Contact : {{ $entity->contact_numbers ?: $entity->phone }}<br>@endif
                                                        @if ($entity?->udyam_no) UDYAM : {{ $entity->udyam_no }}<br>@endif
                                                        @if ($entity?->gstin) GSTIN/UIN: {{ $entity->gstin }}<br>@endif
                                                        @if ($entity?->state) State Name : {{ $entity->state->name }}, Code : {{ $entity->state->gst_state_code }}<br>@endif
                                                        @if ($entity?->cin) CIN: {{ $entity->cin }}<br>@endif
                                                        @if ($entity?->email) E-Mail : {{ $entity->email }}@endif
                                                    </td>
                                                </tr>
                                            </table>
                                        </td>
                                    </tr>
                                    @foreach (['Consignee (Ship to)' => $consignee, 'Buyer (Bill to)' => $buyer] as $heading => $p)
                                        <tr>
                                            <td class="{{ $loop->first ? 'bb' : '' }}" style="padding: 3px 4px;">
                                                <span class="small">{{ $heading }}</span><br>
                                                <span class="b" style="font-size: 9.4pt;">{{ strtoupper($p['name'] ?? '') }}</span><br>
                                                @foreach ($p['lines'] ?? [] as $line){{ $line }}<br>@endforeach
                                                <table>
                                                    @if ($p['gstin'] ?? null)<tr><td style="padding: 0; width: 28%;">GSTIN/UIN</td><td style="padding: 0;">: {{ $p['gstin'] }}</td></tr>@endif
                                                    @if ($p['pan'] ?? null)<tr><td style="padding: 0;">PAN/IT No</td><td style="padding: 0;">: {{ $p['pan'] }}</td></tr>@endif
                                                    @if ($p['udyam'] ?? null)<tr><td style="padding: 0;">UDYAM</td><td style="padding: 0;">: {{ $p['udyam'] }}</td></tr>@endif
                                                    @if ($p['state'] ?? null)<tr><td style="padding: 0;">State Name</td><td style="padding: 0;">: {{ $p['state'] }}</td></tr>@endif
                                                </table>
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                            <td style="width: 50%; padding: 0;">
                                <table class="grid">
                                    @foreach ($grid as [$l1, $v1, $l2, $v2])
                                        <tr>
                                            <td class="br"><span class="lbl">{{ $l1 }}</span><span class="val">{{ $v1 }}</span></td>
                                            <td><span class="lbl">{{ $l2 }}</span><span class="val">{{ $v2 }}</span></td>
                                        </tr>
                                    @endforeach
                                    <tr>
                                        <td colspan="2" style="border-bottom: 0; height: 60px;"><span class="lbl">Terms of Delivery</span><span class="b" style="white-space: pre-line;">{{ $invoice->terms_of_delivery }}</span></td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>

            {{-- Column headings --}}
            <tr class="items">
                <th style="width: 5%;">Sl<br>No.</th>
                <th style="width: 51%;">Particulars</th>
                <th style="width: 12%;">HSN/SAC</th>
                <th style="width: 10%;">Rate</th>
                <th style="width: 6%;">per</th>
                <th style="width: 16%;">Amount</th>
            </tr>
        </thead>

        <tbody class="items">
            @foreach ($invoice->lines as $line)
                <tr>
                    <td class="col">{{ $loop->iteration }}</td>
                    <td class="col particular">
                        <span class="b">{{ $line->chargeHead?->name ?? $line->narration_text }}</span>
                        @if ($line->chargeHead && $line->narration_text && $line->narration_text !== $line->chargeHead->name)<br><span class="i">{{ $line->narration_text }}</span>@endif
                        @if ($line->details)<br><span class="i" style="white-space: pre-line;">{{ $line->details }}</span>@endif
                    </td>
                    <td class="col">{{ $line->hsn_sac_code }}</td>
                    <td class="col r"></td>
                    <td class="col"></td>
                    <td class="col r b">{{ $money($line->basic_amount) }}</td>
                </tr>
            @endforeach

            {{-- Output tax, as Tally prints it inside the particulars (none under reverse charge, exempt or reimbursement) --}}
            @if ($showTaxRows)
                @foreach ($hasIgst ? ['OUTPUT IGST' => $invoice->igst_total] : ['OUTPUT CGST' => $invoice->cgst_total, 'OUTPUT SGST' => $invoice->sgst_total] as $label => $amount)
                    <tr>
                        <td class="col"></td><td class="col r b">{{ $label }}</td><td class="col"></td><td class="col"></td><td class="col"></td>
                        <td class="col r b">{{ $money($amount) }}</td>
                    </tr>
                @endforeach
            @endif
            @if ((float) $invoice->round_off != 0)
                <tr><td class="col"></td><td class="col r i">Round off</td><td class="col"></td><td class="col"></td><td class="col"></td><td class="col r">{{ $money($invoice->round_off) }}</td></tr>
            @endif
            <tr><td class="col" style="height: 18px;"></td><td class="col"></td><td class="col"></td><td class="col"></td><td class="col"></td><td class="col"></td></tr>
            <tr>
                <td class="col bt bb"></td><td class="col bt bb r">Total</td><td class="col bt bb"></td><td class="col bt bb"></td><td class="col bt bb"></td>
                <td class="col bt bb r b" style="font-size: 10pt;">₹ {{ $money($invoice->grand_total) }}</td>
            </tr>
        </tbody>
    </table>

    {{-- Below the lines: the amount in words, the tax table, declaration, bank and signatures --}}
    <table class="box" style="border-top: 0;">
        <tr>
            <td>
                <span class="small">Amount Chargeable (in words)</span>
                <span class="i small" style="float: right;">E. &amp; O.E</span><br>
                <span class="b">{{ \App\Support\IndianWords::rupees((float) $invoice->grand_total, $invoice->currency?->code ?? 'INR') }}</span>
            </td>
        </tr>

        @if ($process !== 'none')
            <tr>
                <td style="padding: 0;">
                    <table class="bt small">
                        @if ($process === 'exempt' || $taxTotal <= 0)
                            <tr><td></td><td class="bl bb c" style="width: 22%;">Taxable<br>Value</td></tr>
                            @foreach ($byRate as $row)<tr><td></td><td class="bl r">{{ $money($row['taxable']) }}</td></tr>@endforeach
                            <tr><td class="r b bt">Total:</td><td class="bl bt r b">{{ $money($invoice->basic_total) }}</td></tr>
                        @else
                            <tr>
                                <td rowspan="2" style="width: 30%;"></td>
                                <td rowspan="2" class="bl bb c">Taxable<br>Value</td>
                                @if ($hasIgst)
                                    <td colspan="2" class="bl bb c">Integrated Tax</td>
                                @else
                                    <td colspan="2" class="bl bb c">CGST</td><td colspan="2" class="bl bb c">SGST/UTGST</td>
                                @endif
                                <td rowspan="2" class="bl bb c">Total<br>Tax Amount</td>
                            </tr>
                            <tr>
                                @foreach ($hasIgst ? [1] : [1, 2] as $_)<td class="bl bb c">Rate</td><td class="bl bb c">Amount</td>@endforeach
                            </tr>
                            @foreach ($byRate as $row)
                                <tr>
                                    <td></td>
                                    <td class="bl r">{{ $money($row['taxable']) }}</td>
                                    @if ($hasIgst)
                                        <td class="bl c">{{ $pct($row['igst_p']) }}</td><td class="bl r">{{ $money($row['igst']) }}</td>
                                    @else
                                        <td class="bl c">{{ $pct($row['cgst_p']) }}</td><td class="bl r">{{ $money($row['cgst']) }}</td>
                                        <td class="bl c">{{ $pct($row['sgst_p']) }}</td><td class="bl r">{{ $money($row['sgst']) }}</td>
                                    @endif
                                    <td class="bl r">{{ $money($row['cgst'] + $row['sgst'] + $row['igst']) }}</td>
                                </tr>
                            @endforeach
                            <tr class="b">
                                <td class="r bt">Total:</td>
                                <td class="bl bt r">{{ $money($invoice->basic_total) }}</td>
                                @if ($hasIgst)
                                    <td class="bl bt"></td><td class="bl bt r">{{ $money($invoice->igst_total) }}</td>
                                @else
                                    <td class="bl bt"></td><td class="bl bt r">{{ $money($invoice->cgst_total) }}</td>
                                    <td class="bl bt"></td><td class="bl bt r">{{ $money($invoice->sgst_total) }}</td>
                                @endif
                                <td class="bl bt r">{{ $money($taxTotal) }}</td>
                            </tr>
                        @endif
                    </table>
                </td>
            </tr>
            <tr>
                <td class="bt">
                    Tax Amount (in words) : <span class="b">{{ $process === 'exempt' || $taxTotal <= 0 ? 'NIL' : \App\Support\IndianWords::rupees($taxTotal) }}</span>
                    @if ($rcm)<br>Amount of tax subject to Reverse Charge @endif
                </td>
            </tr>
        @endif

        <tr>
            <td style="padding: 0;">
                <table>
                    <tr>
                        <td style="width: 50%;">
                            <table>
                                <tr><td style="padding: 0; width: 40%;">Company's PAN</td><td style="padding: 0;" class="b">: {{ $entity?->pan ?: ($entity?->gstin ? substr($entity->gstin, 2, 10) : '') }}</td></tr>
                            </table>
                            @if ($declaration)
                                <span style="text-decoration: underline;">Declaration</span><br>
                                <span class="small">{{ $declaration }}</span>
                            @endif
                            @if ($invoice->remarks && $invoice->type !== 'tax')<br><span class="small">{{ $invoice->remarks }}</span>@endif
                        </td>
                        <td style="width: 50%;">
                            @php $bank = $entity?->invoiceBank(); @endphp
                            @if ($bank)
                                Company's Bank Details
                                <table>
                                    <tr><td style="padding: 0; width: 34%;">Bank Name</td><td style="padding: 0;" class="b">: {{ $bank->name }}</td></tr>
                                    <tr><td style="padding: 0;">A/c No.</td><td style="padding: 0;" class="b">: {{ $bank->account_number }}</td></tr>
                                    <tr><td style="padding: 0;">Branch &amp; IFS Code</td><td style="padding: 0;" class="b">: {{ strtoupper(trim(($bank->branch ?? '') . ' & ' . ($bank->ifsc ?? ''), ' &')) }}</td></tr>
                                </table>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td class="bt br" style="height: 54px;">Customer's Seal and Signature</td>
                        <td class="bt r">
                            <span class="b">for {{ strtoupper($entity?->legal_name ?: $entity?->name) }}</span>
                            <br><br><br><span class="small">Authorised Signatory</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
    <div class="c small" style="margin-top: 4px;">{{ $entity?->jurisdiction ?: 'SUBJECT TO KOLKATA JURISDICTION' }}</div>
    <div class="c small">This is a Computer Generated Invoice</div>
</div>

@if (! empty($pdf))
    {{-- dompdf counts the pages itself; a browser prints its own page numbers. --}}
    <div style="position: fixed; bottom: -9mm; right: 0;" class="small">Page <span class="pagenum"></span></div>
@endif
</body>
</html>
