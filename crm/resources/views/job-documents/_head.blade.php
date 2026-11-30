{{-- Letterhead and title block shared by every shipping document. Needs $entity, $job, $label; optional $draft. --}}
<div class="doc-head">
    <div>
        <img src="{{ ! empty($pdf) ? public_path('images/logo.png') : asset('images/logo.png') }}" alt="{{ $entity?->name }}">
        <div class="entity-name">{{ $entity?->name }}</div>
        <div class="entity-meta">
            {{ $entity?->address }}@if ($entity?->city), {{ $entity->city }}@endif
            @if ($entity?->pincode) &ndash; {{ $entity->pincode }}@endif<br>
            @if ($entity?->gstin) GSTIN: {{ $entity->gstin }}<br>@endif
            @if ($entity?->email) {{ $entity->email }}@endif @if ($entity?->phone) &middot; {{ $entity->phone }}@endif
        </div>
    </div>
    <div class="doc-title">
        <h1>{{ $label }}</h1>
        <div class="num">{{ $job->job_no }}</div>
        <div class="meta">Date: {{ now()->format('d M Y') }}@if (! empty($draft))<br><strong style="color: #d3242b;">DRAFT &mdash; not for negotiation</strong>@endif</div>
    </div>
</div>
