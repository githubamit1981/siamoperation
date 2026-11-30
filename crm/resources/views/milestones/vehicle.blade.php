@extends('layouts.app')

@section('title', 'Update ' . $vehicle->vehicle_no)

@section('content')
    <div class="page-head">
        <div>
            <h1 class="num">{{ $vehicle->displayVehicleNo() }}</h1>
            <p>
                {{ $vehicle->job?->job_no }} &middot; {{ $vehicle->job?->customer?->name }}
                @if ($vehicle->job?->tradeLane) &middot; {{ $vehicle->job->tradeLane->name }} @endif
            </p>
        </div>
        {{-- Back to the movement list the person came from (its view, sort and search), else its cards view. --}}
        @php $fromList = str_starts_with(url()->previous(), route('vehicles.board')) ? url()->previous() : route('vehicles.board', ['view' => 'cards', 'sort' => 'stale']); @endphp
        <a href="{{ $fromList }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> All vehicles
        </a>
    </div>

    @php
        $next = $vehicle->nextMilestone();
        $progress = $vehicle->progressPercent();
    @endphp

    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="stat-label mb-0">Chain progress</span>
                <span class="num fw-650">{{ $progress }}%</span>
            </div>
            <div class="progress progress-slim">
                <div class="progress-bar" style="width: {{ $progress }}%"></div>
            </div>
            @if ($next)
                <div class="mt-3 d-flex align-items-center gap-2">
                    <i class="bi bi-arrow-right-circle" style="color: var(--siam-red);"></i>
                    <span style="font-size: .86rem;">Next step: <strong>{{ $next->name }}</strong></span>
                </div>
            @else
                <div class="mt-3 d-flex align-items-center gap-2 text-success">
                    <i class="bi bi-check-circle-fill"></i>
                    <span style="font-size: .86rem;">All milestones recorded.</span>
                </div>
            @endif
        </div>
    </div>

    {{-- One card per milestone. The next one opens expanded so a field user
         lands straight on the step they need. --}}
    @foreach ($vehicle->milestones as $milestone)
        @php
            $isNext = $next && $next->id === $milestone->id;
            $skipped = $vehicle->isSkipped($milestone);
            $state = $milestone->is_completed ? 'done' : ($skipped ? 'skipped' : ($isNext ? 'current' : ($milestone->isOverdue() ? 'overdue' : '')));
        @endphp

        <div class="card mb-2">
            <div class="card-header" style="cursor: pointer;" data-bs-toggle="collapse"
                 data-bs-target="#ms-{{ $milestone->id }}" role="button"
                 aria-expanded="{{ $isNext ? 'true' : 'false' }}">
                <div class="d-flex align-items-center gap-2">
                    @if ($milestone->is_completed)
                        <i class="bi bi-check-circle-fill text-success"></i>
                    @elseif ($isNext)
                        <i class="bi bi-record-circle" style="color: var(--siam-red);"></i>
                    @elseif ($state === 'overdue')
                        <i class="bi bi-exclamation-circle-fill text-warning"></i>
                    @else
                        <i class="bi bi-circle text-muted-2"></i>
                    @endif
                    <div>
                        <h3 style="font-size: .92rem; font-weight: 650; margin: 0;">
                            {{ $milestone->sequence }}. {{ $milestone->name }}
                        </h3>
                        <div class="text-muted-2" style="font-size: .74rem;">
                            @if ($milestone->actual_date)
                                Recorded @shortdate($milestone->actual_date)
                                @if ($milestone->reference_no) &middot; {{ $milestone->reference_no }} @endif
                            @elseif ($skipped)
                                Not recorded
                            @elseif ($milestone->planned_date)
                                Planned @shortdate($milestone->planned_date)
                            @else
                                Not scheduled
                            @endif
                        </div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    @if ($milestone->templateItem?->is_detention_start)
                        <span class="badge-soft badge-amber d-none d-sm-inline-flex">Detention starts</span>
                    @elseif ($milestone->templateItem?->is_detention_end)
                        <span class="badge-soft badge-amber d-none d-sm-inline-flex">Detention ends</span>
                    @endif
                    <i class="bi bi-chevron-down text-muted-2"></i>
                </div>
            </div>

            <div class="collapse {{ $isNext ? 'show' : '' }}" id="ms-{{ $milestone->id }}">
                <div class="card-body">
                    @can('milestones.edit')
                        <form method="POST" action="{{ route('milestones.update', $milestone) }}">
                            @csrf @method('PUT')
                            <div class="row g-3">
                                <div class="col-6 col-md-3">
                                    <label class="form-label" for="date-{{ $milestone->id }}">Actual date</label>
                                    <input id="date-{{ $milestone->id }}" type="date" name="actual_date"
                                           value="{{ $milestone->actual_date?->format('Y-m-d') }}"
                                           max="{{ now()->toDateString() }}" class="form-control form-control-lg">
                                </div>

                                @if ($milestone->templateItem?->captures_time)
                                    <div class="col-6 col-md-2">
                                        <label class="form-label" for="time-{{ $milestone->id }}">Time</label>
                                        <input id="time-{{ $milestone->id }}" type="time" name="actual_time"
                                               value="{{ substr((string) $milestone->actual_time, 0, 5) }}"
                                               class="form-control form-control-lg">
                                    </div>
                                @endif

                                @if ($milestone->templateItem?->captures_reference)
                                    <div class="col-12 col-md-3">
                                        <label class="form-label" for="ref-{{ $milestone->id }}">
                                            {{ $milestone->templateItem->reference_label ?? 'Reference no' }}
                                        </label>
                                        <input id="ref-{{ $milestone->id }}" type="text" name="reference_no"
                                               value="{{ $milestone->reference_no }}" class="form-control form-control-lg">
                                    </div>
                                @endif

                                {{-- One field: pick a standard remark from the list (▾), or type your own. --}}
                                @php $remarkOptions = \App\Support\MilestoneRemarks::for($milestone->code); @endphp
                                <div class="col-12 col-md-4">
                                    <label class="form-label" for="rem-{{ $milestone->id }}">Remarks</label>
                                    <div class="input-group">
                                        <input id="rem-{{ $milestone->id }}" type="text" name="remarks" maxlength="500"
                                               value="{{ $milestone->remarks }}" class="form-control" list="rem-list-{{ $milestone->id }}"
                                               placeholder="Pick ▾ or type" autocomplete="off">
                                        <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown"
                                                aria-expanded="false" aria-label="Choose a standard remark"></button>
                                        <ul class="dropdown-menu dropdown-menu-end" style="max-height: 18rem; overflow-y: auto;">
                                            @foreach ($remarkOptions as $option)
                                                <li><button type="button" class="dropdown-item" data-remark-fill="rem-{{ $milestone->id }}">{{ $option }}</button></li>
                                            @endforeach
                                            @if ($milestone->remarks)
                                                <li><hr class="dropdown-divider"></li>
                                                <li><button type="button" class="dropdown-item text-danger" data-remark-fill="rem-{{ $milestone->id }}" data-remark-clear>Clear the remark</button></li>
                                            @endif
                                        </ul>
                                    </div>
                                    <datalist id="rem-list-{{ $milestone->id }}">
                                        @foreach ($remarkOptions as $option)
                                            <option value="{{ $option }}"></option>
                                        @endforeach
                                    </datalist>
                                </div>

                                @if ($milestone->actual_date)
                                    <div class="col-12">
                                        <label class="form-label" for="reason-{{ $milestone->id }}">
                                            Reason for changing the recorded date
                                        </label>
                                        <input id="reason-{{ $milestone->id }}" type="text" name="change_reason"
                                               class="form-control" placeholder="Required if you change a date already recorded">
                                    </div>
                                @endif

                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary btn-lg w-100 w-md-auto">
                                        <i class="bi bi-check-lg me-1"></i>
                                        {{ $milestone->is_completed ? 'Update this milestone' : 'Record this milestone' }}
                                    </button>
                                </div>
                            </div>
                        </form>

                        @if ($milestone->history->isNotEmpty())
                            <hr style="border-color: var(--border);">
                            <div class="stat-label mb-2">Amendment history</div>
                            @foreach ($milestone->history as $change)
                                <div class="text-muted-2" style="font-size: .78rem;">
                                    @shortdate($change->old_date) → @shortdate($change->new_date)
                                    &middot; {{ $change->reason ?? 'no reason given' }}
                                    &middot; {{ $change->changedBy?->name }}
                                    &middot; {{ \App\Support\Format::dt($change->created_at, 'd M Y H:i') }}
                                </div>
                            @endforeach
                        @endif
                    @else
                        <p class="text-muted-2 mb-0">You do not have rights to record milestones.</p>
                    @endcan
                </div>
            </div>
        </div>
    @endforeach

    @if ($vehicle->detention)
        <div class="card mt-3">
            <div class="card-header"><h2>Detention as calculated</h2></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <div class="stat-label">Total days</div>
                        <div class="num fw-650" style="font-size: 1.2rem;">{{ $vehicle->detention->total_days }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="stat-label">Chargeable</div>
                        <div class="num fw-650" style="font-size: 1.2rem;">{{ $vehicle->detention->billable_chargeable_days }}</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="stat-label">Billable</div>
                        <div class="num fw-650" style="font-size: 1.2rem;">₹ @money($vehicle->detention->billable_total)</div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="stat-label">Margin</div>
                        <div class="num fw-650 {{ $vehicle->detention->detention_margin < 0 ? 'text-danger' : 'text-success' }}"
                             style="font-size: 1.2rem;">₹ @money($vehicle->detention->detention_margin)</div>
                    </div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        // A remark picked from the ▾ list goes into the remark box, where it can still be edited.
        document.addEventListener('click', (e) => {
            const item = e.target.closest('[data-remark-fill]');
            if (! item) return;
            const input = document.getElementById(item.dataset.remarkFill);
            if (! input) return;
            input.value = item.hasAttribute('data-remark-clear') ? '' : item.textContent.trim();
            input.focus();
        });
    </script>
@endpush
