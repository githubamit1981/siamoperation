{{--
    A shipment's tracking view: overall stage, the route with each unit's position, and each unit's journey.
    Used inside the portal ($public = false) and on a shared tracking link ($public = true), where it shows the
    movement only: no invoices, order numbers or other account details.
--}}
@php
    use App\Support\CustomerView;
    $labels = \App\Support\UnitLabels::for($job->operation_type);
    $units = $job->vehicles->where('status', '!=', 'cancelled')->values();
    $stage = CustomerView::stage($job);
    $stages = CustomerView::trackerStages($job);
    $stageKeys = array_keys($stages);
    // Invoiced and paid shipments have finished moving: the tracker shows them delivered.
    $current = in_array($stage, ['invoiced', 'paid'], true) ? 'delivered' : $stage;
    $currentIndex = array_search($current, $stageKeys, true);
    $currentIndex = $currentIndex === false ? 0 : $currentIndex;
    $progress = CustomerView::jobProgress($job);
    $eta = CustomerView::expectedDelivery($job);
    $last = CustomerView::lastUpdate($job);
    $lateUnits = $units->filter(fn ($u) => CustomerView::isDelayed($u))->count();
    $modeIcon = ['road' => 'truck', 'sea' => 'water', 'air' => 'airplane', 'rail' => 'train-front'][$job->operation_type] ?? 'truck';
    $stageIcons = ['booked' => 'clipboard-check', 'loading' => 'box-seam', 'in_transit' => $modeIcon, 'at_customs' => 'shield-check', 'delivered' => 'flag'];
    $via = $job->transhipmentPoint?->name;
@endphp

