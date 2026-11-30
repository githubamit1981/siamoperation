@extends('layouts.print')

@section('title', $quotation->quotation_no)

@section('document')
    @php $entity = $quotation->billingEntity; @endphp

    <div class="doc-head">
        <div>
            <img src="{{ ! empty($pdf) ? public_path('images/logo.png') : asset('images/logo.png') }}" alt="{{ $entity?->name }}">
            <div class="entity-name">{{ $entity?->name }}</div>
            <div class="entity-meta">
                {{ $entity?->address }}@if ($entity?->city), {{ $entity->city }}@endif
                @if ($entity?->pincode) &ndash; {{ $entity->pincode }}@endif<br>
                @if ($entity?->gstin) GSTIN: {{ $entity->gstin }}<br>@endif
                @if ($entity?->cin) CIN: {{ $entity->cin }}<br>@endif
                @if ($entity?->email) {{ $entity->email }}@endif
            </div>
        </div>
        <div class="doc-title">
            <h1>{{ $quotation->direction === 'purchase' ? 'Rate Enquiry' : 'Quotation' }}</h1>
            <div class="num">{{ $quotation->quotation_no }}</div>
            <div class="meta">
                Date: {{ $quotation->quotation_date?->format('d M Y') }}<br>
                @if ($quotation->valid_until)
                    Valid until: {{ $quotation->valid_until->format('d M Y') }}<br>
                @endif
                @if ($quotation->version > 1) Revision {{ $quotation->version }} @endif
            </div>
        </div>
    </div>

    <div class="parties">
        <div class="party">
            <h3>{{ $quotation->direction === 'purchase' ? 'To (transporter)' : 'To (customer)' }}</h3>
            @php $party = $quotation->customer ?? $quotation->vendor; @endphp
            <div class="name">{{ $party?->name ?? '—' }}</div>
            <div>
                {{ $party?->address }}@if ($party?->city)<br>{{ $party->city }}@endif
                @if ($party?->gstin)<br>GSTIN: {{ $party->gstin }}@endif
            </div>
        </div>
        <div class="party">
            <h3>Shipment</h3>
            <div>
                Mode: <strong>{{ \App\Models\Job::OPERATION_TYPES[$quotation->operation_type] ?? $quotation->operation_type }}</strong><br>
                Type: {{ ucfirst($quotation->shipment_type) }}<br>
                @if ($quotation->tradeLane) Lane: {{ $quotation->tradeLane->name }}<br>@endif
                @if ($quotation->loading_point) From: {{ $quotation->loading_point }}<br>@endif
                @if ($quotation->delivery_point) To: {{ $quotation->delivery_point }}<br>@endif
                @if ($quotation->cargo) Cargo: {{ $quotation->cargo->name }}@endif
            </div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 26px;" class="c">#</th>
                <th>Description</th>
                <th style="width: 78px;">Basis</th>
                <th style="width: 52px;" class="r">Qty</th>
                <th style="width: 76px;" class="r">Rate</th>
                <th style="width: 88px;" class="r">Amount</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quotation->lines as $line)
                <tr>
                    <td class="c num">{{ $loop->iteration }}</td>
                    <td>
                        {{ $line->description }}
                        @if ($line->vehicleType)<div style="font-size: 8px; color: #555;">Vehicle: {{ $line->vehicleType->name }}</div>@endif
                    </td>
                    <td>{{ ucfirst(str_replace('_', ' ', $line->basis)) }}</td>
                    <td class="r num">{{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}</td>
                    <td class="r num">{{ \App\Support\Format::money($line->rate) }}</td>
                    <td class="r num">{{ \App\Support\Format::money($line->amount) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr class="grand">
            <td>Total ({{ $quotation->currency?->code }})</td>
            <td class="r num">{{ \App\Support\Format::money($quotation->grand_total) }}</td>
        </tr>
    </table>

    @if ($quotation->terms)
        <div class="terms">
            <h3>Terms &amp; conditions</h3>
            {{ $quotation->terms }}
        </div>
    @endif

    {{-- The customer's answer, on the emailed link only. It never appears on the PDF or the printed page. --}}
    @if (! empty($public))
        <div class="no-print" style="margin: 14px 0; padding: 12px 14px; border: 1px solid var(--line, #cbd5e1); border-radius: 8px;">
            @if (session('success')) <div style="color: #15803d; font-weight: 600;">{{ session('success') }}</div> @endif
            @if (session('error')) <div style="color: #b91c1c; font-weight: 600;">{{ session('error') }}</div> @endif
            @if ($errors->any()) <div style="color: #b91c1c;">{{ $errors->first() }}</div> @endif

            @if (! empty($respondUrl))
                <form method="POST" action="{{ $respondUrl }}">
                    @csrf
                    <div style="font-weight: 700; margin-bottom: 6px;">Your answer</div>
                    <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 8px;">
                        <input type="text" name="name" placeholder="Your name" required maxlength="120" value="{{ old('name') }}" style="padding: 6px 8px; min-width: 220px;">
                        <input type="text" name="reason" placeholder="Reason (needed only if you decline)" maxlength="500" value="{{ old('reason') }}" style="padding: 6px 8px; min-width: 260px; flex: 1;">
                    </div>
                    <button type="submit" name="decision" value="accept" style="padding: 7px 16px; background: #15803d; color: #fff; border: 0; border-radius: 6px; font-weight: 600;">Accept this quotation</button>
                    <button type="submit" name="decision" value="decline" style="padding: 7px 16px; background: #fff; color: #b91c1c; border: 1px solid #b91c1c; border-radius: 6px; font-weight: 600;">Decline</button>
                </form>
            @else
                <div>This quotation is {{ strtolower($quotation->statusLabel()) }}. To discuss it, please contact us.</div>
            @endif
        </div>
    @endif

    <div class="sign">
        <div style="font-size: 10px; color: var(--muted); max-width: 90mm;">
            Rates quoted are subject to the terms above and to the validity date shown.
        </div>
        <div>
            <div class="for" style="margin-bottom: 26px;">For {{ $entity?->name }}</div>
            <div class="line">Authorised signatory</div>
        </div>
    </div>

    <div class="foot">
        {{ $entity?->name }} &middot; {{ $entity?->email }} &middot; generated {{ \App\Support\Format::dt(now(), 'd M Y H:i') }}
    </div>
@endsection
