{{-- The job's units (trucks, containers, consignments) as compact rows: where each one is (last step, next step and when
     it is due), a one-click "next step done", and the full timeline folded away. Filters by where the units are. --}}
@php
    $units = $job->vehicles;
    $groupOf = fn ($v) => collect(\App\Services\Jobs\JobOverview::GROUPS)->search(fn ($statuses) => in_array($v->status, $statuses, true)) ?: 'other';
    $noun = \App\Support\UnitLabels::for($job->operation_type);
    $groupLabels = ['road' => $job->operation_type === 'road' ? 'On the road' : 'Moving', 'plant' => $job->operation_type === 'road' ? 'At plant' : 'Not moved yet', 'delivered' => 'Delivered'];
@endphp

@if ($units->count() > 1)
    <div class="d-flex flex-wrap gap-2 mb-2" role="group" aria-label="Show {{ $noun['plural'] }}" data-unit-filter>
        <button type="button" class="btn btn-sm btn-primary" data-filter="all">All <span class="badge-soft badge-grey ms-1">{{ $units->count() }}</span></button>
        @foreach ($groupLabels as $key => $label)
            @php $n = $units->filter(fn ($v) => $groupOf($v) === $key)->count(); @endphp
            @if ($n)
                <button type="button" class="btn btn-sm btn-outline-secondary" data-filter="{{ $key }}">{{ $label }} <span class="badge-soft badge-grey ms-1">{{ $n }}</span></button>
            @endif
        @endforeach
    </div>
@endif

