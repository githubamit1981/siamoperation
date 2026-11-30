{{--
    Working on many units at once: one milestone for several wagons / containers / consignments / trucks
    (a rake departing carries every wagon on it), and adding many sea, air or rail units by pasting their numbers.
--}}
@php
    $labels = \App\Support\UnitLabels::for($job->operation_type);
    $liveUnits = $job->vehicles->where('status', '!=', 'cancelled');
    // Every step on the units' chains, in order, with how many units are still waiting for it.
    $steps = $liveUnits->flatMap(fn ($u) => $u->milestones)->groupBy('code')
        ->map(fn ($rows) => ['name' => $rows->first()->name, 'sequence' => $rows->min('sequence'), 'pending' => $rows->whereNull('actual_date')->count()])
        ->sortBy('sequence');
    $canBulkMilestones = auth()->user()->can('milestones.edit') && $liveUnits->count() > 1 && $steps->isNotEmpty();
    $canBulkAdd = $job->operation_type !== 'road' && ! $job->isClosed() && auth()->user()->can('vehicles.create');
@endphp

@if ($canBulkMilestones || $canBulkAdd)
    <div class="d-flex gap-2 flex-wrap mb-3 no-print">
        @if ($canBulkMilestones)
            <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#bulk-milestone">
                <i class="bi bi-check2-all me-1"></i> Record a milestone for several {{ $labels['plural'] }}
            </button>
        @endif
        @if ($canBulkAdd)
            <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#bulk-add">
                <i class="bi bi-plus-square-dotted me-1"></i> Add several {{ $labels['plural'] }}
            </button>
        @endif
    </div>

    @if ($canBulkMilestones)
        <div class="collapse {{ $errors->has('unit_ids') || $errors->has('code') ? 'show' : '' }}" id="bulk-milestone">
            <form method="POST" action="{{ route('milestones.bulk', $job) }}" class="card mb-3">
                @csrf
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="bulk-code">Milestone</label>
                            <select id="bulk-code" name="code" class="form-select" required data-bulk-code>
                                @foreach ($steps as $code => $step)
                                    <option value="{{ $code }}" @selected(old('code') === $code) @disabled($step['pending'] === 0)>
                                        {{ $step['name'] }} {{ $step['pending'] ? '(' . $step['pending'] . ' waiting)' : '(all done)' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label" for="bulk-date">Date</label>
                            <input id="bulk-date" type="date" name="actual_date" value="{{ old('actual_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control @error('actual_date') is-invalid @enderror" required>
                            @error('actual_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-6 col-md-2">
                            <label class="form-label" for="bulk-time">Time</label>
                            <input id="bulk-time" type="time" name="actual_time" value="{{ old('actual_time') }}" class="form-control">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="bulk-ref">Reference</label>
                            <input id="bulk-ref" type="text" name="reference_no" value="{{ old('reference_no') }}" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="form-label mb-0">{{ ucfirst($labels['plural']) }} <span class="text-danger">*</span></span>
                                <span style="font-size: .8rem;">
                                    <a href="#" data-bulk-tick="waiting">Tick those waiting</a> &middot; <a href="#" data-bulk-tick="none">Untick all</a>
                                </span>
                            </div>
                            <div class="d-flex flex-wrap gap-3 @error('unit_ids') is-invalid @enderror">
                                @foreach ($liveUnits as $unit)
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="unit_ids[]" value="{{ $unit->id }}" id="bulk-unit-{{ $unit->id }}"
                                               data-pending="{{ $unit->milestones->whereNull('actual_date')->pluck('code')->implode(' ') }}">
                                        <label class="form-check-label num" for="bulk-unit-{{ $unit->id }}">{{ $unit->vehicle_no }}</label>
                                    </div>
                                @endforeach
                            </div>
                            @error('unit_ids') <div class="text-danger" style="font-size: .8rem;">{{ $message }}</div> @enderror
                            <div class="form-text" style="font-size: .74rem;">A {{ $labels['noun'] }} that already has this milestone dated is left as it is.</div>
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg me-1"></i> Record for ticked {{ $labels['plural'] }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($canBulkAdd)
        <div class="collapse {{ $errors->has('numbers') ? 'show' : '' }}" id="bulk-add">
            <form method="POST" action="{{ route('vehicles.bulk', $job) }}" class="card mb-3">
                @csrf
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="bulk-numbers">{{ $labels['number'] }}s, one per line</label>
                            <textarea id="bulk-numbers" name="numbers" rows="6" class="form-control num @error('numbers') is-invalid @enderror" required
                                      placeholder="One number per line">{{ old('numbers') }}</textarea>
                            @error('numbers') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-7">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="bulk-type">{{ $labels['size'] }}</label>
                                    <input id="bulk-type" type="text" name="vehicle_size" value="{{ old('vehicle_size') }}" class="form-control">
                                </div>
                                @if ($labels['ref'])
                                    <div class="col-md-6">
                                        <label class="form-label" for="bulk-unit-ref">{{ $labels['ref'] }}</label>
                                        <input id="bulk-unit-ref" type="text" name="unit_ref" value="{{ old('unit_ref') }}" class="form-control">
                                    </div>
                                @endif
                                <div class="col-6 col-md-6">
                                    <label class="form-label" for="bulk-weight">Weight of each</label>
                                    <input id="bulk-weight" type="number" step="0.001" min="0" name="weight" value="{{ old('weight') }}" class="form-control text-end">
                                </div>
                                <div class="col-6 col-md-6">
                                    <label class="form-label" for="bulk-weight-type">Unit <span class="text-danger">*</span></label>
                                    <select id="bulk-weight-type" name="weight_type" class="form-select">
                                        <option value="MTS" @selected(old('weight_type', 'MTS') === 'MTS')>MTS</option>
                                        <option value="KGS" @selected(old('weight_type') === 'KGS')>KGS</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-text mt-2" style="font-size: .74rem;">
                                Each gets its milestone chain straight away. Numbers already on the job are skipped. Details can be changed per {{ $labels['noun'] }} afterwards.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1"></i> Add {{ $labels['plural'] }}</button>
                </div>
            </form>
        </div>
    @endif

    @push('scripts')
    <script>
        // Choosing a milestone ticks the units still waiting for it.
        (function () {
            const code = document.querySelector('[data-bulk-code]');
            if (!code) return;
            const boxes = Array.from(document.querySelectorAll('input[name="unit_ids[]"]'));
            const tickWaiting = () => boxes.forEach((b) => { b.checked = (b.dataset.pending || '').split(' ').includes(code.value); });
            code.addEventListener('change', tickWaiting);
            document.querySelectorAll('[data-bulk-tick]').forEach((link) => link.addEventListener('click', (e) => {
                e.preventDefault();
                link.dataset.bulkTick === 'none' ? boxes.forEach((b) => { b.checked = false; }) : tickWaiting();
            }));
            // Start on the first step still waiting.
            if (code.selectedOptions[0]?.disabled) {
                const first = Array.from(code.options).find((o) => !o.disabled);
                if (first) code.value = first.value;
            }
            tickWaiting();
        })();
    </script>
    @endpush
@endif
