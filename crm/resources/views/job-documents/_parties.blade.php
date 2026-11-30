{{-- Shipper, consignee and the movement, shared by the shipping documents. Needs $job. --}}
<div class="parties">
    <div class="party">
        <h3>Shipper</h3>
        <div class="name">{{ $job->customer?->name ?? '-' }}</div>
        <div>{{ $job->customer?->address }}@if ($job->customer?->city), {{ $job->customer->city }}@endif @if ($job->customer?->gstin)<br>GSTIN: {{ $job->customer->gstin }}@endif @if ($job->customer?->iec)<br>IEC: {{ $job->customer->iec }}@endif</div>
    </div>
    <div class="party">
        <h3>Consignee</h3>
        <div class="name">{{ $job->consignee?->name ?? 'To order' }}</div>
        <div>{{ $job->consignee?->address }}@if ($job->consignee?->city), {{ $job->consignee->city }}@endif</div>
    </div>
</div>
<table>
    <tr>
        <th style="width: 20%;">Port of loading</th><td>{{ $job->portOfLoading?->name ?? $job->loadingPoint?->name ?? '-' }}</td>
        <th style="width: 20%;">Port of discharge</th><td>{{ $job->portOfDischarge?->name ?? $job->deliveryPoint?->name ?? '-' }}</td>
    </tr>
    <tr>
        @if ($job->operation_type === 'sea')
            <th>Vessel / voyage</th><td>{{ trim(($job->vessel_name ?: '-') . ' / ' . ($job->voyage_no ?: '-')) }}</td>
        @elseif ($job->operation_type === 'air')
            <th>Carrier / flight</th><td>{{ $job->carrier_name ?: '-' }}</td>
        @else
            <th>Carrier</th><td>{{ $job->carrier_name ?: '-' }}</td>
        @endif
        <th>Sailing / departure</th><td>{{ $job->etd ? $job->etd->format('d M Y') : '-' }}</td>
    </tr>
    <tr>
        <th>Invoice / PO</th><td>{{ $job->customer_order_no ?: ($job->po_number ?: '-') }}@if ($job->lc_number) &middot; LC {{ $job->lc_number }}@endif</td>
        <th>Incoterm</th><td>{{ $job->incoterm?->code ?? '-' }}</td>
    </tr>
</table>