<style>
    .tk-hero { background: linear-gradient(110deg, #0b2a4a, #12406b 60%, #0a5f67); color: #fff; border-radius: 16px; padding: 22px 24px; position: relative; overflow: hidden; }
    .tk-hero h1 { font-size: 1.5rem; font-weight: 800; margin: 0; letter-spacing: -.01em; color: #fff; }
    .tk-hero__route { font-size: 1.02rem; color: #d4e7ee; margin-top: 4px; }
    .tk-hero__meta { display: flex; flex-wrap: wrap; gap: 10px 28px; margin-top: 16px; font-size: .82rem; }
    .tk-hero__meta div span { display: block; color: #9fd7dc; font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; font-weight: 600; }
    .tk-hero__meta div strong { font-size: .98rem; }
    .tk-hero__ring { position: absolute; right: 22px; top: 50%; transform: translateY(-50%); width: 104px; height: 104px; }
    .tk-hero__ring svg { transform: rotate(-90deg); }
    .tk-hero__ring b { position: absolute; inset: 0; display: grid; place-items: center; font-size: 1.35rem; font-weight: 800; }
    .tk-hero__ring small { position: absolute; bottom: 22px; left: 0; right: 0; text-align: center; font-size: .62rem; color: #9fd7dc; letter-spacing: .08em; text-transform: uppercase; }
    @media (max-width: 767px) { .tk-hero__ring { display: none; } }

    .tk-steps { display: flex; justify-content: space-between; position: relative; padding: 6px 4px 0; }
    .tk-steps::before { content: ""; position: absolute; left: var(--tk-edge); right: var(--tk-edge); top: 28px; height: 4px; background: #e5edf1; border-radius: 4px; }
    .tk-steps__fill { position: absolute; left: var(--tk-edge); top: 28px; height: 4px; background: linear-gradient(90deg, #0e7c86, #19a3ad); border-radius: 4px; }
    .tk-step { position: relative; z-index: 1; text-align: center; flex: 1; }
    .tk-step__dot { width: 48px; height: 48px; margin: 0 auto 8px; border-radius: 50%; display: grid; place-items: center; font-size: 1.2rem; background: #fff; border: 3px solid #dbe5ea; color: #9ab0b9; }
    .tk-step.is-done .tk-step__dot { background: #0e7c86; border-color: #0e7c86; color: #fff; }
    .tk-step.is-current .tk-step__dot { background: #fff; border-color: #f28c28; color: #f28c28; box-shadow: 0 0 0 6px rgba(242, 140, 40, .15); }
    .tk-step__label { font-size: .8rem; font-weight: 600; color: #5b7280; }
    .tk-step.is-done .tk-step__label, .tk-step.is-current .tk-step__label { color: #0b2a4a; }

    .tk-route { position: relative; height: 92px; margin: 10px 18px 0; }
    .tk-route__line { position: absolute; left: 0; right: 0; top: 44px; border-top: 3px dashed #b8ccd4; }
    .tk-route__end { position: absolute; top: 34px; transform: translateX(-50%); text-align: center; }
    .tk-route__end i { display: block; width: 22px; height: 22px; border-radius: 50%; background: #0b2a4a; border: 4px solid #fff; box-shadow: 0 0 0 2px #0b2a4a; margin: 0 auto; }
    .tk-route__end span { display: block; margin-top: 8px; font-size: .78rem; font-weight: 700; color: #0b2a4a; white-space: nowrap; }
    .tk-route__end small { display: block; font-size: .68rem; color: #5b7280; font-weight: 500; }
    .tk-route__via i { background: #f28c28; box-shadow: 0 0 0 2px #f28c28; width: 16px; height: 16px; margin-top: 3px; }
    .tk-route__unit { position: absolute; top: 0; transform: translateX(-50%); text-align: center; }
    .tk-route__unit span { display: inline-flex; align-items: center; gap: 4px; background: #0e7c86; color: #fff; border-radius: 8px; padding: 3px 8px; font-size: .7rem; font-weight: 700; white-space: nowrap; box-shadow: 0 3px 8px rgba(11, 42, 74, .2); }
    .tk-route__unit.is-late span { background: #d14b3d; }
    .tk-route__unit.is-done span { background: #1f9d63; }
    .tk-route__unit::after { content: ""; display: block; width: 2px; height: 14px; background: currentColor; color: #0e7c86; margin: 0 auto; }

    .tk-unit { border: 1px solid #dfe8ed; border-radius: 14px; background: #fff; }
    .tk-unit__head { padding: 14px 16px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 8px 16px; align-items: center; border-bottom: 1px solid #eef3f6; }
    .tk-unit__no { font-weight: 800; font-size: 1.02rem; color: #0b2a4a; }
    .tk-tl { list-style: none; margin: 0; padding: 14px 16px 6px 16px; }
    .tk-tl li { position: relative; padding: 0 0 14px 30px; font-size: .86rem; }
    .tk-tl li::before { content: ""; position: absolute; left: 9px; top: 18px; bottom: 0; width: 2px; background: #e5edf1; }
    .tk-tl li:last-child::before { display: none; }
    .tk-tl li.is-done::before { background: #0e7c86; }
    .tk-tl__dot { position: absolute; left: 0; top: 1px; width: 20px; height: 20px; border-radius: 50%; display: grid; place-items: center; font-size: .7rem; background: #fff; border: 2px solid #c9d7de; color: #9ab0b9; }
    .tk-tl li.is-done .tk-tl__dot { background: #0e7c86; border-color: #0e7c86; color: #fff; }
    .tk-tl li.is-next .tk-tl__dot { border-color: #f28c28; color: #f28c28; }
    .tk-tl li.is-late .tk-tl__dot { border-color: #d14b3d; color: #d14b3d; }
    .tk-tl__name { font-weight: 600; color: #10283a; }
    .tk-tl li:not(.is-done) .tk-tl__name { color: #5b7280; font-weight: 500; }
    .tk-tl__when { font-size: .76rem; color: #5b7280; }
</style>

{{-- the headline --}}
<div class="tk-hero mb-3">
    <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
        <span class="pp-chip" style="background: rgba(255,255,255,.14); color: #fff;"><i class="bi bi-{{ $modeIcon }}"></i> {{ ucfirst($job->operation_type) }} &middot; {{ ucfirst($job->shipment_type) }}</span>
        <span class="pp-chip" style="background: {{ $lateUnits ? '#d14b3d' : '#f28c28' }}; color: #fff;">{{ $lateUnits ? 'Behind schedule' : CustomerView::stageLabel($job) }}</span>
    </div>
    <h1 class="num">{{ $job->job_no }}</h1>
    <div class="tk-hero__route">{{ $job->loadingPoint?->name ?? 'Origin' }} <i class="bi bi-arrow-right mx-1"></i> {{ $job->deliveryPoint?->name ?? 'Destination' }}</div>
    <div class="tk-hero__meta">
        <div><span>{{ in_array($current, ['delivered'], true) ? 'Delivered' : 'Expected delivery' }}</span><strong>{{ $eta ? $eta->format('d M Y') : '—' }}</strong></div>
        <div><span>Last update</span><strong>{{ $last ? $last->name . ', ' . $last->actual_date->format('d M') . ($last->actual_time ? ' ' . substr((string) $last->actual_time, 0, 5) : '') : 'Booked' }}</strong></div>
        <div><span>{{ ucfirst($labels['plural']) }}</span><strong>{{ $units->count() }}@if ($lateUnits) <span class="d-inline" style="color:#ffb3a8; font-size:.8rem; text-transform:none; letter-spacing:0;">({{ $lateUnits }} late)</span>@endif</strong></div>
    </div>
    <div class="tk-hero__ring" aria-label="{{ $progress }}% complete">
        <svg width="104" height="104"><circle cx="52" cy="52" r="44" stroke="rgba(255,255,255,.18)" stroke-width="9" fill="none"/>
            <circle cx="52" cy="52" r="44" stroke="#f28c28" stroke-width="9" fill="none" stroke-linecap="round" stroke-dasharray="{{ round(2 * M_PI * 44, 1) }}" stroke-dashoffset="{{ round(2 * M_PI * 44 * (1 - $progress / 100), 1) }}"/></svg>
        <b>{{ $progress }}%</b><small>complete</small>
    </div>
</div>

{{-- stage tracker --}}
<div class="card mb-3">
    <div class="card-body pb-3">
        @php $fill = count($stageKeys) > 1 ? $currentIndex / (count($stageKeys) - 1) : 0; @endphp
        <div class="tk-steps" style="--tk-edge: calc((100% - 8px) / {{ max(1, count($stageKeys)) * 2 }} + 4px);">
            <div class="tk-steps__fill" style="width: calc((100% - 2 * var(--tk-edge)) * {{ $fill }});"></div>
            @foreach ($stages as $key => $label)
                @php $i = array_search($key, $stageKeys, true); @endphp
                <div class="tk-step {{ $i < $currentIndex || $current === 'delivered' ? 'is-done' : ($i === $currentIndex ? 'is-current' : '') }}">
                    <div class="tk-step__dot"><i class="bi bi-{{ $i < $currentIndex || $current === 'delivered' ? 'check-lg' : $stageIcons[$key] }}"></i></div>
                    <div class="tk-step__label">{{ $label }}</div>
                </div>
            @endforeach
        </div>
    </div>
</div>

{{-- the route, with each unit placed by how far along it is --}}
@if ($units->isNotEmpty())
    <div class="card mb-3">
        <div class="card-header"><h2><i class="bi bi-signpost-split me-1"></i> Route</h2><span class="text-muted-2" style="font-size:.78rem;">Each {{ $labels['noun'] }} is placed by how far along its journey it is</span></div>
        <div class="card-body">
            @php
                // Units at about the same point are stacked one above the other so each label shows;
                // a long rake or a full vessel shows its first few, then a count.
                $shown = $units->take(8);
                $rows = [];
                $placed = $shown->map(function ($unit) use (&$rows) {
                    $p = CustomerView::progress($unit)['pct'];
                    $bucket = (int) round(max(4, min(96, $p)) / 12);
                    $row = $rows[$bucket] = ($rows[$bucket] ?? -1) + 1;

                    return [$unit, $p, $row];
                });
                $lift = (max($rows ?: [0]) ) * 28;
            @endphp
            <div class="tk-route" style="height: {{ 92 + $lift }}px;">
                <div class="tk-route__line" style="top: {{ 44 + $lift }}px;"></div>
                <div class="tk-route__end" style="left: 0%; top: {{ 34 + $lift }}px;"><i></i><span>{{ $job->loadingPoint?->name ?? 'Origin' }}</span><small>Origin</small></div>
                @if ($via)<div class="tk-route__end tk-route__via" style="left: 50%; top: {{ 34 + $lift }}px;"><i></i><span>{{ $via }}</span><small>Via</small></div>@endif
                <div class="tk-route__end" style="left: 100%; top: {{ 34 + $lift }}px;"><i></i><span>{{ $job->deliveryPoint?->name ?? 'Destination' }}</span><small>Destination</small></div>
                @foreach ($placed as [$unit, $p, $row])
                    @php $late = CustomerView::isDelayed($unit); @endphp
                    <div class="tk-route__unit {{ $late ? 'is-late' : ($p >= 100 ? 'is-done' : '') }}" style="left: {{ max(4, min(96, $p)) }}%; top: {{ $lift - $row * 28 }}px;"
                         title="{{ $unit->vehicle_no }}: {{ $p }}%">
                        <span><i class="bi bi-{{ $modeIcon }}"></i> {{ $unit->vehicle_no }}</span>
                    </div>
                @endforeach
            </div>
            @if ($units->count() > $shown->count())
                <div class="text-muted-2 text-center mt-2" style="font-size:.78rem;">and {{ $units->count() - $shown->count() }} more; every {{ $labels['noun'] }} is listed below</div>
            @endif
        </div>
    </div>
@endif

{{-- every unit's journey --}}
<div class="row g-3">
    @forelse ($units as $unit)
        @php
            $p = CustomerView::progress($unit);
            $lateSteps = CustomerView::overdueSteps($unit);
            $next = CustomerView::nextStep($unit);
            $lastStep = CustomerView::lastStep($unit);
        @endphp
        <div class="col-lg-6">
            <div class="tk-unit h-100">
                <div class="tk-unit__head">
                    <div>
                        <div class="tk-unit__no num"><i class="bi bi-{{ $modeIcon }} me-1" style="color:#0e7c86;"></i>{{ $unit->displayVehicleNo() }}</div>
                        <div class="text-muted-2" style="font-size:.76rem;">
                            {{ $unit->vehicleType?->name ?? $unit->vehicle_size }}@if (! $public && $unit->lr_no) &middot; LR {{ $unit->lr_no }}@endif
                        </div>
                    </div>
                    <div class="text-end">
                        @if ($unit->status === 'delivered')<span class="pp-chip pp-chip--green"><i class="bi bi-check-circle"></i> Delivered</span>
                        @elseif ($lateSteps->isNotEmpty())<span class="pp-chip pp-chip--red"><i class="bi bi-hourglass-split"></i> Behind schedule</span>
                        @else<span class="pp-chip pp-chip--teal">{{ ucfirst(str_replace('_', ' ', $unit->status)) }}</span>@endif
                    </div>
                    <div class="w-100">
                        <div class="d-flex justify-content-between" style="font-size:.74rem; color:#5b7280;"><span>{{ $p['done'] }} of {{ $p['total'] }} steps</span><span>{{ $p['pct'] }}%</span></div>
                        <div class="pp-progress mt-1 {{ $unit->status === 'delivered' ? 'is-done' : ($lateSteps->isNotEmpty() ? 'is-late' : '') }}"><span style="width: {{ $p['pct'] }}%;"></span></div>
                        <div class="d-flex flex-wrap gap-3 mt-2" style="font-size:.78rem;">
                            @if ($lastStep)<span><span class="text-muted-2">Now:</span> <strong>{{ $lastStep->name }}</strong> <span class="text-muted-2">{{ $lastStep->actual_date->format('d M') }}</span></span>@endif
                            @if ($next && $unit->status !== 'delivered')<span><span class="text-muted-2">Next:</span> {{ $next->name }}@if ($next->planned_date) <span class="{{ $lateSteps->contains('id', $next->id) ? 'text-danger fw-semibold' : 'text-muted-2' }}">due {{ $next->planned_date->format('d M') }}</span>@endif</span>@endif
                        </div>
                    </div>
                </div>
                <ol class="tk-tl">
                    @foreach ($unit->milestones->sortBy('sequence') as $step)
                        @php $isLate = $lateSteps->contains('id', $step->id); @endphp
                        <li class="{{ $step->actual_date ? 'is-done' : ($isLate ? 'is-late' : ($next && $next->id === $step->id ? 'is-next' : '')) }}">
                            <span class="tk-tl__dot"><i class="bi bi-{{ $step->actual_date ? 'check-lg' : ($isLate ? 'exclamation' : 'circle-fill') }}" style="{{ $step->actual_date || $isLate ? '' : 'font-size:.4rem;' }}"></i></span>
                            <div class="tk-tl__name">{{ $step->name }}</div>
                            <div class="tk-tl__when">
                                @if ($step->actual_date)
                                    {{ $step->actual_date->format('d M Y') }}@if ($step->actual_time) {{ substr((string) $step->actual_time, 0, 5) }}@endif
                                    @if ($step->location) &middot; <i class="bi bi-geo-alt"></i> {{ $step->location->name }}@endif
                                @elseif ($step->planned_date)
                                    <span class="{{ $isLate ? 'text-danger fw-semibold' : '' }}">{{ $isLate ? 'Was due' : 'Planned' }} {{ $step->planned_date->format('d M Y') }}</span>
                                @else
                                    <span>Pending</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
                @if ($unit->pod_received_at)
                    <div class="px-3 pb-3" style="font-size:.8rem;">
                        <i class="bi bi-patch-check-fill text-success"></i> Received by {{ $unit->pod_received_by }} on {{ \App\Support\Format::dt($unit->pod_received_at, 'd M Y, H:i') }}
                        &middot; {{ ['ok' => 'in good order', 'shortage' => 'shortage noted', 'damage' => 'damage noted'][$unit->pod_condition] ?? '' }}
                    </div>
                @endif
            </div>
        </div>
    @empty
        <div class="col-12"><div class="card"><div class="card-body text-muted-2">No {{ $labels['noun'] }} has been placed on this shipment yet; tracking starts when one is.</div></div></div>
    @endforelse
</div>
