@extends('layouts.print')

@section('title', $invoice->isIssued() || $invoice->status === 'cancelled' ? $invoice->invoice_no : 'Draft invoice')

@section('document')
    @include('invoices._draft-mark')
    @php
        $entity = $invoice->billingEntity;
        $customer = $invoice->customer;
        $driver = app(\App\Services\Tax\TaxRegimeManager::class)->driverFor($entity);
        $context = app(\App\Services\Tax\TaxRegimeManager::class)
            ->contextFor($entity, $customer, $invoice->is_export, $invoice->is_lut, ! $invoice->is_zero_rated && $invoice->is_export);
        $declaration = $driver->invoiceDeclaration($context);
        if ($declaration && $invoice->is_zero_rated && $invoice->lut_no) {
            $declaration = rtrim($declaration, '.') . '. LUT No. ' . $invoice->lut_no . '.';
        }
        $titles = ['tax' => 'Tax Invoice', 'proforma' => 'Proforma Invoice', 'credit_note' => 'Credit Note', 'debit_note' => 'Debit Note'];
        $hasIgst = (float) $invoice->igst_total > 0;
    @endphp

    <div class="doc-head">
        <div>
            {{-- dompdf reads the file from disk; a browser loads it by URL. --}}
            <img src="{{ ! empty($pdf) ? public_path('images/logo.png') : asset('images/logo.png') }}" alt="{{ $entity?->name }}">
            <div class="entity-name">{{ $entity?->name }}</div>
            <div class="entity-meta">
                {{ $entity?->address }}@if ($entity?->city), {{ $entity->city }}@endif
                @if ($entity?->pincode) &ndash; {{ $entity->pincode }}@endif<br>
                @if ($entity?->gstin) <strong>GSTIN: {{ $entity->gstin }}</strong><br>@endif
                @if ($entity?->cin) CIN: {{ $entity->cin }}<br>@endif
                @if ($entity?->email) {{ $entity->email }}@endif
            </div>
        </div>
        <div class="doc-title">
            <h1>{{ $titles[$invoice->type] ?? 'Invoice' }}</h1>
            <div class="num">{{ $invoice->isIssued() || $invoice->status === 'cancelled' ? $invoice->invoice_no : 'DRAFT' }}</div>
            <div class="meta">
                Date: {{ $invoice->invoice_date?->format('d M Y') }}<br>
                @if ($invoice->due_date) Due: {{ $invoice->due_date->format('d M Y') }}<br>@endif
                @if ($invoice->job) Job: {{ $invoice->job->job_no }}@endif
                @if ($invoice->irn)<br>IRN: <span style="word-break: break-all;">{{ $invoice->irn }}</span>@if ($invoice->irn_ack_no)<br>Ack No: {{ $invoice->irn_ack_no }}@if ($invoice->irn_ack_on) dt. {{ $invoice->irn_ack_on->format('d M Y') }}@endif @endif @endif
            </div>
        </div>
    </div>

    <div class="parties">
        <div class="party">
            <h3>Bill to</h3>
            <div class="name">{{ $customer?->name }}</div>
            <div>
                {{ $customer?->address }}@if ($customer?->city)<br>{{ $customer->city }}@endif
                @if ($customer?->gstin)<br><strong>GSTIN: {{ $customer->gstin }}</strong>@endif
                @if ($customer?->pan)<br>PAN: {{ $customer->pan }}@endif
                @if ($customer?->udyam_no)<br>UDYAM: {{ $customer->udyam_no }}@if ($customer->msme_category) ({{ ucfirst($customer->msme_category) }})@endif @endif
            </div>
        </div>
        <div class="party">
            <h3>Supply details</h3>
            <div>
                Place of supply: <strong>{{ $invoice->place_of_supply ?? 'Outside India' }}</strong><br>
                @if ($invoice->job)
                    Movement: {{ ucfirst($invoice->job->shipment_type) }} &middot; {{ $invoice->job->modeLabel() }}<br>
                    @if ($invoice->job->sb_no) S.B. No: {{ $invoice->job->sb_no }}<br>@endif
                    @if ($invoice->job->be_no) B.E. No: {{ $invoice->job->be_no }}<br>@endif
                @endif
                Currency: {{ $invoice->currency?->code ?? 'INR' }}
                @if ((float) $invoice->exchange_rate != 1)
                    &middot; Rate: {{ rtrim(rtrim(number_format((float) $invoice->exchange_rate, 6), '0'), '.') }}
                @endif
            </div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 24px;" class="c">#</th>
                <th>Narration</th>
                <th style="width: 58px;">HSN/SAC</th>
                <th style="width: 40px;" class="r">Qty</th>
                <th style="width: 66px;" class="r">Rate</th>
                <th style="width: 74px;" class="r">Basic</th>
                @if ($hasIgst)
                    <th style="width: 74px;" class="r">IGST</th>
                @else
                    <th style="width: 62px;" class="r">CGST</th>
                    <th style="width: 62px;" class="r">SGST</th>
                @endif
                <th style="width: 80px;" class="r">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->lines as $line)
                <tr>
                    <td class="c num">{{ $loop->iteration }}</td>
                    <td>
                        {{ $line->narration_text }}
                        @if ($line->is_rcm)
                            <br><span style="font-size: 9px; color: var(--muted);">Tax payable under reverse charge</span>
                        @endif
                    </td>
                    <td class="num">{{ $line->hsn_sac_code ?? '—' }}</td>
                    <td class="r num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</td>
                    <td class="r num">{{ \App\Support\Format::money($line->rate) }}</td>
                    <td class="r num">{{ \App\Support\Format::money($line->basic_amount) }}</td>
                    @if ($hasIgst)
                        <td class="r num">
                            {{ \App\Support\Format::money($line->igst_amount) }}
                            <br><span style="font-size: 9px; color: var(--muted);">{{ rtrim(rtrim(number_format((float) $line->igst_percent, 2), '0'), '.') }}%</span>
                        </td>
                    @else
                        <td class="r num">
                            {{ \App\Support\Format::money($line->cgst_amount) }}
                            <br><span style="font-size: 9px; color: var(--muted);">{{ rtrim(rtrim(number_format((float) $line->cgst_percent, 2), '0'), '.') }}%</span>
                        </td>
                        <td class="r num">
                            {{ \App\Support\Format::money($line->sgst_amount) }}
                            <br><span style="font-size: 9px; color: var(--muted);">{{ rtrim(rtrim(number_format((float) $line->sgst_percent, 2), '0'), '.') }}%</span>
                        </td>
                    @endif
                    <td class="r num">{{ \App\Support\Format::money($line->total_value) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5" class="r">Total</td>
                <td class="r num">{{ \App\Support\Format::money($invoice->basic_total) }}</td>
                @if ($hasIgst)
                    <td class="r num">{{ \App\Support\Format::money($invoice->igst_total) }}</td>
                @else
                    <td class="r num">{{ \App\Support\Format::money($invoice->cgst_total) }}</td>
                    <td class="r num">{{ \App\Support\Format::money($invoice->sgst_total) }}</td>
                @endif
                <td class="r num">{{ \App\Support\Format::money($invoice->grand_total) }}</td>
            </tr>
        </tfoot>
    </table>

    <table class="totals">
        <tr><td>Taxable value</td><td class="r num">{{ \App\Support\Format::money($invoice->basic_total) }}</td></tr>
        @if ($hasIgst)
            <tr><td>IGST</td><td class="r num">{{ \App\Support\Format::money($invoice->igst_total) }}</td></tr>
        @else
            <tr><td>CGST</td><td class="r num">{{ \App\Support\Format::money($invoice->cgst_total) }}</td></tr>
            <tr><td>SGST</td><td class="r num">{{ \App\Support\Format::money($invoice->sgst_total) }}</td></tr>
        @endif
        @if ((float) $invoice->round_off != 0)
            <tr><td>Round off</td><td class="r num">{{ \App\Support\Format::money($invoice->round_off) }}</td></tr>
        @endif
        <tr class="grand">
            <td>Amount payable ({{ $invoice->currency?->code ?? 'INR' }})</td>
            <td class="r num">{{ \App\Support\Format::money($invoice->grand_total) }}</td>
        </tr>
    </table>

    @if ($declaration)
        <div class="note"><strong>Declaration:</strong> {{ $declaration }}</div>
    @endif

    @if ($invoice->lines->contains('is_rcm', true))
        <div class="note">
            <strong>Reverse charge:</strong> tax on the marked lines is payable by the recipient
            under the reverse charge mechanism, and is not included in the amount payable above.
        </div>
    @endif

    @php $bank = $entity?->invoiceBank(); @endphp
    @if ($bank)
        <div class="bank">
            <h3>Bank details</h3>
            {{ $bank->name }}@if ($bank->branch), {{ $bank->branch }}@endif<br>
            @if ($bank->account_name) A/c name: {{ $bank->account_name }}<br>@endif
            @if ($bank->account_number) A/c no: {{ $bank->account_number }}@endif
            @if ($bank->ifsc) &middot; IFSC: {{ $bank->ifsc }}@endif
            @if ($bank->swift) &middot; SWIFT: {{ $bank->swift }}@endif
        </div>
    @endif

    @if ($entity?->invoice_footer)
        <div class="terms">{{ $entity->invoice_footer }}</div>
    @endif

    <div class="sign">
        <div style="font-size: 10px; color: var(--muted); max-width: 90mm;">
            Certified that the particulars given above are true and correct.
            @if ($invoice->status === 'cancelled')
                <br><strong style="color: var(--red);">CANCELLED — {{ $invoice->cancellation_reason }}</strong>
            @endif
        </div>
        <div>
            <div class="for" style="margin-bottom: 26px;">For {{ $entity?->name }}</div>
            <div class="line">Authorised signatory</div>
        </div>
    </div>

    <div class="foot">
        {{ $entity?->name }} &middot; {{ $entity?->email }} &middot; this is a computer-generated document
    </div>
@endsection
