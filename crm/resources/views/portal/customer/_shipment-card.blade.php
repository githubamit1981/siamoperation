{{-- One shipment at a glance: route, stage, progress, latest step and a way into tracking. $job (vehicles.milestones, invoices loaded). --}}
@php
    use App\Support\CustomerView;
    $units = $job->vehicles->where('status', '!=', 'cancelled');
    $pct = CustomerView::jobProgress($job);
    $late = $units->filter(fn ($u) => CustomerView::isDelayed($u))->count();
    $last = CustomerView::lastUpdate($job);
    $eta = CustomerView::expectedDelivery($job);
    $stage = CustomerView::stage($job);
    $modeIcon = ['road' => 'truck', 'sea' => 'water', 'air' => 'airplane', 'rail' => 'train-front'][$job->operation_type] ?? 'truck';
    $tone = $late ? 'red' : (in_array($stage, ['delivered', 'paid'], true) ? 'green' : ($stage === 'invoiced' ? 'orange' : 'teal'));
@endphp
<a href="{{ route('portal.track.show', $job->id) }}" class="sc-card text-decoration-none">
    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
        <div>
            <div class="sc-card__no num"><i class="bi bi-{{ $modeIcon }} me-1"></i>{{ $job->job_no }}</div>
            <div class="sc-card__route">{{ $job->loadingPoint?->name ?? '—' }} <i class="bi bi-arrow-right"></i> {{ $job->deliveryPoint?->name ?? '—' }}</div>
        </div>
        <span class="pp-chip pp-chip--{{ $tone }}">{{ $late ? 'Behind schedule' : CustomerView::stageLabel($job) }}</span>
    </div>
    <div class="pp-progress {{ $late ? 'is-late' : ($pct >= 100 ? 'is-done' : '') }}"><span style="width: {{ $pct }}%;"></span></div>
    <div class="d-flex justify-content-between flex-wrap gap-2 mt-2 sc-card__meta">
        <span><i class="bi bi-clock-history"></i> {{ $last ? $last->name . ' · ' . $last->actual_date->format('d M') : 'Booked ' . $job->job_date?->format('d M') }}</span>
        <span>{{ $units->count() }} {{ \Illuminate\Support\Str::plural(\App\Support\UnitLabels::for($job->operation_type)['noun'], $units->count()) }}@if ($eta) · {{ in_array($stage, ['delivered', 'invoiced', 'paid'], true) ? 'delivered' : 'due' }} {{ $eta->format('d M') }}@endif</span>
    </div>
</a>