@forelse ($units as $vehicle)
    @php
        $next = \App\Services\Jobs\JobOverview::nextOf($vehicle);
        $last = \App\Services\Jobs\JobOverview::lastOf($vehicle);
        $doneCount = $vehicle->milestones->where('is_completed', true)->count();
        $total = $vehicle->milestones->count();
        $lrOfVehicle = $vehicle->lr_no ? $lrs->firstWhere('lr_no', $vehicle->lr_no) : null;
        $needsRef = $next && $next['milestone']->templateItem?->captures_reference;
    @endphp
    <div class="card mb-2 unit-row" id="unit-{{ $vehicle->id }}" data-group="{{ $groupOf($vehicle) }}">
        <div class="card-body py-2">
            <div class="row g-2 align-items-center">
                {{-- Which unit --}}
                <div class="col-12 col-lg-4">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <span class="num fw-650" style="font-size: 1.02rem;">{{ $vehicle->displayVehicleNo() }}</span>
                        <span class="badge-soft badge-{{ \App\Support\Format::statusTone($vehicle->status) }}">{{ ucfirst(str_replace('_', ' ', $vehicle->status)) }}</span>
                    </div>
                    <div class="text-muted-2" style="font-size: .76rem;">
                        @if ($job->operation_type === 'road'){{ $vehicle->vehicleType?->name ?? 'Type not set' }}@else{{ $vehicle->vehicle_size ?: 'Type not set' }}@if ($vehicle->seal_no) · seal {{ $vehicle->seal_no }}@endif @endif
                        @if ($vehicle->transporter) · {{ $vehicle->transporter->name }} @endif
                        @if ($vehicle->driver_name) · {{ $vehicle->driver_name }}@if ($vehicle->driver_mobile) (<a href="tel:{{ $vehicle->driver_mobile }}">{{ $vehicle->driver_mobile }}</a>)@endif @endif
                        @if ($vehicle->lr_no) · @if ($lrOfVehicle)<a href="{{ route('lr.show', $lrOfVehicle) }}">LR {{ $vehicle->lr_no }}</a>@else LR {{ $vehicle->lr_no }}@endif @endif
                    </div>
                </div>

                {{-- Where it is --}}
                <div class="col-12 col-md-7 col-lg-4" style="font-size: .84rem;">
                    @if ($total)
                        <div class="text-muted-2"><i class="bi bi-check2 me-1" aria-hidden="true"></i>
                            @if ($last) {{ $last->name }} · @shortdate($last->actual_date)@if ($last->actual_time) {{ \Illuminate\Support\Str::of($last->actual_time)->substr(0, 5) }}@endif
                            @else nothing recorded yet @endif
                        </div>
                        @if ($next)
                            <div class="{{ $next['overdue'] ? 'text-danger fw-650' : '' }}">
                                <i class="bi bi-{{ $next['overdue'] ? 'exclamation-circle' : 'arrow-right-circle' }} me-1" aria-hidden="true"></i>
                                Next: {{ $next['milestone']->name }}@if ($next['milestone']->planned_date) · {{ $next['overdue'] ? 'was due' : 'due' }} @shortdate($next['milestone']->planned_date)@endif
                                @if ($next['overdue'])<span class="visually-hidden">(overdue)</span>@endif
                            </div>
                        @else
                            <div class="text-success"><i class="bi bi-flag-fill me-1" aria-hidden="true"></i> All steps recorded</div>
                        @endif
                        <div class="progress progress-slim mt-1" style="max-width: 220px;" role="progressbar" aria-valuenow="{{ $doneCount }}" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-label="{{ $doneCount }} of {{ $total }} steps">
                            <div class="progress-bar" style="width: {{ $total ? round($doneCount / $total * 100) : 0 }}%"></div>
                        </div>
                    @else
                        <span class="text-muted-2">No milestone chain applied: set a trade lane on the job.</span>
                    @endif
                </div>

                {{-- What to do --}}
                <div class="col-12 col-md-5 col-lg-4">
                    <div class="d-flex gap-1 flex-wrap justify-content-md-end">
                        @can('milestones.edit')
                            @if ($next && ! $job->isClosed())
                                @if ($needsRef)
                                    <a href="{{ route('milestones.vehicle', $vehicle) }}" class="btn btn-sm btn-primary unit-next" title="Needs its {{ $next['milestone']->templateItem->reference_label ?: 'reference' }}">
                                        <i class="bi bi-pencil-square me-1" aria-hidden="true"></i> Record {{ $next['milestone']->name }}
                                    </a>
                                @else
                                    <form method="POST" action="{{ route('milestones.done', $next['milestone']) }}"
                                          data-confirm="Record &quot;{{ $next['milestone']->name }}&quot; for {{ $vehicle->displayVehicleNo() }} as done now?">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-primary unit-next" aria-label="Record {{ $next['milestone']->name }} for {{ $vehicle->displayVehicleNo() }} as done now">
                                            <i class="bi bi-check-lg me-1" aria-hidden="true"></i> {{ $next['milestone']->name }} done
                                        </button>
                                    </form>
                                @endif
                            @endif
                            <a href="{{ route('milestones.vehicle', $vehicle) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-geo-alt me-1" aria-hidden="true"></i> Update</a>
                        @endcan
                        @include('partials.email-menu', ['context' => 'vehicle', 'model' => $vehicle, 'size' => 'btn-sm', 'label' => 'Tell customer'])
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More for {{ $vehicle->displayVehicleNo() }}" title="More">
                                <i class="bi bi-three-dots" aria-hidden="true"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end">
                                @can('vehicles.edit')
                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#pod-{{ $vehicle->id }}"><i class="bi bi-patch-check me-2" aria-hidden="true"></i> Delivery proof</button>
                                    <a href="{{ route('vehicles.edit', $vehicle) }}" class="dropdown-item"><i class="bi bi-pencil me-2" aria-hidden="true"></i> Edit {{ $noun['noun'] }}</a>
                                @endcan
                                @if ($lrOfVehicle)
                                    <a href="{{ route('lr.show', $lrOfVehicle) }}" class="dropdown-item"><i class="bi bi-receipt me-2" aria-hidden="true"></i> Open LR {{ $vehicle->lr_no }}</a>
                                    <a href="{{ route('lr.print', $lrOfVehicle) }}" target="_blank" class="dropdown-item"><i class="bi bi-printer me-2" aria-hidden="true"></i> Print LR</a>
                                    <a data-download href="{{ route('lr.pdf', $lrOfVehicle) }}" class="dropdown-item"><i class="bi bi-file-earmark-pdf me-2" aria-hidden="true"></i> LR as PDF</a>
                                    @can('lr.edit')
                                        @if ($lrOfVehicle->status !== 'cancelled')<a href="{{ route('lr.edit', $lrOfVehicle) }}" class="dropdown-item"><i class="bi bi-pencil-square me-2" aria-hidden="true"></i> Edit LR</a>@endif
                                        <a href="{{ route('jobs.lr-payment', [$job, $lrOfVehicle]) }}" class="dropdown-item"><i class="bi bi-currency-rupee me-2" aria-hidden="true"></i> Cost &amp; sell</a>
                                    @endcan
                                @endif
                                @if ($vehicle->detention)
                                    @can('detention.view')<a href="{{ route('detention.show', $vehicle->detention) }}" class="dropdown-item"><i class="bi bi-hourglass-split me-2" aria-hidden="true"></i> Detention detail</a>@endcan
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @if ($vehicle->pod_received_at)
                <div class="mt-2 d-flex flex-wrap gap-2 align-items-center" style="font-size: .8rem;">
                    <span class="badge-soft badge-{{ $vehicle->pod_condition === 'ok' ? 'green' : 'red' }}">{{ ['ok' => 'Received in good order', 'shortage' => 'Shortage', 'damage' => 'Damage'][$vehicle->pod_condition] ?? 'Received' }}</span>
                    <span>by <strong>{{ $vehicle->pod_received_by }}</strong>, {{ \App\Support\Format::dt($vehicle->pod_received_at, 'd M Y, H:i') }}</span>
                    @if ($vehicle->pod_note)<span class="text-muted-2">— {{ $vehicle->pod_note }}</span>@endif
                </div>
            @endif

            {{-- The whole chain, folded away; detention appears once it applies. --}}
            @if ($total)
                <details class="unit-timeline mt-2">
                    <summary class="text-muted-2" style="font-size: .8rem;">
                        @if ($doneCount === $total && $last)
                            <i class="bi bi-check2-all text-success me-1" aria-hidden="true"></i>All {{ $total }} milestones done · last @shortdate($last->actual_date) · show
                        @else
                            All milestones ({{ $doneCount }} of {{ $total }} done)
                        @endif
                        @if ($vehicle->detention) · detention ₹ @money($vehicle->detention->billable_total)@endif
                    </summary>
                    <div class="row g-3 mt-1">
                        <div class="{{ $vehicle->detention ? 'col-lg-7' : 'col-12' }}">
                            <div class="milestone-track">
                                @foreach ($vehicle->milestones as $milestone)
                                    @php
                                        $isNext = $next && $next['milestone']->id === $milestone->id;
                                        $state = $milestone->is_completed ? 'done' : ($vehicle->isSkipped($milestone) ? 'skipped' : ($isNext ? ($next['overdue'] ? 'overdue' : 'current') : ''));
                                    @endphp
                                    <div class="milestone-step {{ $state }}">
                                        <div class="d-flex justify-content-between align-items-start gap-2">
                                            <div>
                                                <div class="ms-name">{{ $milestone->name }}</div>
                                                <div class="ms-meta">
                                                    @if ($milestone->actual_date)
                                                        Actual @shortdate($milestone->actual_date)@if ($milestone->actual_time) at {{ \Illuminate\Support\Str::of($milestone->actual_time)->substr(0, 5) }}@endif
                                                        @if ($milestone->reference_no) · Ref {{ $milestone->reference_no }} @endif
                                                        @if ($milestone->remarks) · {{ $milestone->remarks }} @endif
                                                        @if ($milestone->enteredAfterTheFact())
                                                            · <span class="text-muted-2" title="Recorded on @shortdate($milestone->created_at), after it happened, so there is no plan to measure it against">entered after the fact</span>
                                                        @elseif (($delay = $milestone->delayDays()) !== null && $delay !== 0)
                                                            · <span class="{{ $delay > 0 ? 'text-danger' : 'text-success' }}">{{ $delay > 0 ? "{$delay}d late" : abs($delay) . 'd early' }}</span>
                                                        @endif
                                                    @elseif ($vehicle->isSkipped($milestone))
                                                        Not recorded
                                                    @elseif ($milestone->planned_date)
                                                        Planned @shortdate($milestone->planned_date)@if ($isNext && $next['overdue']) · <span class="text-danger">overdue</span>@endif
                                                    @else
                                                        Not scheduled
                                                    @endif
                                                </div>
                                            </div>
                                            @if ($milestone->templateItem?->is_detention_start)
                                                <span class="badge-soft badge-amber">Detention starts</span>
                                            @elseif ($milestone->templateItem?->is_detention_end)
                                                <span class="badge-soft badge-amber">Detention ends</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @if ($vehicle->detention)
                            @php $d = $vehicle->detention; @endphp
                            <div class="col-lg-5">
                                <div class="form-section mb-0">
                                    <h6><i class="bi bi-hourglass-split" aria-hidden="true"></i> Detention</h6>
                                    <div class="text-muted-2 mb-2" style="font-size: .76rem;">{{ str_replace('_', ' ', $d->clock_start_code) }} @shortdate($d->clock_start_date) → {{ str_replace('_', ' ', $d->clock_end_code) }} @shortdate($d->clock_end_date)</div>
                                    <table class="table table-sm mb-0">
                                        <tbody>
                                            <tr><td class="text-muted-2">Days (free / chargeable)</td><td class="text-end num">{{ $d->total_days }} ({{ $d->billable_free_days }} / {{ $d->billable_chargeable_days }})</td></tr>
                                            <tr><td class="text-muted-2">Billable to customer</td><td class="text-end num fw-650">₹ @money($d->billable_total)</td></tr>
                                            <tr><td class="text-muted-2">Payable to transporter</td><td class="text-end num">₹ @money($d->payable_total)</td></tr>
                                            <tr><td class="text-muted-2">Margin</td><td class="text-end num fw-650 {{ $d->detention_margin < 0 ? 'text-danger' : 'text-success' }}">₹ @money($d->detention_margin)</td></tr>
                                        </tbody>
                                    </table>
                                    @if ($d->is_overridden)<div class="mt-2"><span class="badge-soft badge-purple">Manually overridden</span></div>@endif
                                </div>
                            </div>
                        @endif
                    </div>
                </details>
            @endif
        </div>
    </div>

    @can('vehicles.edit')
        <div class="modal fade" id="pod-{{ $vehicle->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form class="modal-content" method="POST" action="{{ route('vehicles.pod', $vehicle) }}" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-header"><h5 class="modal-title">Delivery proof: {{ $vehicle->displayVehicleNo() }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label" for="pod-by-{{ $vehicle->id }}">Received by</label><input id="pod-by-{{ $vehicle->id }}" name="pod_received_by" class="form-control" required maxlength="191" value="{{ $vehicle->pod_received_by }}"></div>
                            <div class="col-md-6"><label class="form-label" for="pod-at-{{ $vehicle->id }}">Received on</label><input id="pod-at-{{ $vehicle->id }}" type="datetime-local" name="pod_received_at" class="form-control" required max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ $vehicle->pod_received_at?->format('Y-m-d\TH:i') ?? now()->format('Y-m-d\TH:i') }}"></div>
                            <div class="col-12"><label class="form-label" for="pod-cond-{{ $vehicle->id }}">Condition on arrival</label>
                                <select id="pod-cond-{{ $vehicle->id }}" name="pod_condition" class="form-select" required>
                                    @foreach (['ok' => 'Received in good order', 'shortage' => 'Shortage', 'damage' => 'Damage'] as $value => $label)<option value="{{ $value }}" @selected(($vehicle->pod_condition ?? 'ok') === $value)>{{ $label }}</option>@endforeach
                                </select></div>
                            <div class="col-12"><label class="form-label" for="pod-note-{{ $vehicle->id }}">Note (required for a shortage or damage)</label><textarea id="pod-note-{{ $vehicle->id }}" name="pod_note" rows="2" class="form-control" maxlength="1000">{{ $vehicle->pod_note }}</textarea></div>
                            <div class="col-12"><label class="form-label" for="pod-file-{{ $vehicle->id }}">Signed Receiving Challan (PDF or photo)</label><input id="pod-file-{{ $vehicle->id }}" type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png"><div class="form-text">PDF or photo, up to 200 KB. Shown to the customer in their portal. Recording this also counts the challan as received for billing.</div></div>
                        </div>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save</button></div>
                </form>
            </div>
        </div>
    @endcan
@empty
    <div class="card">
        <div class="empty-state">
            <i class="bi bi-truck" aria-hidden="true"></i>
            <p>No {{ $noun['plural'] }} on this job yet. Adding one applies the milestone chain automatically.</p>
            @if ($job->operation_type === 'road')
                @can('lr.create')
                    @unless ($job->isClosed())
                        <a href="{{ route('lr.create', ['job_id' => $job->id]) }}" class="btn btn-primary btn-sm">Add the first LR</a>
                    @endunless
                @endcan
            @else
                @can('vehicles.create')
                    <a href="{{ route('vehicles.create', $job) }}" class="btn btn-primary btn-sm">Add the first {{ $noun['noun'] }}</a>
                @endcan
            @endif
        </div>
    </div>
@endforelse
